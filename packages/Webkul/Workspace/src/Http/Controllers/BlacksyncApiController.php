<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Jobs\AutofillLead;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Tools\Contacts;
use Webkul\Workspace\Mcp\Tools\Deals;
use Webkul\Workspace\Platform\CallRecordings;
use Webkul\Workspace\Platform\ContactIdentity;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * The BlackSync AI calling app's native API (/api/blacksync/v1), as the app
 * specifies it: Krayin persons, leads, pipelines, stages, activities and tags,
 * wrapped as {"data": …} with cursor paging. A token sees its whole workspace.
 */
class BlacksyncApiController extends BaseController
{
    protected const CLOSED = ['won', 'lost'];

    public function me()
    {
        $tenant = app(Tenancy::class)->current();
        $user = $this->user();

        return $this->data([
            'workspace' => ['id' => $tenant ? (string) $tenant->slug : 'main', 'name' => $tenant->name ?? (core()->getConfigData('general.general.locale_settings.company_name') ?: 'BlackSync')],
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
        ]);
    }

    // ── Persons ───────────────────────────────────────────────────────────

    public function persons()
    {
        $filters = request()->validate([
            'phone' => 'nullable|string|max:40', 'email' => 'nullable|string|max:255', 'tag' => 'nullable|string|max:500',
            'pipeline_id' => 'nullable|integer', 'stage_id' => 'nullable|integer', 'created_since' => 'nullable|date',
            'order' => 'nullable|in:created_at_desc,created_at_asc,last_activity_desc', 'include' => 'nullable|string|max:50',
        ] + $this->pagingRules());
        $query = $this->personQuery();

        if (! empty($filters['email'])) {
            $query->whereRaw('LOWER(persons.emails) LIKE ?', ['%"'.addcslashes(mb_strtolower(trim($filters['email'])), '%_\\"').'"%']);
        }
        if (! empty($filters['tag'])) {
            $ids = array_filter(array_map('intval', explode(',', $filters['tag'])));
            $query->whereIn('persons.id', DB::table('person_tags')->select('person_id')->whereIn('tag_id', $ids ?: [0]));
        }
        if (! empty($filters['pipeline_id']) || ! empty($filters['stage_id'])) {
            $query->whereIn('persons.id', $this->openLeads()->select('person_id')
                ->when(! empty($filters['pipeline_id']), fn ($q) => $q->where('lead_pipeline_id', $filters['pipeline_id']))
                ->when(! empty($filters['stage_id']), fn ($q) => $q->where('lead_pipeline_stage_id', $filters['stage_id'])));
        }
        if (! empty($filters['created_since'])) {
            $query->where('persons.created_at', '>=', $this->time($filters['created_since']));
        }
        match ($filters['order'] ?? 'created_at_desc') {
            'created_at_asc' => $query->orderBy('persons.created_at')->orderBy('persons.id'),
            'last_activity_desc' => $query->orderByRaw('COALESCE(last_activity_at, persons.updated_at) DESC')->orderByDesc('persons.id'),
            default => $query->orderByDesc('persons.created_at')->orderByDesc('persons.id'),
        };

        $include = $this->includes();
        if (! empty($filters['phone'])) {
            // Compare normalised numbers: narrow by the last digits in SQL, then match exactly.
            $wanted = $this->phone($filters['phone']);
            abort_unless($wanted, 422, 'phone must be a phone number in E.164 form, like +15125550181.');
            $people = $query->whereRaw("REGEXP_REPLACE(persons.contact_numbers, '[^0-9]', '') LIKE ?", ['%'.substr($wanted, -7).'%'])->limit(200)->get()
                ->filter(fn ($p) => collect($p->contact_numbers ?? [])->contains(fn ($n) => $this->phone($n['value'] ?? '') === $wanted))
                ->take($this->limit())->values();

            return $this->data($people->map(fn ($p) => $this->presentPerson($p, $include))->all(), null);
        }

        return $this->paged($query, fn ($p) => $this->presentPerson($p, $include));
    }

    public function storePerson()
    {
        $input = request()->validate([
            'name' => 'required|string|max:255',
            'contact_numbers' => 'nullable|array|max:20', 'contact_numbers.*' => 'required',
            'emails' => 'nullable|array|max:20', 'emails.*' => 'required',
            'organization_name' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:100',
        ]);
        $phones = $this->values($input['contact_numbers'] ?? [])->map(fn ($v) => $this->phone($v) ?? $v)->all();
        $emails = $this->values($input['emails'] ?? [])->filter(fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL))->all();
        $company = trim((string) ($input['organization_name'] ?? '')) ?: trim($input['name']);

