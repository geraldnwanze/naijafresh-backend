<?php

namespace App\Models;

use Database\Factories\ContributionInstallmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContributionInstallment extends Model
{
    /** @use HasFactory<ContributionInstallmentFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'contribution_plan_id',
        'number',
        'amount_kobo',
        'due_on',
        'paid_at',
        'due_soon_notified_at',
        'overdue_notified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'amount_kobo' => 'integer',
            'due_on' => 'date',
            'paid_at' => 'datetime',
            'due_soon_notified_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ContributionPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ContributionPlan::class, 'contribution_plan_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isPaid() && $this->due_on->isBefore(today());
    }
}
