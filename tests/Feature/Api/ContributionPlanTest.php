<?php

use App\Enums\ContributionPlanStatus;
use App\Models\Category;
use App\Models\ContributionPlan;
use App\Models\DeliveryWindow;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ContributionNotification;
use App\Services\StoreSettings;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    app(StoreSettings::class)->setMany([
        StoreSettings::DELIVERY_FEE_KOBO => 200_000,
        StoreSettings::FREE_DELIVERY_THRESHOLD_KOBO => 0,
    ]);

    $this->category = Category::factory()->create();
    $this->pack = Product::factory()->for($this->category)->payableInInstallments([3, 6])->create([
        'price_kobo' => 2_000_000,
        'stock_quantity' => 5,
    ]);
    $this->customer = User::factory()->create();
});

function joinPlan(int $months = 3, ?Product $pack = null): ContributionPlan
{
    test()->actingAs(test()->customer, 'sanctum')->postJson('/api/v1/contribution-plans', [
        'product_id' => ($pack ?? test()->pack)->id,
        'months' => $months,
    ])->assertCreated();

    return ContributionPlan::query()->latest('id')->firstOrFail();
}

function payInstallment(ContributionPlan $plan, int $number): void
{
    $checkout = test()->actingAs(test()->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/{$number}/pay")
        ->assertOk()
        ->json('checkout');

    test()->actingAs(test()->customer, 'sanctum')
        ->postJson('/api/v1/payments/verify', ['reference' => $checkout['reference']])
        ->assertOk()
        ->assertJsonPath('paid', true)
        ->assertJsonPath('plan_reference', $plan->reference);
}

it('shows what each month costs on a pack that can be paid in installments', function (): void {
    $this->getJson("/api/v1/products/{$this->pack->slug}")
        ->assertOk()
        ->assertJsonPath('data.installment_options.0.months', 3)
        // (₦20,000 pack + ₦2,000 delivery) over 3 months
        ->assertJsonPath('data.installment_options.0.total_kobo', 2_200_000)
        ->assertJsonPath('data.installment_options.0.first_kobo', 733_334)
        ->assertJsonPath('data.installment_options.0.monthly_kobo', 733_333)
        ->assertJsonPath('data.installment_options.1.months', 6);

    $plain = Product::factory()->for($this->category)->create();
    $this->getJson("/api/v1/products/{$plain->slug}")->assertJsonMissingPath('data.installment_options');
});

it('starts a plan whose installments add up exactly and fall due a month apart', function (): void {
    $plan = joinPlan(3);

    expect($plan->total_kobo)->toBe(2_200_000)
        ->and($plan->installments->sum('amount_kobo'))->toBe(2_200_000)
        ->and($plan->installments->pluck('amount_kobo')->all())->toBe([733_334, 733_333, 733_333])
        ->and($plan->installments[0]->due_on->isToday())->toBeTrue()
        ->and($plan->installments[1]->due_on->toDateString())->toBe(today()->addMonthNoOverflow()->toDateString());
});

it('refuses a month count the pack does not offer, and packs without installments', function (): void {
    $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/contribution-plans', [
        'product_id' => $this->pack->id,
        'months' => 5,
    ])->assertUnprocessable();

    $plain = Product::factory()->for($this->category)->foodPack()->create();

    $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/contribution-plans', [
        'product_id' => $plain->id,
        'months' => 3,
    ])->assertUnprocessable();
});

it('needs a signed-in customer to start a plan', function (): void {
    $this->postJson('/api/v1/contribution-plans', ['product_id' => $this->pack->id, 'months' => 3])->assertUnauthorized();
});

