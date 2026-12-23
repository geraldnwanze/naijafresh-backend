<?php

namespace App\Services\Orders;

use App\Enums\ActivityEvent;
use App\Enums\ExpenseCategory;
use App\Enums\OrderIssueReason;
use App\Enums\OrderIssueStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundPreference;
use App\Enums\StoreCreditType;
use App\Exceptions\OrderIssueException;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderIssue;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Credit\StoreCreditService;
use App\Services\Notifications\OrderIssueNotifier;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The returns rules: what can be reported, for how long, and how staff settle
 * it. Food isn't sent back; the item is replaced or its price refunded.
 */
class OrderIssueService
{
    public function __construct(
        private readonly OrderIssueNotifier $notifier,
        private readonly ActivityLogger $activity,
        private readonly StoreCreditService $credit,
    ) {}

    /** The moment reporting closes, or null when the order hasn't been delivered. */
    public function reportableUntil(Order $order): ?CarbonInterface
    {
        if ($order->status !== OrderStatus::Delivered || $order->delivered_at === null) {
            return null;
        }

        return $order->delivered_at->copy()->addHours((int) config('naijafresh.issues.window_hours'));
    }

    /**
     * Items not already covered by a report. A declined report still counts, so
     * the same complaint can't be filed again and again.
     *
     * @return list<int>
     */
    public function reportableItemIds(Order $order): array
    {
        $until = $this->reportableUntil($order);

        if ($until === null || $until->isPast()) {
            return [];
        }

        $reported = $order->issues()->with('items:id')->get()->flatMap(fn (OrderIssue $issue) => $issue->items->modelKeys());

        return $order->items()->pluck('id')->diff($reported)->values()->all();
    }

    /**
     * @param  array{reason: string, description: string, item_ids: list<int>, photos?: list<string>, refund_preference?: string|null}  $data  photos are validated data URLs
     */
    public function report(Order $order, User $customer, array $data): OrderIssue
    {
        return DB::transaction(function () use ($order, $customer, $data): OrderIssue {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $until = $this->reportableUntil($order);

            if ($until === null) {
                throw OrderIssueException::because('You can report a problem once the order has been delivered.');
            }

            if ($until->isPast()) {
                throw OrderIssueException::because('Problems must be reported within '.config('naijafresh.issues.window_hours').' hours of delivery.');
            }

            if (array_diff($data['item_ids'], $this->reportableItemIds($order)) !== []) {
                throw OrderIssueException::because('One of those items has already been reported, or is not part of this order.');
            }

            $issue = OrderIssue::create([
                'order_id' => $order->id,
                'user_id' => $customer->id,
                'reason' => OrderIssueReason::from($data['reason']),
                'description' => $data['description'],
                'refund_preference' => $data['refund_preference'] ?? RefundPreference::Money->value,
            ]);

            $issue->items()->attach($data['item_ids']);

            foreach ($data['photos'] ?? [] as $photo) {
                [$header, $base64] = explode(',', $photo, 2);
                $issue->photos()->create([
                    'mime' => substr($header, strlen('data:'), -strlen(';base64')),
                    'data' => $base64,
                ]);
            }

            $this->activity->log(ActivityEvent::OrderIssueReported, "Problem reported on order {$order->reference}", $issue, [
                'reason' => $issue->reason->value,
            ]);

            $this->notifier->reported($issue->setRelation('order', $order));

            return $issue;
        });
    }

    /** The most that can still be refunded: the items' price, within what the order cost. */
    public function maxRefundKobo(OrderIssue $issue): int
    {
        $alreadyRefunded = (int) OrderIssue::query()->where('order_id', $issue->order_id)->sum('refund_kobo');

        return max(0, min(
            (int) $issue->items->sum('line_total_kobo'),
            $issue->order->total_kobo - $alreadyRefunded,
        ));
    }

    /**
     * How a refund of this size is paid back. Money only goes out up to what the
     * customer paid as money, so store credit can never be cashed out.
     *
     * @return array{money_kobo: int, credit_kobo: int}
     */
    public function splitRefund(OrderIssue $issue, int $refundKobo): array
    {
        if ($issue->refund_preference === RefundPreference::Credit) {
            return ['money_kobo' => 0, 'credit_kobo' => $refundKobo];
        }

        $moneyRefunded = (int) OrderIssue::query()->where('order_id', $issue->order_id)
            ->selectRaw('COALESCE(SUM(refund_kobo - refund_credit_kobo), 0) AS total')->value('total');
        $money = min($refundKobo, max(0, $issue->order->amountDueKobo() - $moneyRefunded));

        return ['money_kobo' => $money, 'credit_kobo' => $refundKobo - $money];
    }

    /**
     * Records what staff did. Money is sent by hand first; store credit is added
     * here. Either way the refund is booked as an expense so profit stays right.
     */
    public function resolve(OrderIssue $issue, User $staff, OrderIssueStatus $outcome, ?int $amountKobo, ?string $note): OrderIssue
    {
        return DB::transaction(function () use ($issue, $staff, $outcome, $amountKobo, $note): OrderIssue {
            // Lock the order too: two reports on it must not refund past its total.
            Order::query()->lockForUpdate()->findOrFail($issue->order_id);
            $issue = OrderIssue::query()->lockForUpdate()->with(['items', 'order.payment'])->findOrFail($issue->id);

            if (! $issue->isOpen()) {
                throw OrderIssueException::because('This report has already been settled.');
            }

            $refund = 0;
            $creditPart = 0;

            if ($outcome === OrderIssueStatus::Refunded) {
                if ($issue->order->payment?->status !== PaymentStatus::Paid) {
                    throw OrderIssueException::because('Nothing has been paid for this order, so there is nothing to refund.');
                }

                $max = $this->maxRefundKobo($issue);
                $refund = $amountKobo ?? $max;

                if ($refund < 1 || $refund > $max) {
                    throw OrderIssueException::because('The refund must be more than zero and at most '.Money::format($max).'.');
                }

                $creditPart = $this->splitRefund($issue, $refund)['credit_kobo'];

                if ($creditPart > 0) {
                    $this->credit->add($issue->order->user, $creditPart, StoreCreditType::Refund, "Refund for order {$issue->order->reference}", $issue->order, $staff);
                }

                Expense::create([
                    'category' => ExpenseCategory::Refunds,
                    'description' => "Refund for order {$issue->order->reference}",
                    'amount_kobo' => $refund,
                    'incurred_on' => now((string) config('naijafresh.timezone'))->toDateString(),
                ]);
            }

            $issue->update([
                'status' => $outcome,
                'refund_kobo' => $refund,
                'refund_credit_kobo' => $creditPart,
                'resolution_note' => $note,
                'resolved_at' => now(),
                'resolved_by' => $staff->id,
            ]);

            $this->activity->log(ActivityEvent::OrderIssueResolved, "Problem on order {$issue->order->reference}: {$outcome->label()}", $issue, [
                'outcome' => $outcome->value,
                'refund_kobo' => $refund,
            ]);

            $this->notifier->resolved($issue);

            return $issue;
        });
    }
}
