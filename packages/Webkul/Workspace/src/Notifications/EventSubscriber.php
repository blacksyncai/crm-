<?php

namespace Webkul\Workspace\Notifications;

use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Contact\Models\OrganizationProxy;
use Webkul\Email\Models\EmailProxy;
use Webkul\Lead\Models\LeadProxy;
use Webkul\Workspace\Services\TaskBoard;

/**
 * Turns CRM record changes into notifications, whichever screen or import made them.
 */
class EventSubscriber
{
    public function __construct(protected Notifier $notifier) {}

    /**
     * Listen to the models that notifications are about.
     */
    public function register(): void
    {
        $organization = OrganizationProxy::modelClass();

        $organization::created(fn ($record) => $this->safely(fn () => $this->organizationAssigned($record, true)));
        $organization::updated(fn ($record) => $this->safely(fn () => $this->organizationAssigned($record, false)));

        $lead = LeadProxy::modelClass();

        $lead::created(fn ($record) => $this->safely(fn () => $this->leadChanged($record, true)));
        $lead::updated(fn ($record) => $this->safely(fn () => $this->leadChanged($record, false)));

        $activity = ActivityProxy::modelClass();

        $activity::created(fn ($record) => $this->safely(fn () => $this->activityAssigned($record, true)));
        $activity::updated(fn ($record) => $this->safely(fn () => $this->activityAssigned($record, false)));
        // Finishing or reopening a task anywhere keeps the task board and points in step.
        $activity::updated(fn ($record) => $this->safely(fn () => $this->taskDoneChanged($record)));

        EmailProxy::modelClass()::created(fn ($record) => $this->safely(fn () => $this->emailReceived($record)));
    }

    /**
     * A company was created for, or reassigned to, someone.
     */
    protected function organizationAssigned($organization, bool $created): void
    {
        if (! $organization->user_id || (! $created && ! $organization->wasChanged('user_id'))) {
            return;
        }

        $this->notifier->send($organization->user_id, $created ? 'lead_created' : 'lead_assigned', [
            'name' => $organization->name,
        ], route('admin.workspace.leads.view', $organization->id));
    }

    /**
     * An opportunity was assigned, or won.
     */
    protected function leadChanged($lead, bool $created): void
    {
        $url = $this->leadUrl($lead);

        if ($lead->user_id && ($created || $lead->wasChanged('user_id'))) {
            $this->notifier->send($lead->user_id, 'opportunity_assigned', [
                'name' => $lead->title,
            ], $url);
        }

        if (! $created && $lead->user_id && $lead->wasChanged('lead_pipeline_stage_id') && $lead->stage?->code === 'won') {
            $this->notifier->send($lead->user_id, 'deal_won', [
                'name' => $lead->title,
                'value' => core()->formatBasePrice((float) $lead->lead_value),
            ], $url);
        }
    }

    /**
     * A task, call or meeting was assigned to someone else.
     */
    protected function activityAssigned($activity, bool $created): void
    {
        if (! in_array($activity->type, ['call', 'meeting', 'lunch']) || $activity->is_done || ! $activity->user_id) {
            return;
        }

        if (! $created && ! $activity->wasChanged('user_id')) {
            return;
        }

        $this->notifier->send($activity->user_id, 'task_assigned', [
            'name' => $activity->title ?: trans('workspace::app.types.'.$activity->type),
            'due' => $activity->schedule_from ? $activity->schedule_from->format('M j, g:ia') : trans('workspace::app.inbox.no-date'),
        ], $activity->type === 'lunch' ? route('admin.workspace.tasks.index', ['task' => $activity->id]) : route('admin.workspace.inbox.index'));
    }

    protected function taskDoneChanged($activity): void
    {
        if ($activity->type !== TaskBoard::TYPE || ! $activity->wasChanged('is_done')) {
            return;
        }

        $board = app(TaskBoard::class);
        $activity->is_done ? $board->complete($activity, auth()->guard('user')->id()) : $board->reopen($activity);
    }

    /**
     * Mail arrived from a contact: tell whoever owns the conversation.
     */
    protected function emailReceived($email): void
    {
        if (! in_array('inbox', (array) $email->folders) || $email->user_type !== 'person') {
            return;
        }

        $ownerId = null;

        $url = route('admin.workspace.conversations.index');

        if ($email->lead_id && ($lead = LeadProxy::modelClass()::query()->find($email->lead_id))) {
            $ownerId = $lead->user_id;
        }

        if (! $ownerId && $email->person_id && ($person = DB::table('persons')->find($email->person_id))) {
            $ownerId = $person->user_id;

            if (! $ownerId && $person->organization_id) {
                $ownerId = DB::table('organizations')->where('id', $person->organization_id)->value('user_id');
            }

            if ($person->organization_id) {
                $url = route('admin.workspace.leads.view', $person->organization_id);
            }
        }

        if (! $ownerId) {
            return;
        }

        $this->notifier->send($ownerId, 'email_received', [
            'name' => $email->name ?: (is_array($email->from) ? implode(', ', $email->from) : (string) $email->from),
            'subject' => $email->subject ?: trans('workspace::app.conversations.no-subject'),
        ], $url, null);
    }

    /**
     * Where an opportunity lives in the workspace.
     */
    protected function leadUrl($lead): string
    {
        $organizationId = $lead->person_id
            ? DB::table('persons')->where('id', $lead->person_id)->value('organization_id')
            : null;

        return $organizationId
            ? route('admin.workspace.leads.view', $organizationId)
            : route('admin.workspace.opportunities.index');
    }

    /**
     * Notifications must never break the save that triggered them.
     */
    protected function safely(callable $callback): void
    {
        if (Notifier::isMuted()) {
            return;
        }

        try {
            $callback();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
