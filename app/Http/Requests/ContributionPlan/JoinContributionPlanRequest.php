<?php

namespace App\Http\Requests\ContributionPlan;

use Illuminate\Foundation\Http\FormRequest;

class JoinContributionPlanRequest extends FormRequest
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
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'months' => ['required', 'integer', 'min:2', 'max:24'],
        ];
    }
}
