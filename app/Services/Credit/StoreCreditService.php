<?php

namespace App\Services\Credit;

use App\Enums\ActivityEvent;
use App\Enums\ExpenseCategory;
use App\Enums\StoreCreditType;
use App\Exceptions\StoreCreditException;
use App\Models\Expense;
use App\Models\Order;
use App\Models\StoreCreditEntry;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Notifications\StoreCreditNotifier;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Store credit: money the shop owes a customer that can only be spent here.
 * Customers can't top it up or withdraw it.
 */
class StoreCreditService
{
    public function __construct(
        private readonly StoreCreditNotifier $notifier,
        private readonly ActivityLogger $activity,
    ) {}

    public function balanceKobo(User $user): int
    {
        return (int) StoreCreditEntry::query()->where('user_id', $user->id)->sum('amount_kobo');
    }

    public function add(User $user, int $amountKobo, StoreCreditType $type, string $description, ?Order $order = null, ?User $by = null): StoreCreditEntry
    {
        return StoreCreditEntry::create([
            'user_id' => $user->id,
            'amount_kobo' => $amountKobo,
            'type' => $type,
            'description' => $description,
            'order_id' => $order?->id,
            'created_by' => $by?->id,
        ]);
    }

    /**
     * Takes up to $totalKobo of the customer's credit for an order and returns
     * how much was used. Must run inside the order's transaction: the user row
     * is locked so two checkouts can't spend the same credit.
     */
    public function spendOnOrder(User $user, Order $order, int $totalKobo): int
    {
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $used = min(max($this->balanceKobo($user), 0), $totalKobo);

        if ($used > 0) {
            $this->add($user, -$used, StoreCreditType::Spent, "Used on order {$order->reference}", $order);
        }

        return $used;
    }

    /** Gives back the credit spent on a cancelled order. Safe to call twice. */
    public function returnForOrder(Order $order): void
    {
        if ($order->store_credit_kobo < 1) {
            return;
        }

        User::query()->whereKey($order->user_id)->lockForUpdate()->first();

        $alreadyReturned = StoreCreditEntry::query()
            ->where('order_id', $order->id)
            ->where('type', StoreCreditType::Returned->value)
            ->exists();

        if (! $alreadyReturned) {
            $this->add($order->user, $order->store_credit_kobo, StoreCreditType::Returned, "Order {$order->reference} was cancelled", $order);
        }
    }

    /**
     * Staff add goodwill credit, or take some back to correct a mistake. Either
     * way it is booked against "Customer refunds" so profit stays right.
     */
    public function adjust(User $customer, User $staff, int $amountKobo, string $note): StoreCreditEntry
    {
        return DB::transaction(function () use ($customer, $staff, $amountKobo, $note): StoreCreditEntry {
            User::query()->whereKey($customer->id)->lockForUpdate()->first();

            $balance = $this->balanceKobo($customer);

            if ($balance + $amountKobo < 0) {
                throw StoreCreditException::because('You can take back at most the '.Money::format($balance).' they still have.');
            }

            $type = $amountKobo > 0 ? StoreCreditType::Goodwill : StoreCreditType::Correction;
            $entry = $this->add($customer, $amountKobo, $type, $note, by: $staff);

            Expense::create([
                'category' => ExpenseCategory::Refunds,
                'description' => "Store credit {$type->label()}: {$customer->email}",
                'amount_kobo' => $amountKobo,
                'incurred_on' => now((string) config('naijafresh.timezone'))->toDateString(),
            ]);

            $this->activity->log(ActivityEvent::StoreCreditAdjusted, "Store credit for {$customer->email} changed by ".Money::format($amountKobo), $entry, [
                'amount_kobo' => $amountKobo,
            ], $staff);

            if ($amountKobo > 0) {
                $this->notifier->added($customer, $amountKobo, $note);
            }

            return $entry;
        });
    }
}
