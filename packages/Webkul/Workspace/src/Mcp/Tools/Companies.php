<?php

namespace Webkul\Workspace\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Snapshot;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Mcp\Undo;
use Webkul\Workspace\Platform\AssetSync;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Services\WebsiteScanner;

/** Companies (organizations, called "leads" in the CRM screens). */
class Companies extends Toolkit
{
    public const LIFECYCLES = ['prospect', 'qualified', 'customer', 'nurture', 'lost', 'trial', 'onboarding'];

    /** Child tables re-pointed to the surviving company in a merge. */
    protected const MOVED = ['persons', 'workspace_records', 'workspace_communications', 'workspace_external_events', 'workspace_attribution_events'];

    public function tools(): array
    {
        $id = S::id('Company id.');
        $profile = [
            'owner_id' => S::id('Owner user id (list_team_members).'),
            'status_id' => S::id('Company status id (get_crm_schema → company_statuses).'),
            'status' => S::string('Company status by name, instead of status_id.', 100),
            'lifecycle' => S::enum('Lifecycle stage.', self::LIFECYCLES),
            'source' => S::string('Acquisition source code or name (get_crm_schema → company_sources).', 100),
            'website' => S::string('Website or domain.', 255),
            'next_follow_up_at' => S::datetime('When to follow up next'),
            'lead_score' => S::integer('Score 0-100.', 0, 100),
            'address' => S::string('Street address, one line.', 500),
            'custom_fields' => S::fields('Custom field codes and values (get_crm_schema → custom_fields.company).'),
        ] + $this->tagArgs();

        return [
            Tool::make('search_companies', 'Search and filter companies in your scope with paging and sorting. Returns owners, statuses, tags, sources and follow-up dates.')
                ->group('Companies')->read()->args([
                    'query' => S::string('Name contains, or a contact name/email at the company.', 200),
                    'owner_id' => S::id('Owner user id.'),
                    'status_id' => S::id('Company status id.'),
                    'tag' => S::string('Has this tag.', 60),
                    'lifecycle' => S::enum('Lifecycle stage.', self::LIFECYCLES),
                    'source' => S::string('Acquisition source code.', 100),
                    'no_contact_days' => S::integer('Only companies not contacted in at least this many days.', 1, 3650),
                    'created_after' => S::date('Created on or after'),
                    'updated_after' => S::date('Updated on or after'),
                ] + S::paging(['name', 'created_at', 'updated_at']))
                ->handle(fn (array $a) => $this->search($a)),

            Tool::make('get_company', 'Everything about one company: details, custom fields, contacts, opportunities, open tasks, tickets, customer/billing status and the recent activity timeline.')
                ->group('Companies')->read()->args(['company_id' => $id], ['company_id'])
                ->handle(fn (array $a) => $this->show((int) $a['company_id'])),

            Tool::make('create_company', 'Create a company, optionally with a first contact and opportunity. If a company with the same name or website already exists it is returned instead (duplicate: true) and nothing is created.')
                ->group('Companies')->write()->args([
                    'name' => S::string('Company name.', 255, 1),
                    'contact' => S::object('Optional first contact.', ['name' => S::string('Full name.', 255, 1), 'email' => S::email('Email.'), 'phone' => S::string('Phone.', 50), 'job_title' => S::string('Job title.', 255)], ['name']),
                    'opportunity' => S::object('Optional first opportunity (needs contact).', ['title' => S::string('Deal title.', 255, 1), 'value' => S::number('Deal value.', 0), 'pipeline_id' => S::id('Pipeline id (default pipeline if omitted).'), 'stage_id' => S::id('Stage id (first stage if omitted).'), 'expected_close_date' => S::date('Expected close')], ['title']),
                ] + $profile, ['name'])
                ->handle(fn (array $a, Context $c) => $this->create($a, $c)),

            Tool::make('update_company', 'Update a company: name, owner, status, lifecycle, source, website, follow-up date, score, address, tags and custom fields. Returns previous and new values.')
                ->group('Companies')->write()->args(['company_id' => $id, 'name' => S::string('New name.', 255, 1)] + $profile, ['company_id'])
                ->handle(fn (array $a, Context $c) => $this->update($a, $c)),

            Tool::make('delete_company', 'Delete a company. Its contacts are kept but unlinked; its tickets, notes links, statuses and profile are removed. Asks for confirmation and can be undone with undo_ai_change.')
                ->group('Companies')->manage()->destructive()->args(['company_id' => $id], ['company_id'])
                ->confirmAlways(fn (array $a) => $this->deletePreview((int) $a['company_id']))
                ->handle(fn (array $a, Context $c) => $this->delete((int) $a['company_id'], $c)),

            Tool::make('merge_companies', 'Merge duplicate companies into one. Contacts, activity, tickets, messages and tags move to the kept company; the duplicates are deleted. Asks for confirmation; undo_ai_change reverses it.')
                ->group('Companies')->manage()->destructive()->args(['keep_id' => S::id('Company to keep.'), 'merge_ids' => S::ids('Duplicate companies to merge into it.', 10)], ['keep_id', 'merge_ids'])
                ->confirmAlways(fn (array $a) => $this->mergePreview($a))
                ->handle(fn (array $a, Context $c) => $this->merge($a, $c)),
        ];
    }

