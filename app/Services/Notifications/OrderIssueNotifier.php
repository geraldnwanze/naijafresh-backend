<?php

namespace App\Services\Notifications;

use App\Models\OrderIssue;
use App\Notifications\OrderIssueNotification;
use App\Notifications\OrderIssueStaffNotification;
use App\Support\Money;

/**
 * Messages about problem reports, sent through Notifier so nothing leaves
 * before the surrounding transaction commits.
 */
class OrderIssueNotifier extends Notifier
{
    public function reported(OrderIssue $issue): void
    {
        $order = $issue->order;

        $this->send($order->user, new OrderIssueNotification(
            $order,
            'order_issue_received',
            'We have your report',
            "We are looking at the problem you reported on order {$order->reference} and will get back to you.",
        ));

        $this->send($this->admins(), new OrderIssueStaffNotification(
            $order,
            $issue->id,
            "Problem reported: {$order->reference}",
            "{$issue->reason->label()}: {$issue->description}",
        ));
    }

    public function resolved(OrderIssue $issue): void
    {
        $order = $issue->order;
        $reference = $order->reference;

        [$title, $body] = match (true) {
            $issue->refund_kobo > 0 => [
                Money::format($issue->refund_kobo).' refunded',
                Money::format($issue->refund_kobo)." has been refunded for the problem on order {$reference}.".($issue->refund_credit_kobo > 0 ? ' '.Money::format($issue->refund_credit_kobo).' of it is now store credit.' : ''),
            ],
            $issue->status->value === 'replaced' => [
                'Your replacement is arranged',
                "We are replacing the item you reported on order {$reference}.",
            ],
            default => [
                'About your report',
                "We could not accept the problem reported on order {$reference}.",
            ],
        };

        $this->send($order->user, new OrderIssueNotification(
            $order,
            'order_issue_resolved',
            $title,
            trim($body.' '.$issue->resolution_note),
        ));
    }
}
