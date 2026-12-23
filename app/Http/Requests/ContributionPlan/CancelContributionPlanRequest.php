<?php

namespace App\Http\Requests\ContributionPlan;

use App\Enums\RefundPreference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelContributionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
            // The customer's choice; ignored when staff cancel.
            'refund_preference' => ['nullable', Rule::enum(RefundPreference::class)],
        ];
    }
}