    protected function search(array $a): array
    {
        $query = $this->companies()->with('user');
        if (! empty($a['query'])) {
            $like = $this->like($a['query']);
            $query->where(fn ($q) => $q->where('organizations.name', 'like', $like)->orWhereIn('organizations.id', DB::table('persons')->select('organization_id')->whereNotNull('organization_id')->where(fn ($p) => $p->where('name', 'like', $like)->orWhere('emails', 'like', $like))));
        }
        $query->when(! empty($a['owner_id']), fn ($q) => $q->where('organizations.user_id', $a['owner_id']))
            ->when(! empty($a['status_id']), fn ($q) => $q->whereIn('organizations.id', DB::table('workspace_organization_statuses')->select('organization_id')->where('lead_status_id', $a['status_id'])))
            ->when(! empty($a['tag']), fn ($q) => $q->whereIn('organizations.id', DB::table('workspace_lead_labels')->select('organization_id')->where('label', $a['tag'])))
            ->when(! empty($a['lifecycle']), fn ($q) => $q->whereIn('organizations.id', DB::table('workspace_lead_profiles')->select('organization_id')->where('lifecycle', $a['lifecycle'])))
            ->when(! empty($a['source']), fn ($q) => $q->whereIn('organizations.id', DB::table('workspace_lead_profiles as p')->join('workspace_acquisition_sources as s', 's.id', '=', 'p.original_source_id')->select('p.organization_id')->where('s.code', $a['source'])))
            ->when(! empty($a['no_contact_days']), fn ($q) => $q->whereNotIn('organizations.id', DB::table('workspace_lead_profiles')->select('organization_id')->where('last_contact_at', '>=', now()->subDays($a['no_contact_days']))))
            ->when(! empty($a['created_after']), fn ($q) => $q->where('organizations.created_at', '>=', Carbon::parse($a['created_after'])->startOfDay()))
            ->when(! empty($a['updated_after']), fn ($q) => $q->where('organizations.updated_at', '>=', Carbon::parse($a['updated_after'])->startOfDay()));

        return $this->paginate($query, $a, ['name' => 'organizations.name', 'created_at' => 'organizations.created_at', 'updated_at' => 'organizations.updated_at'], fn ($o) => $this->presentCompany($o));
    }

