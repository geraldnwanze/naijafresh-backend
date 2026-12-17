<?php

namespace App\Http\Resources;

use App\Models\ContributionInstallment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ContributionInstallment
 */
class ContributionInstallmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'amount_kobo' => $this->amount_kobo,
            'amount' => Money::format($this->amount_kobo),
            'due_on' => $this->due_on->toDateString(),
            'is_paid' => $this->isPaid(),
            'is_overdue' => $this->isOverdue(),
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
