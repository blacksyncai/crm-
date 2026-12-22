<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\Admin\Traits\ScopesMailAccess;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Models\Communication;

class ConversationController extends Controller
{
    use ScopesMailAccess;

    /**
     * Create a new controller instance.
     */
    public function __construct(protected EmailRepository $emailRepository) {}

    public const CHANNELS = ['all' => 'Everything', 'calls' => 'Calls', 'missed' => 'Missed', 'voicemail' => 'Voicemail', 'texts' => 'Texts', 'email' => 'Email'];

    /**
     * Every conversation in one feed: calls, voicemails and texts (with recordings, AI summaries and
     * outcomes), plus email threads. The Email channel keeps its folder view.
     */
    public function index(): View
    {
        $channel = array_key_exists((string) request('channel'), self::CHANNELS) ? request('channel') : (request()->has('folder') ? 'email' : 'all');

        if ($channel === 'email') {
            return $this->emails();
        }

        $ids = $this->authorizedUserIds();
        $before = rescue(fn () => request('before') ? Carbon::parse((string) request('before')) : null, null, false);
        $search = trim((string) request('q'));
        $direction = in_array(request('direction'), ['in', 'out'], true) ? request('direction') : null;
        $per = 40;

        $calls = $this->communications($ids)
            ->when($channel === 'calls', fn ($q) => $q->where('kind', 'call'))
            ->when($channel === 'texts', fn ($q) => $q->where('kind', 'sms'))
            ->when($channel === 'missed', fn ($q) => $q->where('kind', 'call')->whereIn('direction', ['incoming', 'inbound'])->whereIn('status', ['missed', 'no-answer', 'busy', 'canceled', 'cancel']))
            ->when($channel === 'voicemail', fn ($q) => $q->where('kind', 'call')->whereIn('direction', ['incoming', 'inbound'])->where('status', '!=', 'completed')->whereRaw("JSON_EXTRACT(data, '$.recording_url') IS NOT NULL"))
            ->when($direction, fn ($q) => $q->whereIn('direction', $direction === 'in' ? ['incoming', 'inbound'] : ['outgoing', 'outbound']))
            ->when($before, fn ($q) => $q->where('created_at', '<', $before))
            ->when($search !== '', function ($q) use ($search) {
                $digits = preg_replace('/\D/', '', $search);
                $orgs = DB::table('organizations')->where('name', 'like', "%{$search}%")->limit(200)->pluck('id');
                $q->where(fn ($q) => $q->where('body', 'like', "%{$search}%")->orWhereIn('organization_id', $orgs)
                    ->when(strlen($digits) >= 3, fn ($q) => $q->orWhere('from_number', 'like', "%{$digits}%")->orWhere('to_number', 'like', "%{$digits}%")));
            })
            ->with('user')->orderByDesc('created_at')->orderByDesc('id')->limit($per)->get();

        $items = $calls->map(fn ($c) => ['type' => $c->kind === 'sms' ? 'text' : 'call', 'at' => $c->created_at, 'record' => $c]);

        if ($channel === 'all' && ! $direction) {
            $emails = $this->emailQuery(['inbox', 'sent'])
                ->when($before, fn ($q) => $q->where('updated_at', '<', $before))
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('subject', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
                ->orderByDesc('updated_at')->limit($per)->get();
            $items = $items->concat($emails->map(fn ($e) => ['type' => 'email', 'at' => $e->updated_at, 'record' => $e]));
        }

        $items = $items->sortByDesc('at')->take($per)->values();
        $orgIds = $items->where('type', '!=', 'email')->pluck('record.organization_id')->filter()->unique();
        $organizations = DB::table('organizations')->whereIn('id', $orgIds)->get(['id', 'name'])->keyBy('id');
        $people = DB::table('persons')->whereIn('organization_id', $orgIds)->orderBy('id')->get(['organization_id', 'name'])->groupBy('organization_id')->map(fn ($p) => $p->first()->name);
        $since = now()->subDays(7);

        return view('workspace::conversations.feed', [
            'items' => $items, 'channel' => $channel, 'organizations' => $organizations, 'people' => $people,
            'filters' => request()->only(['q', 'direction']),
            'next' => $items->count() === $per ? $items->last()['at']?->toIso8601String() : null,
            'counts' => [
                'missed' => $this->communications($ids)->where('kind', 'call')->whereIn('direction', ['incoming', 'inbound'])->whereIn('status', ['missed', 'no-answer', 'busy'])->where('created_at', '>=', $since)->count(),
                'voicemail' => $this->communications($ids)->where('kind', 'call')->whereIn('direction', ['incoming', 'inbound'])->where('status', '!=', 'completed')->whereRaw("JSON_EXTRACT(data, '$.recording_url') IS NOT NULL")->where('created_at', '>=', $since)->count(),
            ],
            'canEdit' => bouncer()->hasPermission('workspace.edit'),
        ]);
    }

    /**
     * Calls and texts the viewer may see: their team's, or any linked to a company they may see.
     */
    protected function communications(?array $ids)
    {
        return Communication::query()->whereIn('kind', ['call', 'sms'])
            ->when($ids !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('user_id', $ids)
                ->orWhereIn('organization_id', DB::table('organizations')->whereIn('user_id', $ids)->select('id'))));
    }

