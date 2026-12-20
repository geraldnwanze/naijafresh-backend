<?php

namespace App\Http\Requests\ContributionPlan;

use Illuminate\Foundation\Http\FormRequest;

class RecordRefundRequest extends FormRequest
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
            // Leave out to refund everything still owed.
            'amount_kobo' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
