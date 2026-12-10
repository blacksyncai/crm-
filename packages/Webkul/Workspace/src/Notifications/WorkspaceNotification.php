<?php

namespace Webkul\Workspace\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Webkul\Workspace\Models\NotificationSettingProxy;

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

    /** Recheck at delivery time so old queued score/reminder emails are discarded. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail') {
            return true;
        }
        $settings = NotificationSettingProxy::modelClass()::query()->find($notifiable->id);

        return (bool) $notifiable->status && Notifier::mailEnabled()
            && in_array($this->type, Notifier::EMAIL_TYPES, true)
            && ($settings?->email_enabled ?? true)
            && ! in_array($this->type, $settings?->muted_types ?? [], true);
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
