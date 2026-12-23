<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class AdjustStoreCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', function (string $attribute, mixed $value, Closure $fail): void {
                if (! User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])->exists()) {
                    $fail('No account uses that email address.');
                }
            }],
            // Negative takes credit back. Capped at ₦1,000,000 to catch typing slips.
            'amount_kobo' => ['required', 'integer', 'not_in:0', 'between:-100000000,100000000'],
            'note' => ['required', 'string', 'max:500'],
        ];
    }
}
