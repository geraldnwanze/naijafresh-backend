<?php

namespace App\Enums;

enum OrderIssueStatus: string
{
    case Open = 'open';
    case Refunded = 'refunded';
    case Replaced = 'replaced';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Being looked at',
            self::Refunded => 'Refunded',
            self::Replaced => 'Replacement arranged',
            self::Rejected => 'Declined',
        };
    }
}
