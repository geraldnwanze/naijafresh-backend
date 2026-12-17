<?php

namespace App\Notifications;

use App\Notifications\Concerns\QueuesEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A message to a customer about their savings plan: an installment paid, one
 * coming due or overdue, or the plan fully paid. Holds plain text snapshots so
 * a queued email says what was true when it was sent.
 */
class ContributionNotification extends Notification implements ShouldQueue
{
    use QueuesEmail;

    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public string $planReference,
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
            ->action('View your savings plan', rtrim((string) config('app.frontend_url'), '/').'/savings/'.$this->planReference);
    }

    /**
     * @return array{kind: string, title: string, body: string, url: string, order_id: null, order_reference: null, plan_reference: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'url' => '/savings/'.$this->planReference,
            'order_id' => null,
            'order_reference' => null,
            'plan_reference' => $this->planReference,
        ];
    }
}
