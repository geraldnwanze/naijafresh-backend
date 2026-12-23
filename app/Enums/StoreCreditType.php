<?php

namespace App\Enums;

enum StoreCreditType: string
{
    case Refund = 'refund';
    case Goodwill = 'goodwill';
    case Spent = 'spent';
    case Returned = 'returned';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::Refund => 'Refund',
            self::Goodwill => 'Goodwill',
            self::Spent => 'Used on an order',
            self::Returned => 'Returned from a cancelled order',
            self::Correction => 'Correction',
        };
    }
}
