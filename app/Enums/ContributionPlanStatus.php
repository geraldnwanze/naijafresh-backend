<?php

namespace App\Enums;

enum ContributionPlanStatus: string
{
    /** Installments are still being paid. */
    case Active = 'active';

    /** Every installment is paid; the customer can now choose where to have the pack delivered. */
    case PaidUp = 'paid_up';

    /** An order has been placed for the pack, so it is on its way. */
    case Ordered = 'ordered';

    /** Stopped before delivery. Whatever was paid is refunded by staff. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Paying',
            self::PaidUp => 'Paid up',
            self::Ordered => 'Ordered',
            self::Cancelled => 'Cancelled',
        };
    }
}
