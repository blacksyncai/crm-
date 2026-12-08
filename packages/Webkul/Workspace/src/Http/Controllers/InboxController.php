<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;

class InboxController extends Controller
{
    /**
     * Activity types each inbox tab shows.
     */
    public const TABS = [
        'primary' => ['call', 'meeting', 'lunch'],
        'calls' => ['call'],
        'meetings' => ['meeting'],
        'tasks' => ['lunch'],
    ];

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected ActivityRepository $activityRepository,
        protected EmailRepository $emailRepository,
        protected LeadStatusRepository $leadStatusRepository
    ) {}

    /**
     * The inbox: open follow-ups that need the user's attention, grouped by tab.
     */
    public function index(): View
    {
        $bucket = in_array(request('bucket'), ['current', 'done', 'future']) ? request('bucket') : 'current';

        $tab = request('tab') === 'emails' || array_key_exists((string) request('tab'), self::TABS)
            ? request('tab')
            : 'primary';

        $owner = request('owner', 'me');
        $due = in_array(request('due'), ['overdue', 'today', 'unscheduled']) ? request('due') : null;

        $open = $this->activityQuery(self::TABS['primary'], 'current', $owner);
        $summary = [
            'overdue' => (clone $open)->where('schedule_from', '<', now()->startOfDay())->count(),
            'today' => (clone $open)->whereBetween('schedule_from', [now()->startOfDay(), now()->endOfDay()])->count(),
            'future' => $this->activityQuery(self::TABS['primary'], 'future', $owner)->count(),
            'unscheduled' => (clone $open)->whereNull('schedule_from')->count(),
        ];

        $counts = [];

        foreach (self::TABS as $key => $types) {
            $counts[$key] = $this->activityQuery($types, $bucket, $owner, $due)->count();
        }

        $counts['emails'] = $this->emailQuery()->count();

        $items = $tab === 'emails'
            ? collect()
            : $this->activityQuery(self::TABS[$tab], $bucket, $owner, $due)
                ->orderBy('schedule_from', $bucket === 'done' ? 'desc' : 'asc')
                ->paginate(50)
                ->withQueryString();

        $emails = $tab === 'emails'
            ? $this->emailQuery()
                ->with(['lead', 'person.organization'])
                ->orderByDesc('created_at')
                ->paginate(50)
                ->withQueryString()
            : collect();

        if ($tab !== 'emails') {
            $this->loadActivityLinks($items->items());
        }

        $organizationIds = collect($tab === 'emails' ? $emails->items() : $items->items())
            ->map(fn ($record) => $this->organizationOf($record)?->id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('workspace::inbox.index', [
            'summary' => $summary,
            'due' => $due,
            'bucket' => $bucket,
            'tab' => $tab,
            'owner' => $owner,
            'counts' => $counts,
            'items' => $items,
            'emails' => $emails,
            'statuses' => $this->leadStatusRepository->ordered()->keyBy('id'),
            'statusMap' => $this->leadStatusRepository->statusMap($organizationIds),
        ]);
    }

    /**
     * Open follow-ups of the given types in a time bucket.
     */
    protected function activityQuery(array $types, string $bucket, ?string $owner, ?string $due = null): Builder
    {
        $query = $this->activityRepository->getModel()->newQuery()->whereIn('type', $types);

        $this->applyOwnerFilter($query, $owner);

        if ($bucket === 'current') {
            match ($due) {
                'overdue' => $query->where('schedule_from', '<', now()->startOfDay()),
                'today' => $query->whereBetween('schedule_from', [now()->startOfDay(), now()->endOfDay()]),
                'unscheduled' => $query->whereNull('schedule_from'),
                default => null,
            };
        }

        $endOfToday = now()->endOfDay();

        return match ($bucket) {
            'done' => $query->where('is_done', 1),
            'future' => $query->where('is_done', 0)->where('schedule_from', '>', $endOfToday),
            default => $query->where('is_done', 0)->where(function ($query) use ($endOfToday) {
                $query->whereNull('schedule_from')->orWhere('schedule_from', '<=', $endOfToday);
            }),
        };
    }

    /**
     * Unread top-level mail in the inbox folder that the user may read.
     */
    protected function emailQuery(): Builder
    {
        $query = $this->emailRepository->getModel()->newQuery()
            ->whereNull('parent_id')
            ->where('is_read', 0)
            ->where('folders', 'like', '%"inbox"%');

        if (($userIds = $this->authorizedUserIds()) !== null) {
            $query
                ->where(fn ($query) => $query->whereNull('lead_id')->orWhereHas('lead', fn ($query) => $query->whereIn('user_id', $userIds)))
                ->where(fn ($query) => $query->whereNull('person_id')->orWhereHas('person', fn ($query) => $query->whereIn('user_id', $userIds)));
        }

        return $query;
    }

    /**
     * The organization (workspace lead) behind an activity or email, if any.
     */
    public static function organizationOf($record)
    {
        if (isset($record->persons)) {
            foreach ($record->persons as $person) {
                if ($person->organization) {
                    return $person->organization;
                }
            }
        }

        if (isset($record->leads)) {
            foreach ($record->leads as $lead) {
                if ($lead->person?->organization) {
                    return $lead->person->organization;
                }
            }
        }

        return $record->person?->organization ?? $record->lead?->person?->organization ?? null;
    }
}