    public function show(int $id): array
    {
        $organization = $this->companies()->with(['user', 'persons.user'])->findOrFail($id);
        $personIds = $organization->persons->pluck('id');
        $deals = $this->deals()->with(['stage', 'pipeline', 'person', 'user', 'source', 'tags'])->whereIn('person_id', $personIds->all() ?: [0])->latest('updated_at')->limit(50)->get();
        $activityIds = DB::table('workspace_organization_activities')->where('organization_id', $id)->pluck('activity_id')
            ->merge(DB::table('person_activities')->whereIn('person_id', $personIds->all() ?: [0])->pluck('activity_id'))
            ->merge(DB::table('lead_activities')->whereIn('lead_id', $deals->pluck('id')->all() ?: [0])->pluck('activity_id'))->unique();
        $activities = ActivityProxy::modelClass()::query()->with('user')->whereIn('id', $activityIds->all() ?: [0])->orderByDesc('created_at')->limit(40)->get();
        $customer = DB::table('workspace_customers')->where('organization_id', $id)->first();

        return $this->presentCompany($organization, true) + [
            'contacts' => $organization->persons->map(fn ($p) => $this->presentContact($p))->values()->all(),
            'opportunities' => $deals->map(fn ($d) => $this->presentDeal($d))->values()->all(),
            'open_tasks' => $activities->where('is_done', 0)->map(fn ($a) => $this->presentActivity($a))->values()->all(),
            'timeline' => $activities->map(fn ($a) => $this->presentActivity($a))->values()->all(),
            'tickets' => DB::table('workspace_records')->where('kind', 'ticket')->where('organization_id', $id)->orderByDesc('id')->limit(20)->get(['id', 'title', 'status', 'created_at'])->all(),
            'customer' => $customer ? ['id' => $customer->id, 'type' => $customer->customer_type, 'lifecycle' => $customer->lifecycle, 'since' => $this->day($customer->started_at),
                'subscriptions' => DB::table('workspace_subscriptions')->where('customer_id', $customer->id)->get(['status', 'mrr_minor', 'currency', 'period_end', 'cancel_at_period_end'])->map(fn ($s) => ['status' => $s->status, 'mrr' => $s->mrr_minor / 100, 'currency' => $s->currency, 'period_end' => $this->day($s->period_end), 'cancel_at_period_end' => (bool) $s->cancel_at_period_end])->all()] : null,
        ];
    }

