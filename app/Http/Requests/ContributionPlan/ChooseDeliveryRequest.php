<?php

namespace App\Http\Requests\ContributionPlan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChooseDeliveryRequest extends FormRequest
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
            'contact' => ['required', 'array'],
            'contact.first_name' => ['required', 'string', 'max:80'],
            'contact.last_name' => ['required', 'string', 'max:80'],
            'contact.phone' => ['required', 'string', 'max:30'],
            'contact.email' => ['required', 'string', 'email', 'max:255'],

            'delivery' => ['required', 'array'],
            'delivery.street' => ['required', 'string', 'max:255'],
            'delivery.area' => ['required', 'string', 'max:120'],
            'delivery.city' => ['required', 'string', 'max:120'],
            'delivery.state' => ['nullable', 'string', 'max:120'],
            'delivery.country' => ['nullable', 'string', 'max:120'],
            'delivery.notes' => ['nullable', 'string', 'max:500'],

            'delivery_window_id' => ['required', 'integer', Rule::exists('delivery_windows', 'id')->where('is_active', true)],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
