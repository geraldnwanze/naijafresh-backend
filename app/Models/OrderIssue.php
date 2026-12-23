<?php

namespace App\Models;

use App\Enums\OrderIssueReason;
use App\Enums\OrderIssueStatus;
use App\Enums\RefundPreference;
use App\Models\Concerns\Auditable;
use Database\Factories\OrderIssueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's report that something in a delivered order was bad, damaged,
 * missing or wrong, and how staff settled it.
 */
class OrderIssue extends Model
{
    /** @use HasFactory<OrderIssueFactory> */
    use Auditable, HasFactory;

    /**
     * Mirrors the column defaults so just-created models behave.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
        'refund_kobo' => 0,
        'refund_credit_kobo' => 0,
        'refund_preference' => 'money',
    ];

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'user_id',
        'reason',
        'description',
        'status',
        'refund_kobo',
        'refund_credit_kobo',
        'refund_preference',
        'resolution_note',
        'resolved_at',
        'resolved_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => OrderIssueReason::class,
            'status' => OrderIssueStatus::class,
            'refund_kobo' => 'integer',
            'refund_credit_kobo' => 'integer',
            'refund_preference' => RefundPreference::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === OrderIssueStatus::Open;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<OrderItem, $this>
     */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(OrderItem::class, 'order_issue_item');
    }

    /**
     * @return HasMany<OrderIssuePhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(OrderIssuePhoto::class);
    }
}
