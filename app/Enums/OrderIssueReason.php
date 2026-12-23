<?php

namespace App\Enums;

enum OrderIssueReason: string
{
    case Spoiled = 'spoiled';
    case Damaged = 'damaged';
    case Missing = 'missing';
    case Wrong = 'wrong';

    public function label(): string
    {
        return match ($this) {
            self::Spoiled => 'Spoiled or gone bad',
            self::Damaged => 'Damaged',
            self::Missing => 'Missing from my order',
            self::Wrong => 'Wrong item',
        };
    }

    /** A missing item can't be photographed; everything else must be shown. */
    public function needsPhoto(): bool
    {
        return $this !== self::Missing;
    }
}
