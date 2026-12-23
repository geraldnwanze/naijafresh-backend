<?php

namespace App\Notifications;

use App\Notifications\Concerns\QueuesEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a customer that staff have added store credit to their account. */
class StoreCreditNotification extends Notification implements ShouldQueue
{
    use QueuesEmail;

    public function __construct(
        public string $title,
        public string $body,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Hello '.($notifiable->name ?? ''))
            ->line($this->body)
            ->action('View your account', rtrim((string) config('app.frontend_url'), '/').'/account');
    }

    /**
     * @return array{kind: string, title: string, body: string, url: string, order_id: null, order_reference: null}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'store_credit_added',
            'title' => $this->title,
            'body' => $this->body,
            'url' => '/account',
            'order_id' => null,
            'order_reference' => null,
        ];
    }
}
