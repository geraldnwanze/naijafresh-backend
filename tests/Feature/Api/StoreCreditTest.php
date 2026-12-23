<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StoreCreditType;
use App\Models\Category;
use App\Models\ContributionPlan;
use App\Models\DeliveryWindow;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderIssue;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StoreCreditEntry;
use App\Models\User;
use App\Notifications\StoreCreditNotification;
use App\Services\Credit\StoreCreditService;
use App\Services\Orders\OrderStatusService;
use App\Services\StoreSettings;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    app(StoreSettings::class)->setMany([
        StoreSettings::DELIVERY_FEE_KOBO => 0,
        StoreSettings::FREE_DELIVERY_THRESHOLD_KOBO => 0,
    ]);

    $this->customer = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->product = Product::factory()->for(Category::factory()->create())->create(['price_kobo' => 500_000, 'stock_quantity' => 10]);
});

function creditOf(User $user): int
{
    return app(StoreCreditService::class)->balanceKobo($user);
}

function giveCredit(int $amountKobo): void
{
    app(StoreCreditService::class)->add(test()->customer, $amountKobo, StoreCreditType::Goodwill, 'Test credit');
}

/** @param  array<string, mixed>  $overrides */
function checkout(array $overrides = [])
{
    return test()->actingAs(test()->customer, 'sanctum')->postJson('/api/v1/orders', $overrides + [
        'contact' => ['first_name' => 'Ada', 'last_name' => 'Obi', 'phone' => '08031234567', 'email' => 'ada@example.com'],
        'delivery' => ['street' => '1 Admiralty Way', 'area' => 'Lekki', 'city' => 'Lagos'],
        'delivery_window_id' => DeliveryWindow::factory()->create()->id,
        'payment_method' => 'paystack',
        'items' => [['product_id' => test()->product->id, 'quantity' => 1]],
        'use_store_credit' => true,
    ]);
}

describe('spending at checkout', function (): void {
    it('takes credit off the total and charges only the rest', function (): void {
        giveCredit(200_000);

        checkout()->assertCreated()
            ->assertJsonPath('data.total_kobo', 500_000)
            ->assertJsonPath('data.store_credit_kobo', 200_000)
            ->assertJsonPath('payment.amount_kobo', 300_000);

        expect(creditOf($this->customer))->toBe(0);
    });

    it('confirms an order that credit covers, with no card page', function (): void {
        giveCredit(900_000);

        checkout()->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('payment.status', 'paid')
            ->assertJsonPath('payment.amount_kobo', 0)
            ->assertJsonPath('checkout.requires_redirect', false);

        expect(creditOf($this->customer))->toBe(400_000);
    });

    it('leaves credit alone unless asked', function (): void {
        giveCredit(200_000);

        checkout(['use_store_credit' => false])->assertCreated()->assertJsonPath('payment.amount_kobo', 500_000);

        expect(creditOf($this->customer))->toBe(200_000);
    });

    it('gives the credit back once when the order is cancelled', function (): void {
        giveCredit(200_000);
        checkout()->assertCreated();
        $order = Order::sole();

        app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled);
        app(StoreCreditService::class)->returnForOrder($order);

        expect(creditOf($this->customer))->toBe(200_000);
    });

    it('shows customers only their own balance and history', function (): void {
        giveCredit(200_000);
        app(StoreCreditService::class)->add($this->admin, 999, StoreCreditType::Goodwill, 'Someone else');

        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/account/store-credit')
            ->assertOk()
            ->assertJsonPath('balance_kobo', 200_000)
            ->assertJsonCount(1, 'entries');
    });
});

describe('refunding a problem report', function (): void {
    beforeEach(function (): void {
        $this->order = Order::factory()->status(OrderStatus::Delivered)->for($this->customer)->create([
            'total_kobo' => 500_000,
            'store_credit_kobo' => 400_000,
        ]);
        $this->item = OrderItem::factory()->for($this->order)->create(['line_total_kobo' => 500_000]);
        Payment::factory()->for($this->order)->create(['status' => PaymentStatus::Paid, 'amount_kobo' => 100_000]);
    });

    function refundReport(string $preference)
    {
        $issue = OrderIssue::factory()->for(test()->order)->create(['refund_preference' => $preference]);
        $issue->items()->attach(test()->item);

        return test()->actingAs(test()->admin, 'sanctum')
            ->postJson("/api/v1/admin/issues/{$issue->id}/resolve", ['outcome' => 'refunded']);
    }

    it('sends money only for what was paid as money', function (): void {
        refundReport('money')->assertOk()
            ->assertJsonPath('data.refund_kobo', 500_000)
            ->assertJsonPath('data.refund_credit_kobo', 400_000);

        expect(creditOf($this->customer))->toBe(400_000);
    });

    it('puts it all in store credit when the customer asked for that', function (): void {
        refundReport('credit')->assertOk()->assertJsonPath('data.refund_credit_kobo', 500_000);

        expect(creditOf($this->customer))->toBe(500_000)
            ->and(Expense::sole()->amount_kobo)->toBe(500_000);
    });
});

describe('refunding a cancelled savings plan', function (): void {
    function paidPlan(): ContributionPlan
    {
        return ContributionPlan::factory()->for(test()->customer)->withInstallments(paid: 1)->create();
    }

    it('adds the refund to store credit at once if the customer chooses', function (): void {
        $plan = paidPlan();
        $paid = $plan->paidKobo();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel", ['refund_preference' => 'credit'])
            ->assertOk()
            ->assertJsonPath('data.refund_due_kobo', 0);

        expect(creditOf($this->customer))->toBe($paid);
    });

    it('lets the customer switch a pending money refund to credit, once', function (): void {
        $plan = paidPlan();
        $url = "/api/v1/contribution-plans/{$plan->reference}";
        $this->actingAs($this->customer, 'sanctum')->postJson("{$url}/cancel")->assertOk();

        $this->postJson("{$url}/refund-as-credit")->assertOk();
        $this->postJson("{$url}/refund-as-credit")->assertUnprocessable();

        expect(creditOf($this->customer))->toBe($plan->paidKobo());
    });

    it('does not let another customer take it', function (): void {
        $plan = paidPlan();
        $plan->update(['status' => 'cancelled']);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/refund-as-credit")
            ->assertForbidden();
    });
});

describe('staff adjustments', function (): void {
    function adjust(int $amountKobo, ?User $as = null)
    {
        return test()->actingAs($as ?? test()->admin, 'sanctum')->postJson('/api/v1/admin/store-credit', [
            'email' => test()->customer->email,
            'amount_kobo' => $amountKobo,
            'note' => 'Sorry for the wait.',
        ]);
    }

    it('adds goodwill credit, books it and tells the customer', function (): void {
        adjust(100_000)->assertCreated();

        expect(creditOf($this->customer))->toBe(100_000)
            ->and(Expense::sole()->amount_kobo)->toBe(100_000);
        Notification::assertSentTo($this->customer, StoreCreditNotification::class);
    });

    it('can correct a mistake, but never below zero', function (): void {
        adjust(100_000)->assertCreated();

        adjust(-150_000)->assertUnprocessable();
        adjust(-100_000)->assertCreated();

        expect(creditOf($this->customer))->toBe(0)
            ->and((int) Expense::sum('amount_kobo'))->toBe(0)
            ->and(StoreCreditEntry::count())->toBe(2);
    });

    it('is staff only', function (): void {
        adjust(100_000, $this->customer)->assertForbidden();

        expect(creditOf($this->customer))->toBe(0);
    });
});
