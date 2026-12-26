<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Webkul\Activity\Models\Activity;
use Webkul\Admin\Traits\ScopesMailAccess;
use Webkul\Contact\Models\PersonProxy;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallScore;
use Webkul\Workspace\Platform\SalesCalls;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\CallRecords;

class ConversationController extends Controller
{
    use ScopesMailAccess;

    /**
     * Create a new controller instance.
     */
    public function __construct(protected EmailRepository $emailRepository) {}

    public const CHANNELS = ['all' => 'Everything', 'sales' => 'Sales calls', 'calls' => 'Calls', 'missed' => 'Missed', 'voicemail' => 'Voicemail', 'texts' => 'Texts', 'email' => 'Email'];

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
        if ($channel === 'sales') {
            return $this->salesCalls();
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

        // Calls BlackSync's AI agents made or took (synced in as call activities), with recording, summary and transcript.
        if (in_array($channel, ['all', 'calls'], true)) {
            $aiCalls = $this->aiCalls($ids)
                ->when($direction, fn ($q) => $direction === 'in'
                    ? $q->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(activities.additional, '$.direction')) = 'inbound'")
                    : $q->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(activities.additional, '$.direction')), 'outbound') <> 'inbound'"))
                ->when($before, fn ($q) => $q->where('activities.schedule_from', '<', $before))
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('activities.comment', 'like', "%{$search}%")
                    ->orWhereHas('persons', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhereHas('organization', fn ($o) => $o->where('name', 'like', "%{$search}%")))))
                ->with('user')->orderByDesc('activities.schedule_from')->limit($per)->get();
            // Each call's contacts (with their company), attached by hand: one query, no pivot surprises.
            $links = DB::table('person_activities')->whereIn('activity_id', $aiCalls->pluck('id'))->get(['activity_id', 'person_id']);
            $persons = PersonProxy::modelClass()::query()->with('organization')->whereIn('id', $links->pluck('person_id')->unique())->get()->keyBy('id');
            $aiCalls->each(fn ($a) => $a->setRelation('persons', $links->where('activity_id', $a->id)->map(fn ($l) => $persons->get($l->person_id))->filter()->values()));
            $items = $items->concat($aiCalls->map(fn ($a) => ['type' => 'aicall', 'at' => $a->schedule_from ?? $a->created_at, 'record' => $a, 'call' => CallRecords::fromActivity($a)]));
        }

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

    /** Sales and discovery calls the person had themselves, with a result, notes and a drafted follow-up. */
    protected function salesCalls(): View
    {
        $sales = app(SalesCalls::class);
        $result = array_key_exists((string) request('result'), SalesCalls::RESULTS) ? request('result') : '';
        $calls = $sales->list($this->authorizedUserIds(), $result, trim((string) request('q')));
        $all = $sales->list($this->authorizedUserIds());
        $sort = request('sort') === 'score' ? 'score' : 'recent';
        if ($sort === 'score') {
            $calls = $calls->sortByDesc(fn ($c) => $c->score['value'])->values();
        }
        // Calls that only have the quick keyword read get the AI score after this page is sent.
        $unscored = $all->filter(fn ($c) => ($c->score['by'] ?? '') !== 'ai' && trim($c->notes.$c->transcript) !== '')->take(4)->pluck('id');
        if ($unscored->isNotEmpty() && app(Mistral::class)->configured()) {
            dispatch(fn () => $unscored->each(fn ($id) => rescue(fn () => app(CallScore::class)->score($id), null, false)))->afterResponse();
        }

        return view('workspace::conversations.sales', [
            'calls' => $calls, 'result' => $result, 'sort' => $sort,
            'stats' => ['count' => $all->count(), 'avg' => $all->isEmpty() ? 0 : (int) round($all->avg(fn ($c) => $c->score['value'])),
                'hot' => $all->filter(fn ($c) => $c->score['value'] >= 70 && $c->result !== 'closed')->count(), 'closed' => $all->where('result', 'closed')->count(),
                'follow' => $all->where('result', 'follow_up')->count()], 'filters' => request()->only(['q']), 'channel' => 'sales',
            'counts' => ['sales' => $all->whereNull('result')->count()],
            'resultCounts' => $all->countBy('result'),
            'suggestions' => bouncer()->hasPermission('workspace.edit') ? rescue(fn () => $sales->suggestions($this->emailQuery(['inbox'])), collect(), false) : collect(),
            'open' => (int) request('call'),
            'canEdit' => bouncer()->hasPermission('workspace.edit'),
        ]);
    }

    public function storeSalesCall(): RedirectResponse
    {
        $data = $this->salesCallData() + request()->validate(['organization_id' => 'nullable|integer|exists:organizations,id', 'person_id' => 'nullable|integer|exists:persons,id',
            'occurred_at' => 'nullable|date', 'duration_minutes' => 'nullable|integer|min:1|max:600', 'source_email_id' => 'nullable|integer']);
        abort_if(empty($data['organization_id']) && empty($data['person_id']), 422, 'Choose the lead or contact this call was with.');
        $this->assertCanSeeLead($data['organization_id'] ?? DB::table('persons')->where('id', $data['person_id'])->value('organization_id'));
        $id = app(SalesCalls::class)->create($data, auth()->guard('user')->id());
        rescue(fn () => app(CallScore::class)->score($id), null, false);

        return redirect()->route('admin.workspace.conversations.index', ['channel' => 'sales', 'call' => $id])->with('success', 'Sales call logged. It shows on the lead too.');
    }

    public function updateSalesCall(int $id): RedirectResponse|JsonResponse
    {
        $this->salesCall($id);
        app(SalesCalls::class)->update($id, $this->salesCallData());
        rescue(fn () => app(CallScore::class)->score($id), null, false);

        return request()->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Sales call saved.');
    }

    /** Score the call again from its notes and transcript. */
    public function rescoreSalesCall(int $id): RedirectResponse|JsonResponse
    {
        $this->salesCall($id);
        $score = app(CallScore::class)->score($id);

        return request()->expectsJson() ? response()->json(['score' => $score]) : back()->with('success', 'Call scored: '.$score['value'].' ('.$score['band'][0].').');
    }

    /** Draft (never send) a follow-up from the call notes. */
    public function draftSalesFollowUp(int $id): JsonResponse
    {
        $call = $this->salesCall($id);
        $text = app(SalesCalls::class)->draftFollowUp($call, auth()->guard('user')->user()->name);
        app(SalesCalls::class)->update($id, ['follow_up' => $text]);

        return response()->json(['follow_up' => $text]);
    }

    /** Put the follow-up in Inbox › Jarvis drafts to review and send from there. Nothing is sent here. */
    public function salesFollowUpToDrafts(int $id): RedirectResponse
    {
        $call = $this->salesCall($id);
        abort_if(trim($call->follow_up) === '', 422, 'Write or draft the follow-up first.');
        abort_unless($call->email, 422, ($call->person ?: 'This contact').' has no email address in the CRM.');
        $record = app(RecordRepository::class)->getModel()->newQuery()->create([
            'kind' => 'jarvis_draft', 'organization_id' => $call->organization_id, 'user_id' => auth()->guard('user')->id(), 'status' => 'pending',
            'title' => Str::limit('Following up on our call', 250, ''),
            'data' => ['to' => $call->email, 'to_name' => $call->person, 'lead' => $call->organization, 'lead_url' => $call->organization_id ? route('admin.workspace.leads.view', $call->organization_id) : null,
                'subject' => 'Following up on our call', 'body' => $call->follow_up, 'instruction' => 'Follow-up from the sales call on '.$call->at?->format('M j')],
        ]);
        $extra = json_decode((string) DB::table('activities')->where('id', $id)->value('additional'), true) ?: [];
        DB::table('activities')->where('id', $id)->update(['additional' => json_encode($extra + ['draft_record_id' => $record->id])]);

        return redirect()->route('admin.workspace.inbox.index', ['view' => 'jarvis', 'draft' => $record->id])->with('success', 'Follow-up is in your drafts. Review it and send it from here.');
    }

    protected function salesCallData(): array
    {
        return request()->validate([
            'title' => 'nullable|string|max:250', 'result' => 'nullable|in:'.implode(',', array_keys(SalesCalls::RESULTS)), 'call_kind' => 'nullable|in:discovery,demo,closing,follow_up,other',
            'notes' => 'nullable|string|max:40000', 'follow_up' => 'nullable|string|max:20000', 'recording_url' => 'nullable|url:https|max:1000',
        ]);
    }

    protected function salesCall(int $id): object
    {
        $row = SalesCalls::query()->with('user')->findOrFail($id);
        abort_unless(SalesCalls::isSalesCall($row), 404);
        $ids = $this->authorizedUserIds();
        abort_if($ids !== null && ! in_array($row->user_id, $ids), 404);

        return app(SalesCalls::class)->decorate(collect([$row]))->first();
    }

    protected function assertCanSeeLead($organizationId): void
    {
        $ids = $this->authorizedUserIds();
        abort_if($organizationId && $ids !== null && ! DB::table('organizations')->where('id', $organizationId)->whereIn('user_id', $ids)->exists(), 404);
    }

    /** BlackSync AI calls the viewer may see: their team's, or with a contact at a company they may see. */
    protected function aiCalls(?array $ids)
    {
        return Activity::query()->where('activities.type', 'call')->where('activities.is_done', 1)
            ->where(fn ($q) => $q->where('activities.additional', 'like', '%"external_id":"blacksync-call-%')->orWhere('activities.additional', 'like', '%"external_id": "blacksync-call-%')->orWhere('activities.additional', 'like', '%"outcome_label"%')->orWhere('activities.comment', 'like', 'BlackSync AI call:%'))
            ->when($ids !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('activities.user_id', $ids)
                ->orWhereHas('persons', fn ($p) => $p->whereIn('organization_id', DB::table('organizations')->whereIn('user_id', $ids)->select('id')))));
    }

    /**
     * Calls and texts the viewer may see: their team's, or any linked to a company they may see.
     */
    /** Counts for the Email · Calls · Texts · Missed bar: unread email, and calls, texts and missed calls in the last day. */
    public static function switchCounts(?array $ids, ?int $unreadEmail = null): array
    {
        $since = now()->subDay();
        $base = fn () => Communication::query()->where('created_at', '>=', $since)
            ->when($ids !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('user_id', $ids)
                ->orWhereIn('organization_id', DB::table('organizations')->whereIn('user_id', $ids)->select('id'))));

        return rescue(fn () => [
            'email' => $unreadEmail,
            'calls' => $base()->where('kind', 'call')->count(),
            'texts' => $base()->where('kind', 'sms')->whereIn('direction', ['incoming', 'inbound'])->count(),
            'missed' => $base()->where('kind', 'call')->whereIn('direction', ['incoming', 'inbound'])->whereIn('status', ['missed', 'no-answer', 'busy'])->count(),
        ], ['email' => $unreadEmail, 'calls' => 0, 'texts' => 0, 'missed' => 0], false);
    }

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