    protected function emailQuery(array $folders)
    {
        $query = $this->emailRepository->getModel()->newQuery()
            ->whereNull('parent_id')
            ->where(fn ($q) => collect($folders)->each(fn ($folder) => $q->orWhere('folders', 'like', '%"'.$folder.'"%')))
            ->with(['lead', 'person.organization'])
            ->withCount('emails');

        if (($userIds = $this->authorizedUserIds()) !== null) {
            $query
                ->where(fn ($query) => $query->whereNull('lead_id')->orWhereHas('lead', fn ($query) => $query->whereIn('user_id', $userIds)))
                ->where(fn ($query) => $query->whereNull('person_id')->orWhereHas('person', fn ($query) => $query->whereIn('user_id', $userIds)));
        }

        return $query;
    }

    /**
     * Email threads, newest first, with the record each one is linked to.
     */
    protected function emails(): View
    {
        $folder = in_array(request('folder'), ['inbox', 'sent', 'draft', 'outbox']) ? request('folder') : 'inbox';

        $query = $this->emailRepository->getModel()->newQuery()
            ->whereNull('parent_id')
            ->where('folders', 'like', '%"'.$folder.'"%')
            ->with(['lead', 'person.organization'])
            ->withCount('emails');

        if (($userIds = $this->authorizedUserIds()) !== null) {
            $query
                ->where(fn ($query) => $query->whereNull('lead_id')->orWhereHas('lead', fn ($query) => $query->whereIn('user_id', $userIds)))
                ->where(fn ($query) => $query->whereNull('person_id')->orWhereHas('person', fn ($query) => $query->whereIn('user_id', $userIds)));
        }

        if (request('unread')) {
            $query->where('is_read', 0);
        }

        if ($search = trim((string) request('q'))) {
            $query->where(fn ($query) => $query->where('subject', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
        }

        return view('workspace::conversations.index', [
            'threads' => $query->orderByDesc('updated_at')->paginate(50)->withQueryString(),
            'folder' => $folder,
            'filters' => request()->only(['q', 'unread', 'folder']),
        ]);
    }

    /**
     * Mark a thread read (done in the inbox).
     */
    public function markRead(int $id): JsonResponse
    {
        $email = $this->emailRepository->findOrFail($id);

        if (! $this->isMailInScope($email, $this->authorizedUserIds())) {
            abort(401, trans('admin::app.errors.unauthorized'));
        }

        $email->update(['is_read' => request()->has('is_read') ? (int) request()->boolean('is_read') : 1]);

        return response()->json(['message' => trans('workspace::app.conversations.marked-read')]);
    }
}
