<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\QueuesEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells staff a savings plan needs them: the pack may not be in stock when the
 * plan is paid up, or a cancelled plan is owed a refund. Plain text snapshots,
 * so a queued email says what was true when it was sent.
 */
class ContributionStaffNotification extends Notification implements ShouldQueue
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
        return $notifiable instanceof User && ! $notifiable->receivesStaffEmails() ? ['database'] : ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->line($this->body)
            ->action('Open the savings plan', $this->frontendUrl());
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
            'url' => '/admin/savings/'.$this->planReference,
            'order_id' => null,
            'order_reference' => null,
            'plan_reference' => $this->planReference,
        ];
    }

    private function frontendUrl(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/admin/savings/'.$this->planReference;
    }
}
