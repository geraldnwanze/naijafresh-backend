<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the customer their problem report was received or settled.
 */
class OrderIssueNotification extends OrderNotification
{
    public function __construct(
        Order $order,
        public string $kind,
        public string $title,
        public string $body,
    ) {
        parent::__construct($order);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting("Hello {$this->order->contact_first_name}")
            ->line($this->body)
            ->action('View your order', $this->orderUrl());
    }

    /**
     * @return array{kind: string, title: string, body: string, url: string, order_id: int, order_reference: string}
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload($this->kind, $this->title, $this->body);
    }
}
