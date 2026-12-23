<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderIssuePhoto extends Model
{
    /** @var list<string> */
    protected $fillable = ['order_issue_id', 'mime', 'data'];

    public function dataUrl(): string
    {
        return "data:{$this->mime};base64,{$this->data}";
    }

    /**
     * @return BelongsTo<OrderIssue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(OrderIssue::class, 'order_issue_id');
    }
}
