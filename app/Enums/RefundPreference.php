<?php

namespace App\Enums;

/** How the customer wants to be paid back, if they are. */
enum RefundPreference: string
{
    case Money = 'money';
    case Credit = 'credit';
}
