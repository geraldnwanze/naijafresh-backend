<?php

namespace App\Services\Contributions;

use App\Enums\ActivityEvent;
use App\Enums\ContributionPlanStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StoreCreditType;
use App\Exceptions\ContributionException;
use App\Models\ContributionInstallment;
use App\Models\ContributionPlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Cart\DeliveryFeeCalculator;
use App\Services\Credit\StoreCreditService;
use App\Services\Notifications\ContributionNotifier;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentService;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lets a customer pay for a food pack in monthly installments. The first
 * installment is due on the day they join, then one a month. When the last is
 * paid the customer chooses a delivery and an ordinary order is placed.
 *
 * Stock is not held for a plan. Instead staff are warned when the pack is
 * short while a plan is still running, and again when a plan is paid up with
 * the pack unavailable. A plan can be cancelled until it is ordered; staff
 * then refund what was paid (outside the app, since money is moved by hand)
 * and record it here.
 */
class ContributionService
{
    public function __construct(
        private readonly DeliveryFeeCalculator $deliveryFee,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly OrderService $orders,
        private readonly ContributionNotifier $notifier,
        private readonly ActivityLogger $activity,
        private readonly StoreCreditService $credit,
    ) {}

    /**
     * What each month costs for every option a pack offers.
     *
     * @return list<array{months: int, monthly_kobo: int, first_kobo: int, total_kobo: int}>
     */
    public function options(Product $product): array
    {
        $total = $product->price_kobo + $this->deliveryFee->forSubtotal($product->price_kobo);

        return array_map(function (int $months) use ($total): array {
            $amounts = $this->split($total, $months);

            return [
                'months' => $months,
                'monthly_kobo' => end($amounts),
                'first_kobo' => $amounts[0],
                'total_kobo' => $total,
            ];
        }, $product->installmentMonths());
    }

    public function join(User $user, Product $product, int $months): ContributionPlan
    {
        if (! $product->isPurchasable()) {
            throw ContributionException::because("\"{$product->name}\" is currently unavailable or out of stock.");
        }

        if (! in_array($months, $product->installmentMonths(), true)) {
            throw ContributionException::because("\"{$product->name}\" cannot be paid over {$months} months.");
        }

        $fee = $this->deliveryFee->forSubtotal($product->price_kobo);
        $total = $product->price_kobo + $fee;

        return DB::transaction(function () use ($user, $product, $months, $fee, $total): ContributionPlan {
            $plan = new ContributionPlan([
                'reference' => Reference::contributionPlan(),
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_image_url' => $product->image_url,
                'months' => $months,
                'pack_price_kobo' => $product->price_kobo,
                'delivery_fee_kobo' => $fee,
                'total_kobo' => $total,
                'status' => ContributionPlanStatus::Active,
            ]);
            $plan->user()->associate($user);
            $plan->save();

            $start = Carbon::today();

            foreach ($this->split($total, $months) as $index => $amount) {
                $plan->installments()->create([
                    'number' => $index + 1,
                    'amount_kobo' => $amount,
                    'due_on' => $start->copy()->addMonthsNoOverflow($index),
                ]);
            }

            $this->activity->log(ActivityEvent::ContributionJoined, "Savings plan {$plan->reference} started for {$product->name}", $plan, [
                'months' => $months,
                'total_kobo' => $total,
            ], $user);

            return $plan->load('installments');
        });
    }

    /**
     * Begins an online card payment for an installment. Installments are paid
     * in order, so only the earliest unpaid one can be started.
     *
     * @return array{payment: Payment, init: array<string, mixed>|null}
     */
    public function startPayment(ContributionInstallment $installment): array
    {
        $plan = $installment->plan->load('installments');

        $this->assertPayable($installment);

        $payment = $installment->payments()->create([
            'provider' => $this->gateways->defaultDriver(),
            'method' => PaymentMethod::Paystack,
            'status' => PaymentStatus::Pending,
            'currency' => config('naijafresh.currency'),
            'amount_kobo' => $installment->amount_kobo,
            'reference' => Reference::payment(),
            'meta' => ['contribution_plan' => $plan->reference],
        ]);

        return ['payment' => $payment, 'init' => $this->payments->initialize($payment)];
    }

