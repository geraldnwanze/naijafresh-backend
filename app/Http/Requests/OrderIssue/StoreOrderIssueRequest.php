<?php

namespace App\Http\Requests\OrderIssue;

use App\Enums\OrderIssueReason;
use App\Enums\RefundPreference;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderIssueRequest extends FormRequest
{
    /** Photos are shrunk in the browser; this is the ceiling after decoding. */
    private const MAX_PHOTO_BYTES = 600 * 1024;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $needsPhoto = OrderIssueReason::tryFrom((string) $this->input('reason'))?->needsPhoto() ?? false;

        return [
            'reason' => ['required', Rule::enum(OrderIssueReason::class)],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'refund_preference' => ['nullable', Rule::enum(RefundPreference::class)],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'distinct'],
            'photos' => [Rule::requiredIf($needsPhoto), 'array', 'max:3'],
            'photos.*' => ['required', 'string', $this->photoRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['photos.required' => 'Add a photo showing the problem.'];
    }

    /** A JPEG, PNG or WebP data URL whose bytes really are that kind of image. */
    private function photoRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $valid = is_string($value) && preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', $value, $parts) === 1;
            $bytes = $valid ? base64_decode($parts[2], true) : false;

            if ($bytes === false || (getimagesizefromstring($bytes)['mime'] ?? null) !== $parts[1]) {
                $fail('Each photo must be a JPEG, PNG or WebP image.');
            } elseif (strlen($bytes) > self::MAX_PHOTO_BYTES) {
                $fail('Each photo must be smaller than 600 KB.');
            }
        };
    }
}
