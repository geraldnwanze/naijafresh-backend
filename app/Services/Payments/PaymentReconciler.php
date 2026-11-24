<?php

namespace App\Services\Payments;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Confirms card payments the site never heard about.
 *
 * A customer who pays and then closes the tab, or comes back in a different
 * browser, is never sent to the page that confirms the payment, and Paystack's
 * webhook may not be set up. This asks Paystack about every card payment that
 * was started but is still unresolved, so a paid order is confirmed within
 * minutes either way.
 */
class PaymentReconciler
{
    /** Stop when Paystack looks down, instead of hammering it for every payment. */
    private const MAX_CONSECUTIVE_FAILURES = 3;

    public function __construct(private readonly PaymentService $payments) {}

    /**
     * @return array{checked: int, paid: int, failed_to_check: int}
     */
    public function reconcile(): array
    {
        $result = ['checked' => 0, 'paid' => 0, 'failed_to_check' => 0];
        $consecutiveFailures = 0;

        foreach ($this->unresolved() as $payment) {
            try {
                $this->payments->verify($payment);
            } catch (Throwable $e) {
                // The gateway has already logged why; anything else is reported here.
                if (! $e instanceof PaymentGatewayException) {
                    report($e);
                }

                $result['failed_to_check']++;

                if (++$consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                    break;
                }

                continue;
            }

            $consecutiveFailures = 0;
            $result['checked']++;

            if ($payment->refresh()->isPaid()) {
                $result['paid']++;
            }

            // Move it to the back of the queue so one stuck payment cannot starve the rest.
            $payment->touch();
        }

        return $result;
    }

    /**
     * Card payments started with Paystack, not finished, and old enough that the customer
     * has had time to come back on their own. Least recently checked first.
     *
     * @return Collection<int, Payment>
     */
    private function unresolved(): Collection
    {
        return Payment::query()
            ->where('method', PaymentMethod::Paystack)
            ->where('provider', 'paystack')
            ->where('status', PaymentStatus::Processing)
            ->where('created_at', '>=', now()->subHours((int) config('naijafresh.payments.reconcile.lookback_hours')))
            ->where('created_at', '<=', now()->subMinutes((int) config('naijafresh.payments.reconcile.minimum_age_minutes')))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit((int) config('naijafresh.payments.reconcile.batch_size'))
            ->get();
    }
}
