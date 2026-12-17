<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Auditable, HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'contribution_installment_id',
        'provider',
        'method',
        'status',
        'currency',
        'amount_kobo',
        'reference',
        'provider_reference',
        'authorization_url',
        'paid_at',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount_kobo' => 'integer',
            'paid_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<ContributionInstallment, $this>
     */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(ContributionInstallment::class, 'contribution_installment_id');
    }

    /**
     * The customer who owes this payment, whether it is for an order or an installment.
     */
    public function payer(): ?User
    {
        return $this->order?->user ?? $this->installment?->plan?->user;
    }

    /**
     * Where the payment gateway sends its receipt.
     */
    public function payerEmail(): string
    {
        return $this->order?->contact_email ?? (string) $this->installment?->plan?->user?->email;
    }

    /**
     * @return list<string>
     */
    public static function auditedEvents(): array
    {
        return ['updated'];
    }

    /**
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return ['created_at', 'updated_at', 'authorization_url', 'meta'];
    }
}