it('takes installments in order and settles them through the payment verify step', function (): void {
    $plan = joinPlan(3);

    $this->actingAs($this->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/2/pay")
        ->assertUnprocessable();

    payInstallment($plan, 1);

    $this->actingAs($this->customer, 'sanctum')
        ->getJson("/api/v1/contribution-plans/{$plan->reference}")
        ->assertOk()
        ->assertJsonPath('data.installments_paid', 1)
        ->assertJsonPath('data.paid_kobo', 733_334)
        ->assertJsonPath('data.next_installment.number', 2)
        ->assertJsonPath('data.status', 'active');

    // Paying the same installment again is refused.
    $this->actingAs($this->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/1/pay")
        ->assertUnprocessable();
});

it('lets only the owner pay or view a plan', function (): void {
    $plan = joinPlan(3);
    $stranger = User::factory()->create();

    $this->actingAs($stranger, 'sanctum')->getJson("/api/v1/contribution-plans/{$plan->reference}")->assertForbidden();
    $this->actingAs($stranger, 'sanctum')->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/1/pay")->assertForbidden();

    $reference = $this->actingAs($this->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/1/pay")
        ->json('checkout.reference');

    $this->actingAs($stranger, 'sanctum')->postJson('/api/v1/payments/verify', ['reference' => $reference])->assertForbidden();
});

it('marks the plan paid up after the last installment and then places the order', function (): void {
    Notification::fake();

    $plan = joinPlan(3);
    $window = DeliveryWindow::factory()->create();

    $payload = [
        'contact' => ['first_name' => 'A', 'last_name' => 'B', 'phone' => '08000000000', 'email' => 'a@b.com'],
        'delivery' => ['street' => '1 Road', 'area' => 'Yaba', 'city' => 'Lagos'],
        'delivery_window_id' => $window->id,
    ];

    // Ordering before the plan is paid up is refused.
    $this->actingAs($this->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/order", $payload)
        ->assertUnprocessable();

    payInstallment($plan, 1);
    payInstallment($plan, 2);
    payInstallment($plan, 3);

    expect($plan->refresh()->status)->toBe(ContributionPlanStatus::PaidUp);
    Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'contribution_paid_up');

    $this->actingAs($this->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/order", $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.total_kobo', 2_200_000)
        ->assertJsonPath('data.payment.status', 'paid')
        ->assertJsonPath('data.items.0.quantity', 1);

    expect($plan->refresh()->status)->toBe(ContributionPlanStatus::Ordered)
        ->and($plan->order_id)->not->toBeNull()
        // The pack leaves stock when it is handed over, not when the plan starts.
        ->and($this->pack->refresh()->stock_quantity)->toBe(4);

    // A second order for the same plan is refused.
    $this->actingAs($this->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/order", $payload)
        ->assertUnprocessable();
});

it('lets an admin record a bank transfer, list overdue plans and read a plan', function (): void {
    $admin = User::factory()->admin()->create();
    $overdue = ContributionPlan::factory()->for($this->customer)->withInstallments()->create();
    $overdue->installments()->where('number', 1)->update(['due_on' => today()->subDays(3)]);
    $onTime = ContributionPlan::factory()->for($this->customer)->withInstallments()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/contribution-plans?overdue=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reference', $overdue->reference)
        ->assertJsonPath('data.0.has_overdue', true)
        ->assertJsonPath('data.0.customer.email', $this->customer->email);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/v1/admin/contribution-plans/{$onTime->reference}/installments/1/record-payment")
        ->assertOk()
        ->assertJsonPath('data.installments_paid', 1);

    $this->assertDatabaseHas('payments', ['method' => 'bank_transfer', 'status' => 'paid', 'order_id' => null]);

    $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/admin/contribution-plans')->assertForbidden();
});

it('reminds about installments due soon and overdue, once each', function (): void {
    Notification::fake();

    $plan = ContributionPlan::factory()->for($this->customer)->withInstallments()->create();
    $plan->installments()->where('number', 1)->update(['due_on' => today()->addDays(2)]);
    $plan->installments()->where('number', 2)->update(['due_on' => today()->subDay()]);

    $this->artisan('contributions:remind')->assertSuccessful();
    $this->artisan('contributions:remind')->assertSuccessful();

    Notification::assertSentToTimes($this->customer, ContributionNotification::class, 2);
    Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'installment_due_soon');
    Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'installment_overdue');
});

it('lets an admin offer installments only on food packs', function (): void {
    $admin = User::factory()->admin()->create();

    $base = [
        'category_id' => $this->category->id,
        'name' => 'Big Pack',
        'description' => 'Everything.',
        'price_kobo' => 3_000_000,
        'unit' => 'pack',
        'stock_quantity' => 10,
        'installment_months' => [3, 6],
    ];

    $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/products', $base + ['type' => 'ingredient'])
        ->assertUnprocessable()->assertJsonValidationErrors('installment_months');

    $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/products', $base + [
        'type' => 'food_pack',
        'included_items' => ['Rice', 'Beans'],
    ])->assertCreated()->assertJsonPath('data.installment_options.0.months', 3);
});
