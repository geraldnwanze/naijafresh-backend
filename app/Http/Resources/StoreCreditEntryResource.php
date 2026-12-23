<?php

namespace App\Http\Resources;

use App\Models\StoreCreditEntry;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StoreCreditEntry
 */
class StoreCreditEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'amount_kobo' => $this->amount_kobo,
            'amount' => ($this->amount_kobo < 0 ? '−' : '+').Money::format(abs($this->amount_kobo)),
            'description' => $this->description,
            'order_id' => $this->order_id,
            'created_at' => $this->created_at?->toIso8601String(),
            // Staff list only.
            'customer' => $this->whenLoaded('user', fn (): array => ['name' => $this->user->name, 'email' => $this->user->email]),
        ];
    }
}