    /** Finds an existing company with the same name or website domain. */
    public function duplicateOf(string $name, ?string $website = null)
    {
        $match = app(OrganizationRepository::class)->getModel()->newQuery()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])->first();
        if (! $match && $website && ($host = app(WebsiteScanner::class)->host($website))) {
            $id = DB::table('workspace_lead_profiles')->where('domain', $host)->value('organization_id');
            $match = $id ? app(OrganizationRepository::class)->getModel()->newQuery()->find($id) : null;
        }

        return $match;
    }

    public function create(array $a, Context $c): array
    {
        if ($existing = $this->duplicateOf($a['name'], $a['website'] ?? null)) {
            $visible = $this->userIds() === null || in_array($existing->user_id, $this->userIds());

            return ['ok' => true, 'action' => 'none', 'duplicate' => true, 'entity' => 'company', 'id' => $existing->id, 'name' => $visible ? $existing->name : null,
                'message' => $visible ? 'A company with this name or website already exists; nothing was created. Use update_company to change it.' : 'A company with this name already exists but belongs to someone outside your access.', 'changes' => (object) []] + ($visible ? ['url' => route('admin.workspace.leads.view', $existing->id)] : []);
        }
        $owner = $this->assignee($a['owner_id'] ?? null) ?? $c->user->id;
        $statusId = $this->statusId($a);
        abort_if(! empty($a['opportunity']) && empty($a['contact']), 422, 'An opportunity needs a contact: include contact.name.');

        Event::dispatch('contacts.organization.create.before');
        $organization = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => trim($a['name']), 'user_id' => $owner, 'address' => isset($a['address']) ? ['address' => $a['address']] : null]);
        Event::dispatch('contacts.organization.create.after', $organization);
        app(AttributionService::class)->touch($organization->id, $this->sourceCode($a['source'] ?? null) ?? 'ai_assistant', 'mcp:'.$organization->id, 'lead.created');
        app(LeadStatusRepository::class)->assign([$organization->id], $statusId ?? app(LeadStatusRepository::class)->ordered()->first()?->id);
        $this->saveProfile($organization->id, $a);
        $tags = $this->touchesTags($a) ? $this->applyTags('company', $organization->id, $a['tags'] ?? null, $a['add_tags'] ?? []) : [];
        $this->saveCustom('organizations', $organization->id, $a['custom_fields'] ?? []);

        $result = ['ok' => true, 'action' => 'created', 'entity' => 'company', 'id' => $organization->id, 'name' => $organization->name, 'url' => route('admin.workspace.leads.view', $organization->id), 'tags' => $tags];
        $undo = [Undo::created('organizations', $organization->id, 'company')];

        if (! empty($a['contact'])) {
            $contact = app(Contacts::class)->create($a['contact'] + ['company_id' => $organization->id, 'owner_id' => $owner], $c, false);
            $result['contact_id'] = $contact['id'];
            $undo[] = Undo::created('persons', $contact['id'], 'contact');
            if (! empty($a['opportunity'])) {
                $deal = app(Deals::class)->create($a['opportunity'] + ['contact_id' => $contact['id'], 'owner_id' => $owner], $c, false);
                $result['opportunity_id'] = $deal['id'];
                $undo[] = Undo::created('leads', $deal['id'], 'opportunity');
            }
        }
        // Undo removes the deal, then the contact, then the company.
        $c->undo(Undo::combine(...$undo));

        return $result + ['changes' => ['company' => ['from' => null, 'to' => $organization->name]]];
    }

    public function update(array $a, Context $c): array
    {
        $organization = $this->company((int) $a['company_id']);
        $id = $organization->id;
        $before = $this->presentCompany($organization, true);
        $undo = Undo::capture(['organizations' => ['id' => $id]], [
            'attribute_values' => ['entity_type' => 'organizations', 'entity_id' => $id], 'workspace_lead_labels' => ['organization_id' => $id],
            'workspace_organization_statuses' => ['organization_id' => $id], 'workspace_lead_profiles' => ['organization_id' => $id],
        ]);

        $values = [];
        if (isset($a['name']) && trim($a['name']) !== $organization->name) {
            abort_if(app(OrganizationRepository::class)->getModel()->newQuery()->whereKeyNot($id)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($a['name']))])->exists(), 422, 'Another company already has that name. Use merge_companies to combine them.');
            $values['name'] = trim($a['name']);
        }
        if (! empty($a['owner_id'])) {
            $values['user_id'] = $this->assignee($a['owner_id']);
        }
        if (array_key_exists('address', $a)) {
            $values['address'] = $a['address'] ? ['address' => $a['address']] : null;
        }
        if ($values) {
            Event::dispatch('contacts.organization.update.before', $id);
            $organization = app(OrganizationRepository::class)->update($values + ['entity_type' => 'organizations'], $id, array_keys($values));
            Event::dispatch('contacts.organization.update.after', $organization);
        }
        if ($statusId = $this->statusId($a)) {
            app(LeadStatusRepository::class)->assign([$id], $statusId);
        }
        $this->saveProfile($id, $a);
        if ($this->touchesTags($a)) {
            $this->applyTags('company', $id, $a['tags'] ?? null, $a['add_tags'] ?? [], $a['remove_tags'] ?? []);
        }
        $custom = $this->saveCustom('organizations', $id, $a['custom_fields'] ?? []);

        $after = $this->presentCompany($organization->fresh(), true);
        $changes = $this->diff(collect($before)->except(['updated_at', 'custom_fields', 'url'])->all(), collect($after)->except(['updated_at', 'custom_fields', 'url'])->all());
        foreach ($custom as $code => $change) {
            $changes['custom_fields.'.$code] = $change;
        }
        $c->undo($undo);

        return $this->changed('company', $id, $changes ? 'updated' : 'unchanged', $changes, ['name' => $after['name'], 'url' => $after['url']]);
    }

    protected function deletePreview(int $id): array
    {
        $organization = $this->company($id);

        return ['delete_company' => ['id' => $id, 'name' => $organization->name], 'contacts_kept_but_unlinked' => DB::table('persons')->where('organization_id', $id)->count(),
            'tickets_removed' => DB::table('workspace_records')->where('organization_id', $id)->count(), 'recoverable' => 'Yes, with undo_ai_change.'];
    }

    protected function delete(int $id, Context $c): array
    {
        $organization = $this->company($id);
        $snapshot = Snapshot::company($id);
        Event::dispatch('contacts.organization.delete.before', $id);
        app(OrganizationRepository::class)->delete($id);
        Event::dispatch('contacts.organization.delete.after', $id);
        $c->undo(['steps' => [['op' => 'snapshot', 'snapshot' => $snapshot]]]);

        return $this->changed('company', $id, 'deleted', ['company' => ['from' => $organization->name, 'to' => null]], ['contacts_unlinked' => count($snapshot['links'][0]['ids'] ?? [])]);
    }

    protected function mergeTargets(array $a): array
    {
        $ids = array_values(array_unique(array_map('intval', $a['merge_ids'])));
        abort_if(in_array((int) $a['keep_id'], $ids), 422, 'keep_id cannot also be in merge_ids.');
        $keep = $this->company((int) $a['keep_id']);
        $merge = $this->companies()->whereIn('id', $ids)->get();
        abort_unless($merge->count() === count($ids), 404, 'One or more merge_ids were not found or are outside your access.');

        return [$keep, $merge];
    }

    protected function mergePreview(array $a): array
    {
        [$keep, $merge] = $this->mergeTargets($a);

        return ['keep' => ['id' => $keep->id, 'name' => $keep->name], 'merge_and_delete' => $merge->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'contacts' => DB::table('persons')->where('organization_id', $o->id)->count(), 'tickets' => DB::table('workspace_records')->where('organization_id', $o->id)->count()])->all(), 'recoverable' => 'Yes, with undo_ai_change.'];
    }

    protected function merge(array $a, Context $c): array
    {
        [$keep, $merge] = $this->mergeTargets($a);
        $keepId = $keep->id;
        $primary = Undo::capture(['organizations' => ['id' => $keepId]], ['workspace_lead_labels' => ['organization_id' => $keepId], 'workspace_lead_profiles' => ['organization_id' => $keepId], 'workspace_customers' => ['organization_id' => $keepId]]);
        $snapshots = [];
        $moves = [];
        $added = [];
        $moved = ['contacts' => 0, 'activities' => 0, 'tickets' => 0, 'tags' => 0];

        foreach ($merge as $duplicate) {
            $from = $duplicate->id;
            $snapshots[] = Snapshot::company($from);
            foreach (self::MOVED as $table) {
                foreach (DB::table($table)->where('organization_id', $from)->pluck('id') as $rowId) {
                    $moves[] = ['op' => 'update', 'table' => $table, 'where' => ['id' => $rowId], 'values' => ['organization_id' => $from]];
                }
                $count = DB::table($table)->where('organization_id', $from)->update(['organization_id' => $keepId]);
                $moved['contacts'] += $table === 'persons' ? $count : 0;
                $moved['tickets'] += $table === 'workspace_records' ? $count : 0;
            }
            foreach (DB::table('workspace_organization_activities')->where('organization_id', $from)->pluck('activity_id') as $activityId) {
                if (DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $keepId, 'activity_id' => $activityId])) {
                    $added[] = ['op' => 'delete', 'table' => 'workspace_organization_activities', 'where' => ['organization_id' => $keepId, 'activity_id' => $activityId]];
                    $moved['activities']++;
                }
            }
            foreach (DB::table('workspace_lead_labels')->where('organization_id', $from)->pluck('label') as $label) {
                if (! DB::table('workspace_lead_labels')->where('organization_id', $keepId)->where('label', $label)->exists()) {
                    DB::table('workspace_lead_labels')->insert(['organization_id' => $keepId, 'label' => $label]);
                    $moved['tags']++;
                }
            }
            // Keep the first customer relationship and fill profile gaps from the duplicate.
            if (! DB::table('workspace_customers')->where('organization_id', $keepId)->exists() && ($customer = DB::table('workspace_customers')->where('organization_id', $from)->first())) {
                DB::table('workspace_customers')->insert(collect((array) $customer)->except('id')->merge(['organization_id' => $keepId])->all());
            }
            $source = DB::table('workspace_lead_profiles')->where('organization_id', $from)->first();
            $target = DB::table('workspace_lead_profiles')->where('organization_id', $keepId)->first();
            if ($source && ! $target) {
                DB::table('workspace_lead_profiles')->insert(collect((array) $source)->except('id')->merge(['organization_id' => $keepId])->all());
            } elseif ($source && $target) {
                $fill = collect((array) $source)->only(['original_source_id', 'acquired_at', 'last_contact_at', 'next_follow_up_at', 'product_interest', 'lead_score', 'domain', 'next_action'])->filter(fn ($v, $k) => $v !== null && $target->{$k} === null)->all();
                if ($fill) {
                    DB::table('workspace_lead_profiles')->where('id', $target->id)->update($fill);
                }
            }
            app(OrganizationRepository::class)->delete($from);
        }
        DB::table('organizations')->where('id', $keepId)->update(['updated_at' => now()]);

        // Undo: restore duplicates, move rows back, drop copied links, then reset the kept company.
        $c->undo(['steps' => array_merge(array_map(fn ($s) => ['op' => 'snapshot', 'snapshot' => $s], $snapshots), $moves, $added, $primary['steps'])]);

        return $this->changed('company', $keepId, 'merged', ['merged_company_ids' => ['from' => $merge->pluck('id')->all(), 'to' => []]] + array_map(fn ($n) => ['from' => 0, 'to' => $n], array_filter($moved)), ['kept' => $keep->name, 'deleted_ids' => $merge->pluck('id')->all(), 'url' => route('admin.workspace.leads.view', $keepId)]);
    }

    /* ---------- helpers ---------- */

    protected function statusId(array $a): ?int
    {
        if (! empty($a['status_id'])) {
            abort_unless(DB::table('workspace_lead_statuses')->where('id', $a['status_id'])->exists(), 422, 'Unknown status_id. See get_crm_schema → company_statuses.');

            return (int) $a['status_id'];
        }
        if (! empty($a['status'])) {
            $id = DB::table('workspace_lead_statuses')->whereRaw('LOWER(name) = ?', [mb_strtolower($a['status'])])->value('id');
            abort_unless($id, 422, 'Unknown status "'.$a['status'].'". Options: '.DB::table('workspace_lead_statuses')->orderBy('sort_order')->pluck('name')->implode(', ').'.');

            return (int) $id;
        }

        return null;
    }

    protected function sourceCode(?string $source): ?string
    {
        if (! $source) {
            return null;
        }
        $code = DB::table('workspace_acquisition_sources')->where('code', $source)->orWhereRaw('LOWER(label) = ?', [mb_strtolower($source)])->value('code');
        abort_unless($code, 422, 'Unknown source "'.$source.'". Options: '.DB::table('workspace_acquisition_sources')->where('active', 1)->pluck('code')->implode(', ').'.');

        return $code;
    }

    /** Lifecycle, website, follow-up, score and source live on the company profile. */
    protected function saveProfile(int $id, array $a): void
    {
        $values = [];
        foreach (['lifecycle', 'lead_score'] as $key) {
            if (array_key_exists($key, $a)) {
                $values[$key] = $a[$key];
            }
        }
        if (array_key_exists('next_follow_up_at', $a)) {
            $values['next_follow_up_at'] = $a['next_follow_up_at'] ? Carbon::parse($a['next_follow_up_at']) : null;
        }
        if (! empty($a['website'])) {
            $values['domain'] = app(WebsiteScanner::class)->host($a['website']) ?? mb_substr($a['website'], 0, 255);
        }
        if (! empty($a['source'])) {
            $code = $this->sourceCode($a['source']);
            $values['latest_source_id'] = DB::table('workspace_acquisition_sources')->where('code', $code)->value('id');
            if (! DB::table('workspace_lead_profiles')->where('organization_id', $id)->whereNotNull('original_source_id')->exists()) {
                $values['original_source_id'] = $values['latest_source_id'];
            }
        }
        if (! $values) {
            return;
        }
        $exists = DB::table('workspace_lead_profiles')->where('organization_id', $id)->exists();
        $exists
            ? DB::table('workspace_lead_profiles')->where('organization_id', $id)->update($values + ['updated_at' => now()])
            : DB::table('workspace_lead_profiles')->insert($values + ['organization_id' => $id, 'lifecycle' => $values['lifecycle'] ?? 'prospect', 'created_at' => now(), 'updated_at' => now()]);
        if (! empty($values['domain'])) {
            rescue(fn () => app(AssetSync::class)->queue([$id], true), report: false);
        }
    }
}
