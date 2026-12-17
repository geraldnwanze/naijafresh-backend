<?php

namespace App\Models;

use App\Enums\ContributionPlanStatus;
use App\Models\Concerns\Auditable;
use Database\Factories\ContributionPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer paying for a food pack month by month. Once every installment is
 * paid the customer picks a delivery and an ordinary order is placed.
 */
class ContributionPlan extends Model
{
    /** @use HasFactory<ContributionPlanFactory> */
    use Auditable, HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'reference',
        'user_id',
        'product_id',
        'product_name',
        'product_image_url',
        'months',
        'pack_price_kobo',
        'delivery_fee_kobo',
        'total_kobo',
        'status',
        'completed_at',
        'order_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContributionPlanStatus::class,
            'months' => 'integer',
            'pack_price_kobo' => 'integer',
            'delivery_fee_kobo' => 'integer',
            'total_kobo' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<ContributionInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(ContributionInstallment::class)->orderBy('number');
    }

    public function paidKobo(): int
    {
        return (int) $this->installments->whereNotNull('paid_at')->sum('amount_kobo');
    }

    public function nextUnpaidInstallment(): ?ContributionInstallment
    {
        return $this->installments->whereNull('paid_at')->sortBy('number')->first();
    }

    public function isFullyPaid(): bool
    {
        return $this->installments->isNotEmpty() && $this->installments->whereNull('paid_at')->isEmpty();
    }

    /**
     * @return list<string>
     */
    public static function auditedEvents(): array
    {
        return ['updated'];
    }
}
