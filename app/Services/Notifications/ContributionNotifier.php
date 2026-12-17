<?php

namespace App\Services\Notifications;

use App\Models\ContributionInstallment;
use App\Models\ContributionPlan;
use App\Notifications\ContributionNotification;
use App\Support\Money;

/**
 * Savings-plan messages to the customer (bell + queued email). Sent through
 * Notifier, so nothing leaves before the surrounding transaction commits.
 */
class ContributionNotifier extends Notifier
{
    public function installmentPaid(ContributionInstallment $installment): void
    {
        $plan = $installment->plan;

        $this->send($plan->user, new ContributionNotification(
            'installment_paid',
            "Installment {$installment->number} of {$plan->months} received",
            Money::format($installment->amount_kobo)." towards your {$plan->product_name} has been received. Thank you!",
            $plan->reference,
        ));
    }

    public function paidUp(ContributionPlan $plan): void
    {
        $this->send($plan->user, new ContributionNotification(
            'contribution_paid_up',
            "{$plan->product_name} is fully paid",
            'Your savings plan is fully paid. Choose where and when you want it delivered.',
            $plan->reference,
        ));
    }

    public function dueSoon(ContributionInstallment $installment): void
    {
        $plan = $installment->plan;

        $this->send($plan->user, new ContributionNotification(
            'installment_due_soon',
            "Installment {$installment->number} is due soon",
            Money::format($installment->amount_kobo)." for your {$plan->product_name} is due on ".$installment->due_on->format('j M Y').'.',
            $plan->reference,
        ));
    }

    public function overdue(ContributionInstallment $installment): void
    {
        $plan = $installment->plan;

        $this->send($plan->user, new ContributionNotification(
            'installment_overdue',
            "Installment {$installment->number} is overdue",
            Money::format($installment->amount_kobo)." for your {$plan->product_name} was due on ".$installment->due_on->format('j M Y').'. Please pay as soon as you can.',
            $plan->reference,
        ));
    }
}
