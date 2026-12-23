<?php

namespace App\Http\Requests\OrderIssue;

use App\Enums\OrderIssueStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveOrderIssueRequest extends FormRequest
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
            'outcome' => ['required', Rule::enum(OrderIssueStatus::class)->except([OrderIssueStatus::Open])],
            // Refunds only; leave out to refund the reported items in full.
            'amount_kobo' => ['nullable', 'integer', 'min:1'],
            // The customer sees this, and a refusal must say why.
            'note' => ['nullable', 'required_if:outcome,rejected', 'string', 'max:500'],
        ];
    }
}
