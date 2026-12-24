<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Repositories\TaskPipelineRepository;

class ActivityController extends Controller
{
    /**
     * Activity types the workspace can create.
     */
    public const TYPES = ['note', 'call', 'meeting', 'lunch'];

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected ActivityRepository $activityRepository,
        protected PersonRepository $personRepository,
        protected LeadRepository $leadRepository,
        protected UserRepository $userRepository
    ) {}

    /**
     * The activity feed for the team.
     */
    public function index(): View
    {
        $query = $this->activityRepository->getModel()->newQuery()
            ->with(['user']);

        $this->applyOwnerFilter($query, request('owner'));

        if (in_array(request('type'), ['note', 'call', 'meeting', 'lunch', 'email', 'file', 'system'])) {
            $query->where('type', request('type'));
        }

        $days = (int) request('days', 0);

        if ($days > 0) {
            $query->where('created_at', '>=', now()->subDays($days));
        }

        $usersQuery = $this->userRepository->getModel()->newQuery()->orderBy('name');

        if (($userIds = $this->authorizedUserIds()) !== null) {
            $usersQuery->whereIn('id', $userIds);
        }

        $activities = $query->latest()->paginate(50)->withQueryString();

        $this->loadActivityLinks($activities->items());

        return view('workspace::activities.index', [
            'activities' => $activities,
            'users' => $usersQuery->get(),
            'filters' => request()->only(['type', 'owner', 'days']),
        ]);
    }

    /**
     * Log a note or call, or schedule a task or meeting, against a contact and/or opportunity.
     */
    public function store(): JsonResponse|RedirectResponse
    {
        $data = $this->validate(request(), [
            'type' => 'required|in:'.implode(',', self::TYPES),
            'title' => 'nullable|string|max:255',
            'comment' => 'required_if:type,note|nullable|string|max:65000',
            'schedule_from' => 'nullable|date',
            'schedule_to' => 'nullable|date|after_or_equal:schedule_from',
            'is_done' => 'nullable|boolean',
            'organization_id' => 'nullable|integer',
            'person_id' => 'nullable|integer',
            'lead_id' => 'nullable|integer',
            'pipeline_id' => 'nullable|integer|exists:workspace_task_pipelines,id',
        ]);

        $organization = ! empty($data['organization_id']) ? app(OrganizationRepository::class)->findOrFail($data['organization_id']) : null;
        if ($organization) {
            $this->ensureOwnerVisible($organization->user_id);
        }

        $person = ! empty($data['person_id']) ? $this->personRepository->findOrFail($data['person_id']) : null;

        $lead = ! empty($data['lead_id']) ? $this->leadRepository->findOrFail($data['lead_id']) : null;

        if ($person) {
            $this->ensureOwnerVisible($person->user_id);
        }

        if ($lead) {
            $this->ensureOwnerVisible($lead->user_id);
        }

        if ($organization && $person) {
            abort_unless((int) $person->organization_id === (int) $organization->id, 422, 'Choose a contact from this company.');
        }

        $from = ! empty($data['schedule_from']) ? Carbon::parse($data['schedule_from']) : now();

        $to = ! empty($data['schedule_to']) ? Carbon::parse($data['schedule_to']) : $from->copy()->addMinutes(30);

        $isDone = $data['type'] === 'note' ? 1 : (int) ($data['is_done'] ?? 0);

        Event::dispatch('activity.create.before');

        $activity = $this->activityRepository->create([
            'type' => $data['type'],
            'title' => ($data['title'] ?? null) ?: trans('workspace::app.activities.default-titles.'.$data['type']),
            'comment' => $data['comment'] ?? null,
            'schedule_from' => $data['type'] === 'note' ? null : $from,
            'schedule_to' => $data['type'] === 'note' ? null : $to,
            'is_done' => $isDone,
            'user_id' => $this->currentUser()->id,
        ]);

        if ($person) {
            $activity->persons()->attach($person->id);
        }

        if ($lead) {
            $activity->leads()->attach($lead->id);
        }

        if ($organization) {
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $activity->id]);
        }

        Event::dispatch('activity.create.after', $activity);

        $board = null;
        if ($data['type'] === 'lunch' && ! empty($data['pipeline_id'])) {
            $pipelines = app(TaskPipelineRepository::class);
            $pipelines->place($activity, (int) $data['pipeline_id']);
            $board = $pipelines->find($data['pipeline_id'])?->name;
        }

        if (request()->wantsJson()) {
            $due = $activity->schedule_from?->format('D, M j \a\t g:i A');
            $message = match ($data['type']) {
                'lunch' => 'Task added: "'.$activity->title.'"'.($due ? ', due '.$due : '').($board ? ', on the '.$board.' board' : '').'. It\'s at the top of Tasks on this lead and on your Tasks page.',
                'meeting' => 'Meeting added'.($due ? ' for '.$due : '').'.',
                'call' => 'Call logged.',
                'note' => 'Note saved.',
                default => trans('workspace::app.activities.created'),
            };

            return response()->json([
                'message' => $message,
                'id' => $activity->id,
            ]);
        }

        session()->flash('success', trans('workspace::app.activities.created'));

        return redirect()->back();
    }

    /**
     * Mark a follow-up done, or open again.
     */
    public function complete(int $id): JsonResponse|RedirectResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        $this->ensureOwnerVisible($activity->user_id);

        $isDone = request()->has('is_done') ? (int) request()->boolean('is_done') : 1;

        Event::dispatch('activity.update.before', $id);

        $activity = $this->activityRepository->update(['is_done' => $isDone], $id);

        Event::dispatch('activity.update.after', $activity);

        $message = trans($isDone ? 'workspace::app.inbox.marked-done' : 'workspace::app.inbox.reopened');

        if (request()->wantsJson()) {
            return response()->json(['message' => $message]);
        }

        session()->flash('success', $message);

        return redirect()->back();
    }

    /**
     * Push a follow-up to later, keeping its duration.
     */
    public function snooze(int $id): JsonResponse|RedirectResponse
    {
        $this->validate(request(), [
            'until' => 'required|string',
        ]);

        $activity = $this->activityRepository->findOrFail($id);

        $this->ensureOwnerVisible($activity->user_id);

        $until = match (request('until')) {
            '1h' => now()->addHour(),
            '3h' => now()->addHours(3),
            'tomorrow' => now()->addDay()->setTime(9, 0),
            'next_week' => now()->next(Carbon::MONDAY)->setTime(9, 0),
            default => Carbon::parse(request('until')),
        };

        $duration = $activity->schedule_from && $activity->schedule_to
            ? $activity->schedule_from->diffInMinutes($activity->schedule_to)
            : 30;

        Event::dispatch('activity.update.before', $id);

        $activity = $this->activityRepository->update([
            'schedule_from' => $until,
            'schedule_to' => $until->copy()->addMinutes($duration),
        ], $id);

        Event::dispatch('activity.update.after', $activity);

        $message = trans('workspace::app.inbox.snoozed', ['date' => $until->format('M j, g:ia')]);

        if (request()->wantsJson()) {
            return response()->json(['message' => $message]);
        }

        session()->flash('success', $message);

        return redirect()->back();
    }
}
