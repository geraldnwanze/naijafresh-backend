<?php

namespace App\Models;

use App\Enums\StoreCreditType;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One movement of a customer's store credit. Entries are never edited. */
class StoreCreditEntry extends Model
{
    use Auditable;

    /** @var list<string> */
    protected $fillable = ['user_id', 'amount_kobo', 'type', 'description', 'order_id', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StoreCreditType::class,
            'amount_kobo' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
