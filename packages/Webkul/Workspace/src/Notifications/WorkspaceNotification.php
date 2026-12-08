<?php

namespace Webkul\Workspace\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email copy of a workspace notification. The in-app copy is stored by the Notifier.
 */
class WorkspaceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $type,
        public string $title,
        public ?string $body = null,
        public ?string $url = null,
        public ?int $actorId = null,
        public array $channels = ['mail']
    ) {}

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->title)
            ->greeting(trans('workspace::app.notifications.mail.greeting', ['name' => strtok((string) $notifiable->name, ' ')]))
            ->line($this->title);

        if ($this->body) {
            $message->line($this->body);
        }

        if ($this->url) {
            $message->action(trans('workspace::app.notifications.mail.open'), $this->url);
        }

        return $message->salutation(trans('workspace::app.notifications.mail.footer', ['app' => config('app.name')]));
    }
}
