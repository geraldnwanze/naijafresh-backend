<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\StoreCreditNotification;
use App\Support\Money;

class StoreCreditNotifier extends Notifier
{
    public function added(User $customer, int $amountKobo, string $note): void
    {
        $this->send($customer, new StoreCreditNotification(
            Money::format($amountKobo).' store credit added',
            trim('You can use it at checkout. '.$note),
        ));
    }
}
