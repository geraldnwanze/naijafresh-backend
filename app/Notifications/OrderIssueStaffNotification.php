<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells staff a customer has reported a problem. Super admins get the bell only.
 */
class OrderIssueStaffNotification extends OrderNotification
{
    public function __construct(
        Order $order,
        public int $issueId,
        public string $title,
        public string $body,
    ) {
        parent::__construct($order);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && ! $notifiable->receivesStaffEmails() ? ['database'] : ['database', 'mail'];
    }

    public function mailRecipient(User $notifiable): string
    {
        return $notifiable->email;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->line($this->body)
            ->action('Open the report', $this->orderUrl());
    }

    protected function orderPath(): string
    {
        return '/admin/issues/'.$this->issueId;
    }

    /**
     * @return array{kind: string, title: string, body: string, url: string, order_id: int, order_reference: string}
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload('order_issue_reported', $this->title, $this->body);
    }
}