        $result = DB::transaction(fn () => app(Contacts::class)->create(array_filter([
            'name' => trim($input['name']), 'phones' => $phones ?: null, 'emails' => $emails ?: null, 'company_name' => $company,
        ]), $this->context(), false));
        abort_if(! empty($result['duplicate']) && $result['name'] === null, 403, 'This person already exists but is outside your access.');
        $person = $this->findPerson($result['id']);
        if (empty($result['duplicate']) && ! empty($input['source']) && $person->organization_id) {
            $this->setSource($person->organization_id, $input['source'], ! empty($result['company_created']));
        }

        return $this->data($this->presentPerson($this->findPerson($person->id), []), status: empty($result['duplicate']) ? 201 : 200);
    }

    public function updatePerson(int $id)
    {
        $person = $this->findPerson($id);
        $input = request()->validate(['name' => 'sometimes|string|max:255', 'do_not_call' => 'sometimes|boolean', 'tags' => 'sometimes|array|max:50', 'tags.*' => 'string|max:100']);

        DB::transaction(function () use ($person, $input) {
            if (isset($input['name']) && trim($input['name']) !== '' && $input['name'] !== $person->name) {
                Event::dispatch('contacts.person.update.before', $person->id);
                DB::table('persons')->where('id', $person->id)->update(['name' => trim($input['name']), 'updated_at' => now()]);
                Event::dispatch('contacts.person.update.after', $this->findPerson($person->id));
            }
            if (array_key_exists('tags', $input)) {
                $ids = collect($input['tags'])->map(fn ($name) => trim($name))->filter()->unique(fn ($n) => mb_strtolower($n))
                    ->map(fn ($name) => DB::table('tags')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id')
                        ?? DB::table('tags')->insertGetId(['name' => $name, 'color' => null, 'user_id' => $this->user()->id, 'created_at' => now(), 'updated_at' => now()]));
                DB::table('person_tags')->where('person_id', $person->id)->delete();
                DB::table('person_tags')->insert($ids->map(fn ($tag) => ['tag_id' => $tag, 'person_id' => $person->id])->all());
            }
            if (array_key_exists('do_not_call', $input)) {
                // The CRM's own dialer checks these suppressions before every call.
                foreach ($this->personPhones($person) as $phone) {
                    $input['do_not_call']
                        ? DB::table('workspace_suppressions')->updateOrInsert(['account_key' => 'crm', 'kind' => 'phone', 'value' => $phone], ['reason' => 'Do not call (BlackSync AI)', 'recorded_by' => $this->user()->id, 'created_at' => now()])
                        : DB::table('workspace_suppressions')->where('account_key', 'crm')->where('kind', 'phone')->where('value', $phone)->delete();
                }
            }
        });

        return $this->data($this->presentPerson($this->findPerson($person->id), $this->includes()));
    }

    public function tags()
    {
        return $this->data(DB::table('tags')->orderBy('name')->get(['id', 'name'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all());
    }

    // ── Pipelines ─────────────────────────────────────────────────────────

    public function pipelines()
    {
        return $this->data(DB::table('lead_pipelines')->orderByDesc('is_default')->orderBy('id')->get()->map(fn ($p) => $this->presentPipeline($p))->all());
    }

    public function pipelineByName()
    {
        $input = request()->validate([
            'name' => 'required|string|max:100',
            'stages' => 'present|array|max:50', 'stages.*.name' => 'required|string|max:100', 'stages.*.code' => 'nullable|string|max:100',
        ]);
        $name = trim($input['name']);

        $pipeline = Cache::lock('blacksync-pipeline:'.mb_strtolower($name), 15)->block(10, fn () => DB::transaction(function () use ($name, $input) {
            $pipeline = DB::table('lead_pipelines')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->first();
            $id = $pipeline->id ?? DB::table('lead_pipelines')->insertGetId(['name' => $name, 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
            $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $id)->orderBy('sort_order')->get();
            $wanted = collect($input['stages'])->map(fn ($s) => ['name' => trim($s['name']), 'code' => Str::slug($s['code'] ?? $s['name']) ?: 'stage']);
            foreach (self::CLOSED as $closed) {
                if (! $stages->contains('code', $closed) && ! $wanted->contains('code', $closed)) {
                    $wanted->push(['name' => ucfirst($closed), 'code' => $closed]);
                }
            }

            foreach ($wanted as $stage) {
                if ($stages->contains(fn ($s) => strcasecmp($s->name, $stage['name']) === 0)) {
                    continue;
                }
                $closed = in_array($stage['code'], self::CLOSED, true) && ! $stages->contains('code', $stage['code']);
                $code = $closed ? $stage['code'] : $this->uniqueCode($stages, in_array($stage['code'], self::CLOSED, true) ? $stage['code'].'-stage' : $stage['code']);
                $open = $stages->reject(fn ($s) => in_array($s->code, self::CLOSED, true));
                $order = $closed ? ($stages->max('sort_order') ?? 0) + 1 : ($open->max('sort_order') ?? 0) + 1;
                if (! $closed) {
                    // Keep won and lost last on the board.
                    DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $id)->whereIn('code', self::CLOSED)->increment('sort_order');
                }
                DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $stage['name'], 'code' => $code, 'sort_order' => $order, 'probability' => $code === 'won' ? 100 : 0]);
                $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $id)->orderBy('sort_order')->get();
            }

            return DB::table('lead_pipelines')->find($id);
        }));

        return $this->data($this->presentPipeline($pipeline));
    }

    // ── Leads ─────────────────────────────────────────────────────────────

    public function leads()
    {
        $filters = request()->validate([
            'person_id' => 'nullable|integer', 'pipeline_id' => 'nullable|integer', 'stage_id' => 'nullable|integer',
            'status' => 'nullable|in:open,won,lost,all', 'include' => 'nullable|string|max:50',
        ] + $this->pagingRules());
        $status = $filters['status'] ?? 'open';
        $query = app(LeadRepository::class)->getModel()->newQuery()->with(['stage', 'source'])
            ->when($status === 'open', fn ($q) => $q->whereNotIn('lead_pipeline_stage_id', $this->closedStages()))
            ->when(in_array($status, self::CLOSED, true), fn ($q) => $q->whereIn('lead_pipeline_stage_id', DB::table('lead_pipeline_stages')->select('id')->where('code', $status)))
            ->when(! empty($filters['person_id']), fn ($q) => $q->where('person_id', $filters['person_id']))
            ->when(! empty($filters['pipeline_id']), fn ($q) => $q->where('lead_pipeline_id', $filters['pipeline_id']))
            ->when(! empty($filters['stage_id']), fn ($q) => $q->where('lead_pipeline_stage_id', $filters['stage_id']))
            ->orderBy('created_at')->orderBy('id');
        $withPerson = in_array('person', $this->includes(), true);

        return $this->paged($query, fn ($lead) => $this->presentLead($lead, $withPerson));
    }

    public function lead(int $id)
    {
        return $this->data($this->presentLead($this->findLead($id), in_array('person', $this->includes(), true)));
    }

    public function storeLead()
    {
        $input = request()->validate([
            'title' => 'required|string|max:255', 'person_id' => 'required|integer', 'pipeline_id' => 'required|integer',
            'stage_id' => 'nullable|integer', 'source' => 'nullable|string|max:100',
        ]);
        $person = $this->findPerson($input['person_id']);
        abort_unless(DB::table('lead_pipelines')->where('id', $input['pipeline_id'])->exists(), 422, 'That pipeline does not exist.');
        if (! empty($input['stage_id'])) {
            abort_unless(DB::table('lead_pipeline_stages')->where('id', $input['stage_id'])->where('lead_pipeline_id', $input['pipeline_id'])->exists(), 422, 'That stage is not in this pipeline.');
        }
        $result = DB::transaction(fn () => app(Deals::class)->create(array_filter([
            'title' => $input['title'], 'contact_id' => $person->id, 'pipeline_id' => (int) $input['pipeline_id'],
            'stage_id' => $input['stage_id'] ?? null, 'source' => $input['source'] ?? null,
        ], fn ($v) => $v !== null), $this->context(), false));

        return $this->data($this->presentLead($this->findLead($result['id']), false), status: empty($result['duplicate']) ? 201 : 200);
    }

    public function updateLead(int $id)
    {
        $lead = $this->findLead($id);
        $input = request()->validate(['stage_id' => 'required|integer']);
        $stage = DB::table('lead_pipeline_stages')->find($input['stage_id']);
        abort_unless($stage, 422, 'That stage does not exist.');
        if ($stage->id !== $lead->lead_pipeline_stage_id) {
            DB::transaction(fn () => app(Deals::class)->update(['opportunity_id' => $lead->id, 'pipeline_id' => $stage->lead_pipeline_id, 'stage_id' => $stage->id, 'reason' => 'Moved by BlackSync AI'], $this->context()));
        }

        return $this->data($this->presentLead($this->findLead($id), in_array('person', $this->includes(), true)));
    }

    // ── Activities ────────────────────────────────────────────────────────

    public function activities()
    {
        $filters = request()->validate(['person_id' => 'nullable|integer', 'lead_id' => 'nullable|integer', 'type' => 'nullable|string|max:50', 'since' => 'nullable|date'] + $this->pagingRules());
        $query = app(ActivityRepository::class)->getModel()->newQuery()->where('type', '!=', 'system')
            ->when(! empty($filters['person_id']), fn ($q) => $q->whereIn('id', DB::table('person_activities')->select('activity_id')->where('person_id', $filters['person_id'])))
            ->when(! empty($filters['lead_id']), fn ($q) => $q->whereIn('id', DB::table('lead_activities')->select('activity_id')->where('lead_id', $filters['lead_id'])))
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(! empty($filters['since']), fn ($q) => $q->where('created_at', '>=', $this->time($filters['since'])))
            ->orderByDesc('created_at')->orderByDesc('id');

        return $this->paged($query, fn ($a) => $this->presentActivity($a));
    }

    public function storeActivity()
    {
        $input = request()->validate([
            'type' => 'required|in:call,note,meeting,lunch,task',
            'external_id' => 'nullable|string|max:191',
            'is_done' => 'nullable|boolean',
            'title' => 'nullable|string|max:255',
            'comment' => 'nullable|string|max:200000',
            'person_id' => 'required_without:lead_id|nullable|integer',
            'lead_id' => 'nullable|integer',
            'schedule_from' => 'nullable|date', 'schedule_to' => 'nullable|date',
            'additional' => 'nullable|array',
            'additional.transcript' => 'nullable|string|max:200000',
            'additional.call_url' => 'nullable|string|max:2000',
        ]);
        $lead = ! empty($input['lead_id']) ? $this->findLead($input['lead_id']) : null;
        $person = $this->findPerson($input['person_id'] ?? $lead->person_id);
        abort_if($lead && $lead->person_id !== $person->id, 422, 'That lead belongs to a different person.');
        // Keep every key the app sends in additional, not only the validated ones.
        $additional = array_filter(['external_id' => $input['external_id'] ?? null]) + (array) request()->input('additional', []);
        // The playback link may come under any of the usual names, at the top level or inside additional.
        if ($recording = CallRecordings::pick((array) request()->input('additional', []), request()->all())) {
            $additional['recording_url'] = $recording;
        }
        if (isset($additional['call_url']) && ! str_starts_with((string) $additional['call_url'], 'https://')) {
            unset($additional['call_url']);
        }
        $from = ! empty($input['schedule_from']) ? $this->time($input['schedule_from']) : now();
        $values = [
            'type' => $input['type'], 'title' => $input['title'] ?? ($input['type'] === 'call' ? 'AI call' : ucfirst($input['type'])),
            'comment' => $input['comment'] ?? null, 'is_done' => (int) ($input['is_done'] ?? true), 'additional' => json_encode($additional, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'schedule_from' => $from, 'schedule_to' => ! empty($input['schedule_to']) ? $this->time($input['schedule_to']) : $from,
        ];

        $save = function () use ($input, $values, $person, $lead, $from) {
            return DB::transaction(function () use ($input, $values, $person, $lead, $from) {
                $existing = empty($input['external_id']) ? null : app(ActivityRepository::class)->getModel()->newQuery()
                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(additional, '$.external_id')) = ?", [$input['external_id']])->lockForUpdate()->first();
                if ($existing) {
                    // Notes people wrote on the call in the CRM survive BlackSync resending it.
                    $kept = (json_decode((string) $existing->getRawOriginal('additional'), true) ?: [])['notes'] ?? null;
                    if (is_string($kept) && $kept !== '') {
                        $values['additional'] = json_encode(['notes' => $kept] + (json_decode($values['additional'], true) ?: []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    }
                    $existing->fill($values)->save();
                    $activity = $existing;
                } else {
                    Event::dispatch('activity.create.before');
                    $activity = app(ActivityRepository::class)->create($values + ['user_id' => $this->user()->id]);
                    Event::dispatch('activity.create.after', $activity);
                }
                // These link tables have no unique keys, so only add a link that is missing.
                $this->link('person_activities', ['person_id' => $person->id, 'activity_id' => $activity->id]);
                if ($lead) {
                    $this->link('lead_activities', ['lead_id' => $lead->id, 'activity_id' => $activity->id]);
                }
                if ($person->organization_id) {
                    $this->link('workspace_organization_activities', ['organization_id' => $person->organization_id, 'activity_id' => $activity->id]);
                    if ($input['type'] !== 'note') {
                        DB::table('workspace_lead_profiles')->where('organization_id', $person->organization_id)
                            ->where(fn ($q) => $q->whereNull('last_contact_at')->orWhere('last_contact_at', '<', $from))->update(['last_contact_at' => $from]);
                    }
                }

                return [$activity->fresh(), ! $existing];
            });
        };
        // Retries with one external_id can arrive together: let one write at a time.
        [$activity, $created] = empty($input['external_id']) ? $save() : Cache::lock('blacksync-activity:'.sha1($input['external_id']), 20)->block(15, $save);
        // A call teaches the lead file something: fill its empty "About this lead" fields from the calls and website.
        if ($input['type'] === 'call' && $person->organization_id) {
            AutofillLead::dispatch((int) $person->organization_id)->delay(now()->addSeconds(20));
        }

        return $this->data($this->presentActivity($activity), status: $created ? 201 : 200);
    }

    // ── Presenters ────────────────────────────────────────────────────────

    protected function presentPerson($person, array $include): array
    {
        $profile = $person->organization_id ? DB::table('workspace_lead_profiles as p')->leftJoin('workspace_acquisition_sources as s', 's.id', '=', 'p.original_source_id')->where('p.organization_id', $person->organization_id)->first(['s.label']) : null;
        $phones = $this->personPhones($person);
        $data = [
            'id' => $person->id,
            'name' => $person->name,
            'contact_numbers' => collect($person->contact_numbers ?? [])->map(fn ($n) => ['value' => $this->phone($n['value'] ?? '') ?? ($n['value'] ?? ''), 'label' => $n['label'] ?? 'work'])->values()->all(),
            'emails' => collect($person->emails ?? [])->map(fn ($e) => ['value' => $e['value'] ?? '', 'label' => $e['label'] ?? 'work'])->values()->all(),
            'organization' => $person->organization ? ['id' => $person->organization->id, 'name' => $person->organization->name] : null,
            'tags' => DB::table('person_tags')->join('tags', 'tags.id', '=', 'person_tags.tag_id')->where('person_id', $person->id)->orderBy('tags.name')->pluck('tags.name')->all(),
            'source' => $profile?->label,
            'do_not_call' => $phones && DB::table('workspace_suppressions')->where('kind', 'phone')->whereIn('value', $phones)->exists(),
            'created_at' => $this->iso($person->created_at),
            'updated_at' => $this->iso($person->updated_at),
            'last_activity_at' => $this->iso($person->last_activity_at ?? null),
        ];
        if (in_array('stats', $include, true)) {
            $data['stats'] = $this->stats($person, $phones);
        }
        if (in_array('lead', $include, true)) {
            $lead = app(LeadRepository::class)->getModel()->newQuery()->with('stage')->where('person_id', $person->id)->latest('updated_at')->orderByDesc('id')->first();
            $data['lead'] = $lead ? ['id' => $lead->id, 'status' => $this->status($lead), 'stage_name' => $lead->stage?->name, 'updated_at' => $this->iso($lead->updated_at), 'closed_at' => $this->iso($lead->closed_at)] : null;
        }

        return $data;
    }

    protected function stats($person, array $phones): array
    {
        $activities = app(ActivityRepository::class)->getModel()->newQuery()->where('type', 'call')
            ->whereIn('id', DB::table('person_activities')->select('activity_id')->where('person_id', $person->id))->get(['id', 'title', 'additional', 'schedule_from', 'created_at']);
        $calls = $activities->map(function ($a) {
            $extra = json_decode((string) $a->additional, true) ?: [];

            return ['at' => $a->schedule_from ?? $a->created_at, 'connected' => (bool) ($extra['connected'] ?? false), 'result' => $extra['outcome_label'] ?? $extra['outcome'] ?? $a->title];
        });
        $messages = collect();
        if ($person->organization_id && $phones) {
            $digits = collect($phones)->map(fn ($p) => substr($p, -10));
            $messages = DB::table('workspace_communications')->where('organization_id', $person->organization_id)
                ->where(fn ($q) => $digits->each(fn ($d) => $q->orWhere('to_number', 'like', '%'.$d)->orWhere('from_number', 'like', '%'.$d)))
                ->get(['kind', 'direction', 'status', 'data', 'created_at']);
            $calls = $calls->concat($messages->where('kind', 'call')->map(fn ($c) => ['at' => Carbon::parse($c->created_at), 'connected' => in_array($c->status, ['completed', 'answered', 'in-progress'], true) && (int) (json_decode((string) $c->data, true)['duration_seconds'] ?? 0) > 0, 'result' => Str::headline((string) $c->status)]));
        }
        $last = $calls->sortByDesc(fn ($c) => $c['at']?->getTimestamp() ?? 0)->first();

        $inbound = $messages->filter(fn ($m) => $m->direction === 'inbound')->map(fn ($m) => ['at' => Carbon::parse($m->created_at), 'kind' => $m->kind]);
        $email = DB::table('emails')->where('person_id', $person->id)->where('folders', 'like', '%inbox%')->max('created_at');
        if ($email) {
            $inbound->push(['at' => Carbon::parse($email), 'kind' => 'email']);
        }
        $lastInbound = $inbound->sortByDesc(fn ($m) => $m['at']->getTimestamp())->first();

        return [
            'calls' => $calls->count(),
            'connected_calls' => $calls->where('connected', true)->count(),
            'last_call_at' => $this->iso($last['at'] ?? null),
            'last_call_result' => $last['result'] ?? null,
            'last_inbound_at' => $this->iso($lastInbound['at'] ?? null),
            'last_inbound_kind' => $lastInbound['kind'] ?? null,
        ];
    }

    protected function presentPipeline(object $pipeline): array
    {
        return [
            'id' => $pipeline->id, 'name' => $pipeline->name, 'is_default' => (bool) $pipeline->is_default,
            'stages' => DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'sort_order' => (int) $s->sort_order])->all(),
        ];
    }

    protected function presentLead($lead, bool $withPerson): array
    {
        $data = [
            'id' => $lead->id, 'title' => $lead->title, 'person_id' => $lead->person_id, 'pipeline_id' => $lead->lead_pipeline_id,
            'stage_id' => $lead->lead_pipeline_stage_id, 'status' => $this->status($lead), 'source' => $lead->source?->name,
            'updated_at' => $this->iso($lead->updated_at), 'closed_at' => $this->iso($lead->closed_at),
        ];
        if ($withPerson) {
            $data['person'] = $lead->person_id ? $this->presentPerson($this->findPerson($lead->person_id), []) : null;
        }

        return $data;
    }

    protected function presentActivity($activity): array
    {
        $extra = json_decode((string) $activity->additional, true) ?: [];

        return [
            'id' => $activity->id, 'type' => $activity->type, 'title' => $activity->title, 'comment' => $activity->comment,
            'is_done' => (bool) $activity->is_done, 'external_id' => $extra['external_id'] ?? null,
            'schedule_from' => $this->iso($activity->schedule_from), 'schedule_to' => $this->iso($activity->schedule_to),
            'created_at' => $this->iso($activity->created_at), 'updated_at' => $this->iso($activity->updated_at),
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    protected function personQuery(): Builder
    {
        return app(PersonRepository::class)->getModel()->newQuery()->with('organization')->select('persons.*')
            ->selectSub(DB::table('person_activities')->join('activities', 'activities.id', '=', 'person_activities.activity_id')
                ->whereColumn('person_activities.person_id', 'persons.id')->where('activities.type', '!=', 'system')->selectRaw('MAX(activities.created_at)'), 'last_activity_at');
    }

    protected function findPerson(int $id)
    {
        $person = $this->personQuery()->find($id);
        abort_unless($person, 404, 'That person does not exist in this workspace.');

        return $person;
    }

    protected function findLead(int $id)
    {
        $lead = app(LeadRepository::class)->getModel()->newQuery()->with(['stage', 'source'])->find($id);
        abort_unless($lead, 404, 'That lead does not exist in this workspace.');

        return $lead;
    }

    protected function link(string $table, array $row): void
    {
        if (! DB::table($table)->where($row)->exists()) {
            DB::table($table)->insert($row);
        }
    }

    protected function openLeads()
    {
        return DB::table('leads')->whereNotIn('lead_pipeline_stage_id', $this->closedStages());
    }

    protected function closedStages()
    {
        return DB::table('lead_pipeline_stages')->select('id')->whereIn('code', self::CLOSED);
    }

    protected function status($lead): string
    {
        return in_array($lead->stage?->code, self::CLOSED, true) ? $lead->stage->code : 'open';
    }

    protected function uniqueCode(Collection $stages, string $code): string
    {
        $base = $code;
        for ($i = 2; $stages->contains('code', $code); $i++) {
            $code = $base.'-'.$i;
        }

        return $code;
    }

    /** Sets the person's company source, creating the source if it is new. */
    protected function setSource(int $organizationId, string $label, bool $original): void
    {
        $label = trim($label);
        $code = Str::limit(Str::slug($label), 60, '') ?: 'other';
        $id = DB::table('workspace_acquisition_sources')->whereRaw('LOWER(label) = ?', [mb_strtolower($label)])->value('id')
            ?? DB::table('workspace_acquisition_sources')->where('code', $code)->value('id')
            ?? DB::table('workspace_acquisition_sources')->insertGetId(['code' => $code, 'label' => $label, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_lead_profiles')->updateOrInsert(['organization_id' => $organizationId], array_filter(['latest_source_id' => $id, 'original_source_id' => $original ? $id : null]) + ['updated_at' => now()]);
    }

    /** E.164 form of a phone number, assuming North America for bare 10-digit numbers. */
    protected function phone(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $value);
        if (! str_starts_with($value, '+') && ! str_starts_with($value, '00')) {
            $value = match (true) {
                strlen($digits) === 10 => '+1'.$digits,
                strlen($digits) === 11 && $digits[0] === '1' => '+'.$digits,
                default => '+'.$digits,
            };
        }

        return ContactIdentity::phone($value);
    }

    protected function personPhones($person): array
    {
        return collect($person->contact_numbers ?? [])->map(fn ($n) => $this->phone($n['value'] ?? ''))->filter()->unique()->values()->all();
    }

    /** Values from either ["+1…"] or [{"value": "+1…"}]. */
    protected function values(array $items): Collection
    {
        return collect($items)->map(fn ($item) => trim((string) (is_array($item) ? ($item['value'] ?? '') : $item)))->filter()->values();
    }

    protected function includes(): array
    {
        return array_filter(array_map('trim', explode(',', (string) request('include'))));
    }

    protected function pagingRules(): array
    {
        return ['limit' => 'nullable|integer|min:1|max:100', 'cursor' => 'nullable|string|max:200'];
    }

    protected function limit(): int
    {
        return (int) (request('limit') ?: 50);
    }

    /** Opaque cursor paging; a page asks for one row more to know whether another follows. */
    protected function paged($query, callable $present)
    {
        $offset = 0;
        if ($cursor = request('cursor')) {
            $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
            abort_unless($decoded && preg_match('/^o:(\d{1,9})$/', $decoded, $m), 422, 'That cursor is not valid. Start again without a cursor.');
            $offset = (int) $m[1];
        }
        $limit = $this->limit();
        $rows = $query->offset($offset)->limit($limit + 1)->get();
        $next = $rows->count() > $limit ? rtrim(strtr(base64_encode('o:'.($offset + $limit)), '+/', '-_'), '=') : null;

        return $this->data($rows->take($limit)->map($present)->values()->all(), $next);
    }

    protected function data(mixed $data, mixed $nextCursor = false, int $status = 200)
    {
        $body = ['data' => $data];
        if ($nextCursor !== false) {
            $body['meta'] = ['next_cursor' => $nextCursor];
        }

        return response()->json($body, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function context(): Context
    {
        return new Context($this->user(), ['read', 'write'], null, 'BlackSync AI');
    }

    protected function user()
    {
        return auth()->guard('user')->user();
    }

    protected function time(string $value): Carbon
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    protected function iso(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return ($value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->utc()->toIso8601String();
    }
}
