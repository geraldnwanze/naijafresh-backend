<?php

namespace App\Http\Resources;

use App\Models\ContributionPlan;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ContributionPlan
 */
class ContributionPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $installments = $this->installments;
        $next = $this->nextUnpaidInstallment();
        $paid = $this->paidKobo();

        return [
            'reference' => $this->reference,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'product' => [
                'id' => $this->product_id,
                'slug' => $this->whenLoaded('product', fn () => $this->product?->slug),
                'name' => $this->product_name,
                'image_url' => $this->product_image_url,
            ],
            'months' => $this->months,
            'pack_price_kobo' => $this->pack_price_kobo,
            'pack_price' => Money::format($this->pack_price_kobo),
            'delivery_fee_kobo' => $this->delivery_fee_kobo,
            'delivery_fee' => Money::format($this->delivery_fee_kobo),
            'total_kobo' => $this->total_kobo,
            'total' => Money::format($this->total_kobo),
            'paid_kobo' => $paid,
            'paid' => Money::format($paid),
            'remaining_kobo' => $this->total_kobo - $paid,
            'remaining' => Money::format($this->total_kobo - $paid),
            'installments_paid' => $installments->whereNotNull('paid_at')->count(),
            'has_overdue' => $installments->contains(fn ($i): bool => $i->isOverdue()),
            'next_installment' => $next === null ? null : new ContributionInstallmentResource($next),
            'can_choose_delivery' => $this->status->value === 'paid_up',
            'can_cancel' => $this->canBeCancelled(),
            // Set while the pack could not be handed over today; the customer is told, staff are alerted.
            'fulfilment_issue' => $this->canBeCancelled() ? $this->fulfilmentIssue() : null,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'refunded_kobo' => $this->refunded_kobo,
            'refunded' => Money::format($this->refunded_kobo),
            'refund_due_kobo' => $this->refundDueKobo(),
            'refund_due' => Money::format($this->refundDueKobo()),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'refund_note' => $this->when($request->user()?->isAdmin() ?? false, $this->refund_note),
            'order_reference' => $this->whenLoaded('order', fn () => $this->order?->reference),
            'installments' => ContributionInstallmentResource::collection($installments),
            'customer' => $this->when(
                $request->user()?->isAdmin() ?? false,
                fn () => $this->whenLoaded('user', fn () => [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                ]),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
