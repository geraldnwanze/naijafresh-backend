<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Services\Payments\PaymentReconciler;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config()->set('naijafresh.payments.paystack.secret_key', 'sk_test_example');
    config()->set('naijafresh.payments.paystack.base_url', 'https://api.paystack.co');
});

/** A card payment that was started with Paystack and has been waiting for `$minutes`. */
function waitingCardPayment(int $minutes = 10, array $attributes = []): Payment
{
    return Payment::factory()->create(array_merge([
        'provider' => 'paystack',
        'method' => PaymentMethod::Paystack,
        'status' => PaymentStatus::Processing,
        'authorization_url' => 'https://checkout.paystack.com/abc',
        'created_at' => now()->subMinutes($minutes),
        'updated_at' => now()->subMinutes($minutes),
    ], $attributes));
}

function paystackSays(string ...$statuses): void
{
    $answers = Http::sequence();

    foreach ($statuses as $status) {
        $answers->push(['status' => true, 'data' => [
            'status' => $status,
            'reference' => 'x',
            'paid_at' => $status === 'success' ? now()->toIso8601String() : null,
        ]]);
    }

    Http::fake(['api.paystack.co/transaction/verify/*' => $answers]);
    Http::preventStrayRequests();
}

it('confirms an order whose card payment Paystack settled although the customer never came back', function (): void {
    $this->freezeTime();
    Notification::fake();
    $payment = waitingCardPayment();
    paystackSays('success');

    $result = app(PaymentReconciler::class)->reconcile();

    expect($result)->toBe(['checked' => 1, 'paid' => 1, 'failed_to_check' => 0])
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->order->status)->toBe(OrderStatus::Confirmed);

    Notification::assertSentToTimes($payment->order->user, PaymentReceivedNotification::class, 1);
});

it('leaves a payment that is still waiting alone, and does not tell the customer it failed', function (string $paystackStatus): void {
    $this->freezeTime();
    Notification::fake();
    $payment = waitingCardPayment();
    paystackSays($paystackStatus);

    $result = app(PaymentReconciler::class)->reconcile();

    expect($result['paid'])->toBe(0)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Processing);

    Notification::assertNotSentTo($payment->order->user, PaymentFailedNotification::class);
})->with(['abandoned', 'ongoing', 'queued']);

it('marks a payment failed and tells the customer once when Paystack says it failed', function (): void {
    $this->freezeTime();
    Notification::fake();
    $payment = waitingCardPayment();
    paystackSays('failed', 'failed');

    app(PaymentReconciler::class)->reconcile();
    app(PaymentReconciler::class)->reconcile();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Failed);

    Notification::assertSentToTimes($payment->order->user, PaymentFailedNotification::class, 1);
});

it('does not ask Paystack about payments it should not touch', function (array $attributes, int $minutes): void {
    $this->freezeTime();
    waitingCardPayment($minutes, $attributes);
    paystackSays('success');

    $result = app(PaymentReconciler::class)->reconcile();

    expect($result['checked'])->toBe(0);
    Http::assertNothingSent();
})->with([
    'one the customer may still be paying right now' => [[], 1],
    'one older than the 48 hour window' => [[], 49 * 60],
    'one already paid' => [['status' => PaymentStatus::Paid], 10],
    'one already failed' => [['status' => PaymentStatus::Failed], 10],
    'one never started with Paystack' => [['status' => PaymentStatus::Pending, 'authorization_url' => null], 10],
    'one from the test gateway' => [['provider' => 'mock'], 10],
    'a cash on delivery order' => [['method' => PaymentMethod::CashOnDelivery], 10],
]);

it('carries on with the next payment when Paystack cannot answer for one', function (): void {
    $this->freezeTime();
    Notification::fake();
    $first = waitingCardPayment(30);
    $second = waitingCardPayment(20);
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::sequence()
        ->push(['status' => false, 'message' => 'Service unavailable'], 503)
        ->push(['status' => true, 'data' => ['status' => 'success', 'reference' => 'x', 'paid_at' => now()->toIso8601String()]])]);

    $result = app(PaymentReconciler::class)->reconcile();

    expect($result)->toBe(['checked' => 1, 'paid' => 1, 'failed_to_check' => 1])
        ->and($first->refresh()->status)->toBe(PaymentStatus::Processing)
        ->and($second->refresh()->status)->toBe(PaymentStatus::Paid);
});

it('gives up after three failures in a row instead of hammering a Paystack that is down', function (): void {
    $this->freezeTime();
    foreach (range(1, 5) as $minutes) {
        waitingCardPayment(10 + $minutes);
    }
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => false, 'message' => 'Down'], 503)]);

    $result = app(PaymentReconciler::class)->reconcile();

    expect($result)->toBe(['checked' => 0, 'paid' => 0, 'failed_to_check' => 3]);
    Http::assertSentCount(3);
});

it('checks at most one batch per run and moves on to the others next time', function (): void {
    $this->freezeTime();
    config()->set('naijafresh.payments.reconcile.batch_size', 2);
    $oldest = waitingCardPayment(30);
    $middle = waitingCardPayment(20);
    $newest = waitingCardPayment(10);
    paystackSays('abandoned', 'abandoned', 'abandoned', 'abandoned');

    app(PaymentReconciler::class)->reconcile();
    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), $newest->reference));

    app(PaymentReconciler::class)->reconcile();
    Http::assertSent(fn ($request): bool => str_contains($request->url(), $newest->reference));
});

it('runs from the command line and says what it did', function (): void {
    $this->freezeTime();
    waitingCardPayment();
    paystackSays('success');

    $this->artisan('payments:reconcile')
        ->expectsOutputToContain('Checked 1 card payment(s): 1 now paid, 0 could not be checked.')
        ->assertSuccessful();
});

it('is scheduled to run every five minutes without overlapping itself', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'payments:reconcile'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
