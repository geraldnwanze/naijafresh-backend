<?php

namespace App\Services\Notifications;

use App\Models\ContributionInstallment;
use App\Models\ContributionPlan;
use App\Notifications\ContributionNotification;
use App\Notifications\ContributionStaffNotification;
use App\Support\Money;

/**
 * Savings-plan messages to the customer, and alerts to staff (bell + queued
 * email). Sent through Notifier, so nothing leaves before the surrounding
 * transaction commits.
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

    public function paidUpButShort(ContributionPlan $plan, string $issue): void
    {
        $this->send($plan->user, new ContributionNotification(
            'contribution_paid_up',
            "{$plan->product_name} is fully paid",
            'Your savings plan is fully paid. '.$issue.' We are sorting it out and will contact you; you can also cancel for a full refund.',
            $plan->reference,
        ));
    }

    public function cancelled(ContributionPlan $plan): void
    {
        $due = $plan->refundDueKobo();

        $this->send($plan->user, new ContributionNotification(
            'contribution_cancelled',
            "Your {$plan->product_name} savings plan is cancelled",
            $due === 0 && $plan->refunded_kobo > 0 ? Money::format($plan->refunded_kobo).' has been added to your store credit.' : ($due > 0
                ? 'We will refund the '.Money::format($due).' you paid. We will let you know once it has been sent.'
                : 'Nothing had been paid, so there is nothing to refund.'),
            $plan->reference,
        ));
    }

    public function refunded(ContributionPlan $plan, int $amountKobo): void
    {
        $left = $plan->refundDueKobo();

        $this->send($plan->user, new ContributionNotification(
            'contribution_refunded',
            Money::format($amountKobo).' refunded',
            Money::format($amountKobo)." has been refunded for your {$plan->product_name} savings plan.".($left > 0 ? ' '.Money::format($left).' is still to come.' : ''),
            $plan->reference,
        ));
    }

    public function refundedAsCredit(ContributionPlan $plan, int $amountKobo): void
    {
        $this->send($plan->user, new ContributionNotification(
            'contribution_refunded',
            Money::format($amountKobo).' added to your store credit',
            "The refund for your {$plan->product_name} savings plan is now store credit. Use it at checkout.",
            $plan->reference,
        ));
    }

    public function stockShort(ContributionPlan $plan, string $issue): void
    {
        $left = $plan->installments->whereNull('paid_at')->count();

        $this->send($this->admins(), new ContributionStaffNotification(
            'contribution_stock_short',
            "Savings plan pack unavailable: {$plan->product_name}",
            "{$issue} Plan {$plan->reference} ".($left === 0 ? 'is fully paid.' : "has {$left} installment(s) left.").' Restock it or contact the customer.',
            $plan->reference,
        ));
    }

    public function refundDue(ContributionPlan $plan, string $why): void
    {
        $this->send($this->admins(), new ContributionStaffNotification(
            'contribution_refund_due',
            'Refund due: '.Money::format($plan->refundDueKobo()),
            "Plan {$plan->reference} ({$plan->product_name}): {$why}",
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
