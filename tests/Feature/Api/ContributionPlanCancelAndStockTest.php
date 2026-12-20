<?php

use App\Enums\ContributionPlanStatus;
use App\Models\Category;
use App\Models\ContributionPlan;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ContributionNotification;
use App\Notifications\ContributionStaffNotification;
use App\Services\StoreSettings;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    app(StoreSettings::class)->setMany([
        StoreSettings::DELIVERY_FEE_KOBO => 0,
        StoreSettings::FREE_DELIVERY_THRESHOLD_KOBO => 0,
    ]);

    $this->pack = Product::factory()->for(Category::factory()->create())->payableInInstallments([3])->create([
        'price_kobo' => 3_000_000,
        'stock_quantity' => 5,
    ]);
    $this->customer = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

/** A plan the customer has already paid some installments on. */
function planWithPaid(int $paid, array $state = []): ContributionPlan
{
    return ContributionPlan::factory()
        ->for(test()->customer)
        ->state(['product_id' => test()->pack->id, 'product_name' => test()->pack->name] + $state)
        ->withInstallments(paid: $paid)
        ->create();
}

function startCardPayment(ContributionPlan $plan, int $number): string
{
    return test()->actingAs(test()->customer, 'sanctum')
        ->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/{$number}/pay")
        ->assertOk()
        ->json('checkout.reference');
}

function settleCardPayment(string $reference): void
{
    test()->actingAs(test()->customer, 'sanctum')
        ->postJson('/api/v1/payments/verify', ['reference' => $reference])
        ->assertOk()
        ->assertJsonPath('paid', true);
}

describe('pack stock', function (): void {
    it('refuses to start a plan on a pack that is out of stock', function (): void {
        $this->pack->update(['stock_quantity' => 0]);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/contribution-plans', ['product_id' => $this->pack->id, 'months' => 3])
            ->assertUnprocessable();

        expect(ContributionPlan::query()->count())->toBe(0);
    });

    it('tells the customer and staff when the last installment lands and the pack is gone', function (): void {
        Notification::fake();
        $plan = planWithPaid(2);
        $this->pack->update(['stock_quantity' => 0]);

        settleCardPayment(startCardPayment($plan, 3));

        expect($plan->refresh()->status)->toBe(ContributionPlanStatus::PaidUp);
        Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'contribution_paid_up' && str_contains($n->body, 'out of stock'));
        Notification::assertSentTo($this->admin, ContributionStaffNotification::class, fn ($n) => $n->kind === 'contribution_stock_short' && $n->planReference === $plan->reference);
    });

    it('does not alert staff when the pack is there at the last installment', function (): void {
        Notification::fake();
        $plan = planWithPaid(2);

        settleCardPayment(startCardPayment($plan, 3));

        Notification::assertNothingSentTo($this->admin);
        Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'contribution_paid_up' && ! str_contains($n->body, 'out of stock'));
    });

    it('warns staff once when a pack runs short while a plan is on its last installments', function (): void {
        Notification::fake();
        $near = planWithPaid(1);
        $early = planWithPaid(0);
        $this->pack->update(['stock_quantity' => 0]);

        $this->artisan('contributions:remind')->assertSuccessful();
        $this->artisan('contributions:remind')->assertSuccessful();

        Notification::assertSentToTimes($this->admin, ContributionStaffNotification::class, 1);
        expect($near->refresh()->stock_alerted_at)->not->toBeNull()
            ->and($early->refresh()->stock_alerted_at)->toBeNull();
    });

    it('shows the shortfall on the plan while it can still be cancelled', function (): void {
        $plan = planWithPaid(1);
        $this->pack->update(['is_available' => false]);

        $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1/contribution-plans/{$plan->reference}")
            ->assertOk()
            ->assertJsonPath('data.fulfilment_issue', 'The pack is currently unavailable.');

        $plan->update(['status' => ContributionPlanStatus::Ordered]);

        $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1/contribution-plans/{$plan->reference}")
            ->assertJsonPath('data.fulfilment_issue', null);
    });
});

