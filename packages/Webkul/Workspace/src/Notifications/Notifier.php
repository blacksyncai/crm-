<?php

namespace Webkul\Workspace\Notifications;

use Throwable;
use Webkul\Admin\Events\NotificationCreated;
use Webkul\Admin\Repositories\NotificationRepository;
use Webkul\Admin\Services\NotificationDriver;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Models\NotificationSettingProxy;

/**
 * Sends workspace notifications to users: in the app, and by email when enabled.
 *
 * In-app notifications are written to Krayin's own `notifications` table (entity type
 * `workspace`, the notification type as the action), so they show in the core admin bell
 * as well as the workspace one.
 */
class Notifier
{
    /**
     * Notification types and their icons, in the order the settings page lists them.
     */
    public const EMAIL_TYPES = ['lead_created'];

    public const TYPES = [
        'lead_created' => 'building',
        'lead_assigned' => 'building',
        'opportunity_assigned' => 'trophy',
        'deal_won' => 'trophy',
        'task_assigned' => 'task',
        'task_flagged' => 'alert',
        'task_comment' => 'chat',
        'task_due' => 'calendar',
        'email_received' => 'mail',
        'invite_accepted' => 'user',
        'signup_requested' => 'user',
        'sync_completed' => 'refresh',
        'sync_failed' => 'alert',
        'blacksync_hot' => 'sparkles',
    ];

    /**
     * Icons for Krayin's own notification entities.
     */
    public const ENTITY_ICONS = [
        'lead' => 'trophy',
        'person' => 'user',
        'activity' => 'task',
        'email' => 'mail',
        'quote' => 'file',
        'product' => 'layers',
    ];

    /**
     * Nesting depth of muted sections (imports, seeding).
     */
    protected static int $muted = 0;

    /**
     * Run a callback without sending notifications.
     */
    public static function muted(callable $callback): mixed
    {
        static::$muted++;

        try {
            return $callback();
        } finally {
            static::$muted--;
        }
    }

    /**
     * Whether notifications are currently muted.
     */
    public static function isMuted(): bool
    {
        return static::$muted > 0;
    }

    /**
     * The kind of a stored notification: the workspace type, or the core entity it is about.
     */
    public static function typeOf($notification): string
    {
        return $notification->entity_type === 'workspace' ? (string) $notification->action : (string) $notification->entity_type;
    }

    /**
     * The icon for a notification kind.
     */
    public static function icon(string $type): string
    {
        return static::TYPES[$type] ?? static::ENTITY_ICONS[$type] ?? 'bell';
    }

    /**
     * Whether email notifications can be delivered.
     */
    public static function mailEnabled(): bool
    {
        $setting = config('workspace.notifications.email');

        return $setting === null ? (bool) config('workspace.resend.key') : (bool) $setting;
    }

    /**
     * Notify a user of an event. The actor (by default the signed-in user) is never
     * notified of their own action.
     */
    public function send(mixed $user, string $type, array $replace = [], ?string $url = null, ?int $actorId = -1): void
    {
        if (static::isMuted()) {
            return;
        }

        $user = is_object($user) ? $user : UserProxy::modelClass()::query()->find($user);

        if (! $user || ! $user->status) {
            return;
        }

        if ($actorId === -1) {
            $actorId = auth()->guard('user')->id();
        }

        if ($actorId && (int) $actorId === (int) $user->id && ! in_array($type, ['sync_completed', 'sync_failed', 'task_due', 'task_flagged'])) {
            return;
        }

        $settings = NotificationSettingProxy::modelClass()::query()->find($user->id);

        if (in_array($type, $settings?->muted_types ?? [])) {
            return;
        }

        $title = trans("workspace::app.notifications.types.{$type}.title", $replace);

        $body = trans()->has("workspace::app.notifications.types.{$type}.body")
            ? trans("workspace::app.notifications.types.{$type}.body", $replace)
            : null;

        try {
            $notification = app(NotificationRepository::class)->create([
                'entity_type' => 'workspace',
                'action' => $type,
                'entity_id' => null,
                'user_id' => $user->id,
                'causer_id' => $actorId ?: null,
                'title' => mb_substr($title, 0, 255),
                'description' => $body,
                'route' => $url ? mb_substr($url, 0, 255) : null,
                'is_read' => false,
            ]);

            if (NotificationDriver::resolve() !== NotificationDriver::POLLING) {
                NotificationCreated::dispatch($notification);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        if (in_array($type, static::EMAIL_TYPES, true) && ($settings?->email_enabled ?? true) && static::mailEnabled()) {
            try {
                $user->notify(new WorkspaceNotification($type, $title, $body, $url, $actorId ?: null));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