    /**
     * Staff record an offline payment (a bank transfer, cash at the office).
     */
    public function recordManualPayment(ContributionInstallment $installment, ?User $by = null): void
    {
        $this->assertPayable($installment->load('plan.installments'));

        DB::transaction(function () use ($installment): void {
            $payment = $installment->payments()->create([
                'provider' => 'manual',
                'method' => PaymentMethod::BankTransfer,
                'status' => PaymentStatus::Paid,
                'currency' => config('naijafresh.currency'),
                'amount_kobo' => $installment->amount_kobo,
                'reference' => Reference::payment(),
                'paid_at' => now(),
                'meta' => ['recorded_manually' => true],
            ]);

            $this->onInstallmentPaid($payment);
        });
    }

    /**
     * A card payment for an installment has settled. Safe to call twice (the
     * customer's return and the gateway webhook both report it).
     */
    public function onInstallmentPaid(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            /** @var ContributionInstallment $installment */
            $installment = ContributionInstallment::query()
                ->whereKey($payment->contribution_installment_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($installment->isPaid()) {
                return;
            }

            $installment->forceFill(['paid_at' => $payment->paid_at ?? now()])->save();

            $plan = $installment->plan()->first()->load('installments', 'product', 'user');

            $this->activity->log(ActivityEvent::InstallmentPaid, "Installment {$installment->number} of plan {$plan->reference} paid", $plan, [
                'amount_kobo' => $installment->amount_kobo,
                'payment_reference' => $payment->reference,
            ], $plan->user);

            // A card payment can settle after the plan was cancelled. The money is
            // in, so it is owed back; the plan stays cancelled.
            if ($plan->isCancelled()) {
                $this->notifier->refundDue($plan, "installment {$installment->number} was paid after the plan was cancelled.");

                return;
            }

            if ($plan->isFullyPaid()) {
                $plan->forceFill([
                    'status' => ContributionPlanStatus::PaidUp,
                    'completed_at' => now(),
                ])->save();

                $issue = $plan->fulfilmentIssue();

                if ($issue === null) {
                    $this->notifier->paidUp($plan);
                } else {
                    $this->notifier->paidUpButShort($plan, $issue);
                    $this->notifier->stockShort($plan, $issue);
                }

                return;
            }

            $this->notifier->installmentPaid($installment);
        });
    }

    /**
     * Places the order for a fully paid plan, using the delivery the customer chose.
     *
     * @param  array<string, mixed>  $data
     */
    public function placeOrder(ContributionPlan $plan, array $data): Order
    {
        return DB::transaction(function () use ($plan, $data): Order {
            $locked = ContributionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ContributionPlanStatus::PaidUp) {
                throw ContributionException::because(
                    $locked->status === ContributionPlanStatus::Ordered
                        ? 'This plan has already been ordered.'
                        : 'Finish paying every installment before choosing a delivery.',
                );
            }

            $order = $this->orders->placeForContribution($locked->load('user', 'product'), $data);

            $locked->forceFill([
                'status' => ContributionPlanStatus::Ordered,
                'order_id' => $order->id,
            ])->save();

            return $order;
        });
    }

    /**
     * Stops a plan that has not been ordered yet. Whatever was paid becomes a
     * refund for staff to send and record. A plan that was never paid on needs none.
     */
    public function cancel(ContributionPlan $plan, ?User $by = null, ?string $reason = null, bool $asCredit = false): ContributionPlan
    {
        return DB::transaction(function () use ($plan, $by, $reason, $asCredit): ContributionPlan {
            $locked = ContributionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCancelled()) {
                throw ContributionException::because('This plan is already cancelled.');
            }

            if (! $locked->canBeCancelled()) {
                throw ContributionException::because('This plan has already been ordered, so it can no longer be cancelled.');
            }

            $locked->forceFill([
                'status' => ContributionPlanStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();

            $locked->load('installments', 'user');

            $this->activity->log(ActivityEvent::ContributionCancelled, "Savings plan {$locked->reference} cancelled", $locked, [
                'paid_kobo' => $locked->paidKobo(),
                'reason' => $reason,
            ], $by ?? $locked->user);

            if ($asCredit && $locked->refundDueKobo() > 0) {
                $this->addRefundToCredit($locked);
            }

            $this->notifier->cancelled($locked);

            // Staff cancelling it already know; a customer doing it is what staff need to hear about.
            if ($locked->refundDueKobo() > 0 && ($by === null || $by->is($locked->user))) {
                $this->notifier->refundDue($locked, 'the customer cancelled and is owed what they paid.');
            }

            return $locked;
        });
    }

    /**
     * Staff record money they have sent back for a cancelled plan. With no
     * amount, everything still owed is taken as refunded.
     */
    public function recordRefund(ContributionPlan $plan, User $by, ?int $amountKobo = null, ?string $note = null): ContributionPlan
    {
        return DB::transaction(function () use ($plan, $by, $amountKobo, $note): ContributionPlan {
            $locked = ContributionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $locked->load('installments', 'user');

            if (! $locked->isCancelled()) {
                throw ContributionException::because('Only a cancelled plan can be refunded. Cancel it first.');
            }

            $due = $locked->refundDueKobo();

            if ($due === 0) {
                throw ContributionException::because('Nothing is left to refund on this plan.');
            }

            $amount = $amountKobo ?? $due;

            if ($amount < 1 || $amount > $due) {
                throw ContributionException::because('The refund must be more than ₦0 and no more than the '.Money::format($due).' still owed.');
            }

            $locked->forceFill([
                'refunded_kobo' => $locked->refunded_kobo + $amount,
                'refunded_at' => now(),
                'refund_note' => $note ?? $locked->refund_note,
            ])->save();

            $this->activity->log(ActivityEvent::ContributionRefunded, 'Refunded '.Money::format($amount)." on plan {$locked->reference}", $locked, [
                'amount_kobo' => $amount,
                'refunded_kobo' => $locked->refunded_kobo,
            ], $by);

            $this->notifier->refunded($locked, $amount);

            return $locked;
        });
    }

    /**
     * The customer takes what they are owed as store credit. It happens at once,
     * with no money for staff to send.
     */
    public function refundAsCredit(ContributionPlan $plan): ContributionPlan
    {
        return DB::transaction(function () use ($plan): ContributionPlan {
            $locked = ContributionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $locked->load('installments', 'user');

            if (! $locked->isCancelled() || $locked->refundDueKobo() === 0) {
                throw ContributionException::because('There is nothing to refund on this plan.');
            }

            $amount = $locked->refundDueKobo();
            $this->addRefundToCredit($locked);
            $this->notifier->refundedAsCredit($locked, $amount);

            return $locked;
        });
    }

    private function addRefundToCredit(ContributionPlan $plan): void
    {
        $amount = $plan->refundDueKobo();

        $this->credit->add($plan->user, $amount, StoreCreditType::Refund, "Refund for cancelled savings plan {$plan->reference}");

        $plan->forceFill([
            'refunded_kobo' => $plan->refunded_kobo + $amount,
            'refunded_at' => now(),
            'refund_note' => 'Added to store credit.',
        ])->save();

        $this->activity->log(ActivityEvent::ContributionRefunded, 'Refunded '.Money::format($amount)." on plan {$plan->reference} as store credit", $plan, [
            'amount_kobo' => $amount,
            'refunded_kobo' => $plan->refunded_kobo,
        ], $plan->user);
    }

    private function assertPayable(ContributionInstallment $installment): void
    {
        if ($installment->plan->isCancelled()) {
            throw ContributionException::because('This plan has been cancelled.');
        }

        if ($installment->isPaid()) {
            throw ContributionException::because('This installment is already paid.');
        }

        $next = $installment->plan->nextUnpaidInstallment();

        if ($next === null || $next->id !== $installment->id) {
            throw ContributionException::because('Pay the earlier installments first.');
        }
    }

    /**
     * Splits $totalKobo into $months parts that add up exactly; any odd kobo
     * goes on the first installment so the rest are equal.
     *
     * @return list<int>
     */
    private function split(int $totalKobo, int $months): array
    {
        $base = intdiv($totalKobo, $months);
        $parts = array_fill(0, $months, $base);
        $parts[0] += $totalKobo - ($base * $months);

        return $parts;
    }
}
