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

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Paying',
            self::PaidUp => 'Paid up',
            self::Ordered => 'Ordered',
        };
    }
}
