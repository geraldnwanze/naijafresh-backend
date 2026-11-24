<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\DeliveryWindow;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Services\StoreSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config()->set('naijafresh.payments.provider', 'paystack');
    config()->set('naijafresh.payments.paystack.secret_key', 'sk_test_example');
    config()->set('naijafresh.payments.paystack.base_url', 'https://api.paystack.co');
    app(StoreSettings::class)->set(StoreSettings::DELIVERY_FEE_KOBO, 200_000);
});

/**
 * Places a card order for a signed-in customer and returns [user, payment reference].
 *
 * @return array{0: User, 1: string}
 */
function placeCardOrderForStatusTest(): array
{
    Http::fake(['api.paystack.co/transaction/initialize' => Http::response([
        'status' => true,
        'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'abc'],
    ])]);

    $user = User::factory()->create();
    $window = DeliveryWindow::factory()->create();
    $product = Product::factory()->for(Category::factory())->create(['price_kobo' => 500_000, 'stock_quantity' => 10]);

    $reference = test()->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'contact' => ['first_name' => 'A', 'last_name' => 'B', 'phone' => '08000000000', 'email' => 'a@b.com'],
        'delivery' => ['street' => '1 Road', 'area' => 'Yaba', 'city' => 'Lagos'],
        'delivery_window_id' => $window->id,
        'payment_method' => 'paystack',
    ])->assertCreated()->json('checkout.reference');

    return [$user, $reference];
}

/** Paystack's answers to successive verify calls, one status each. */
function paystackReportsStatus(string ...$statuses): void
{
    $sequence = Http::sequence();

    foreach ($statuses as $status) {
        $sequence->push([
            'status' => true,
            'data' => ['status' => $status, 'reference' => 'x', 'paid_at' => $status === 'success' ? now()->toIso8601String() : null],
        ]);
    }

    Http::fake(['api.paystack.co/transaction/verify/*' => $sequence]);
}

it('does not call a payment failed just because the customer has not paid yet', function (string $paystackStatus): void {
    [$user, $reference] = placeCardOrderForStatusTest();
    Notification::fake();
    paystackReportsStatus($paystackStatus);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments/verify', ['reference' => $reference])
        ->assertOk()
        ->assertJsonPath('paid', false)
        ->assertJsonPath('status', PaymentStatus::Processing->value);

    Notification::assertNotSentTo($user, PaymentFailedNotification::class);
})->with(['abandoned', 'ongoing', 'queued']);

it('still reports a payment Paystack says failed, and tells the customer once', function (): void {
    [$user, $reference] = placeCardOrderForStatusTest();
    Notification::fake();
    paystackReportsStatus('failed');

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments/verify', ['reference' => $reference])
        ->assertOk()
        ->assertJsonPath('status', PaymentStatus::Failed->value);

    Notification::assertSentToTimes($user, PaymentFailedNotification::class, 1);
});

it('confirms the order when the customer pays after an early check that found nothing', function (): void {
    [$user, $reference] = placeCardOrderForStatusTest();

    paystackReportsStatus('abandoned', 'success');
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments/verify', ['reference' => $reference])
        ->assertJsonPath('paid', false);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments/verify', ['reference' => $reference])
        ->assertOk()
        ->assertJsonPath('paid', true);

    $order = Order::query()->latest('id')->first();

    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->payment->status)->toBe(PaymentStatus::Paid);
});
