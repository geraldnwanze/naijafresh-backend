<?php

namespace App\Http\Resources;

use App\Models\OrderIssue;
use App\Models\OrderItem;
use App\Services\Orders\OrderIssueService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderIssue
 */
class OrderIssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()?->isAdmin() ?? false;

        return [
            'id' => $this->id,
            'reason' => $this->reason->value,
            'reason_label' => $this->reason->label(),
            'description' => $this->description,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'quantity_label' => $item->quantityLabel(),
                'line_total' => Money::format($item->line_total_kobo),
            ])->values()),
            'refund_kobo' => $this->refund_kobo,
            'refund' => Money::format($this->refund_kobo),
            'refund_credit_kobo' => $this->refund_credit_kobo,
            'refund_credit' => Money::format($this->refund_credit_kobo),
            'refund_preference' => $this->refund_preference->value,
            'resolution_note' => $this->resolution_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),

            // Staff only.
            'order' => $this->when($isAdmin && $this->relationLoaded('order'), fn (): array => [
                'id' => $this->order->id,
                'reference' => $this->order->reference,
                'customer_name' => trim("{$this->order->contact_first_name} {$this->order->contact_last_name}"),
                'customer_phone' => $this->order->contact_phone,
                'customer_email' => $this->order->contact_email,
                'payment_status' => $this->order->payment?->status->value,
            ]),
            // Only on the single-report view: photos are large.
            'photos' => $this->when($isAdmin && $this->relationLoaded('photos'), fn () => $this->photos->map->dataUrl()->values()),
            // What a full refund would look like: money to send, and credit added automatically.
            'full_refund_split' => $this->when(
                $isAdmin && $this->relationLoaded('photos'),
                function (): array {
                    $service = app(OrderIssueService::class);

                    return $service->splitRefund($this->resource, $service->maxRefundKobo($this->resource));
                },
            ),
            'max_refund_kobo' => $this->when(
                $isAdmin && $this->relationLoaded('photos'),
                fn () => app(OrderIssueService::class)->maxRefundKobo($this->resource),
            ),
        ];
    }
}