describe('cancelling', function (): void {
    it('lets the customer cancel, owing them what they paid, and alerts staff', function (): void {
        Notification::fake();
        $plan = planWithPaid(2);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel", ['reason' => 'Changed my mind'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Changed my mind')
            ->assertJsonPath('data.refund_due_kobo', 2_000_000)
            ->assertJsonPath('data.can_cancel', false);

        Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'contribution_cancelled');
        Notification::assertSentTo($this->admin, ContributionStaffNotification::class, fn ($n) => $n->kind === 'contribution_refund_due');
    });

    it('owes nothing and alerts nobody when nothing was paid', function (): void {
        Notification::fake();
        $plan = planWithPaid(0);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")
            ->assertOk()
            ->assertJsonPath('data.refund_due_kobo', 0);

        Notification::assertNothingSentTo($this->admin);
    });

    it('stops a cancelled plan being paid or ordered, and cannot be cancelled twice', function (): void {
        $plan = planWithPaid(1);
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")->assertOk();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/installments/2/pay")
            ->assertUnprocessable();
        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")
            ->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/installments/2/record-payment")
            ->assertUnprocessable();
    });

    it('refuses to cancel a plan whose pack is already ordered, or one that is not theirs', function (): void {
        $ordered = planWithPaid(3, ['status' => ContributionPlanStatus::Ordered]);
        $mine = planWithPaid(1);

        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/contribution-plans/{$ordered->reference}/cancel")->assertUnprocessable();
        $this->actingAs(User::factory()->create(), 'sanctum')->postJson("/api/v1/contribution-plans/{$mine->reference}/cancel")->assertForbidden();
    });

    it('needs a signed-in customer to cancel', function (): void {
        $plan = planWithPaid(1);

        $this->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")->assertUnauthorized();
    });

    it('lets a paid-up customer cancel before choosing a delivery', function (): void {
        $plan = ContributionPlan::factory()->for($this->customer)->paidUp()->create();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")
            ->assertOk()
            ->assertJsonPath('data.refund_due_kobo', 3_000_000);
    });

    it('lets an admin cancel on the customer\'s behalf without alerting staff', function (): void {
        Notification::fake();
        $plan = planWithPaid(1);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/cancel", ['reason' => 'Pack discontinued'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        Notification::assertSentTo($this->customer, ContributionNotification::class, fn ($n) => $n->kind === 'contribution_cancelled');
        Notification::assertNotSentTo($this->admin, ContributionStaffNotification::class);

        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/cancel")->assertForbidden();
    });

    it('owes a refund for a card payment that settles after the plan was cancelled', function (): void {
        Notification::fake();
        $plan = planWithPaid(1);
        $reference = startCardPayment($plan, 2);

        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")->assertOk();
        settleCardPayment($reference);

        $plan->refresh()->load('installments');
        expect($plan->status)->toBe(ContributionPlanStatus::Cancelled)
            ->and($plan->refundDueKobo())->toBe(2_000_000);
        Notification::assertSentToTimes($this->admin, ContributionStaffNotification::class, 2);
    });
});

describe('refunds', function (): void {
    function cancelledPlan(int $paid = 2): ContributionPlan
    {
        $plan = planWithPaid($paid);
        test()->actingAs(test()->customer, 'sanctum')->postJson("/api/v1/contribution-plans/{$plan->reference}/cancel")->assertOk();

        return $plan->refresh();
    }

    it('records a partial refund and then the rest, telling the customer each time', function (): void {
        $plan = cancelledPlan();
        Notification::fake();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/refund", ['amount_kobo' => 500_000, 'note' => 'Bank transfer 123'])
            ->assertOk()
            ->assertJsonPath('data.refunded_kobo', 500_000)
            ->assertJsonPath('data.refund_due_kobo', 1_500_000)
            ->assertJsonPath('data.refund_note', 'Bank transfer 123');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/refund")
            ->assertOk()
            ->assertJsonPath('data.refunded_kobo', 2_000_000)
            ->assertJsonPath('data.refund_due_kobo', 0);

        Notification::assertSentToTimes($this->customer, ContributionNotification::class, 2);
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/refund")
            ->assertUnprocessable();
    });

    it('refuses a refund bigger than what is owed, or on a plan that is not cancelled', function (): void {
        $plan = cancelledPlan();
        $live = planWithPaid(1);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$plan->reference}/refund", ['amount_kobo' => 2_000_001])
            ->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$live->reference}/refund")
            ->assertUnprocessable();

        expect($plan->refresh()->refunded_kobo)->toBe(0);
    });

    it('keeps refunds to admins and lists the plans still owed money', function (): void {
        $owed = cancelledPlan();
        $settled = cancelledPlan();
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/contribution-plans/{$settled->reference}/refund")->assertOk();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/admin/contribution-plans/{$owed->reference}/refund")
            ->assertForbidden();

        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/admin/contribution-plans?refund_due=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', $owed->reference);
    });
});
