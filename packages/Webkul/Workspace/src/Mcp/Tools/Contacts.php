<?php

namespace Webkul\Workspace\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Snapshot;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Mcp\Undo;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Repositories\LeadStatusRepository;

/** Contacts (persons), bulk import and record assignment. */
class Contacts extends Toolkit
{
    /** Tables whose person_id rows move to the kept contact in a merge. */
    protected const MOVED = ['leads', 'emails', 'quotes', 'workspace_campaign_enrollments', 'workspace_mail_people'];

    /** Link tables copied to the kept contact in a merge. */
    protected const LINKS = ['person_activities' => 'activity_id', 'activity_participants' => 'activity_id', 'person_tags' => 'tag_id'];

    public function tools(): array
    {
        $id = S::id('Contact id.');
        $fields = [
            'name' => S::string('Full name.', 255, 1),
            'email' => S::email('Primary email.'),
            'emails' => S::strings('All emails (replaces the list).', 10, 255),
            'phone' => S::string('Primary phone.', 50),
            'phones' => S::strings('All phone numbers (replaces the list).', 10, 50),
            'job_title' => S::string('Job title.', 255),
            'company_id' => S::id('Company id to link the contact to.'),
            'company_name' => S::string('Company name; an existing company with this name is used, otherwise one is created.', 255),
            'owner_id' => S::id('Owner user id (list_team_members).'),
            'custom_fields' => S::fields('Custom field codes and values (get_crm_schema → custom_fields.contact).'),
        ] + $this->tagArgs();

        return [
            Tool::make('search_contacts', 'Search and filter contacts by name, email, phone, company, owner or tag, with paging and sorting.')
                ->group('Contacts')->read()->args([
                    'query' => S::string('Name, email or phone contains.', 200),
                    'company_id' => S::id('Only contacts at this company.'),
                    'owner_id' => S::id('Owner user id.'),
                    'tag' => S::string('Has this tag.', 60),
                    'has_email' => S::boolean('Only contacts with (true) or without (false) an email.'),
                    'updated_after' => S::date('Updated on or after'),
                ] + S::paging(['name', 'created_at', 'updated_at']))
                ->handle(fn (array $a) => $this->search($a)),

            Tool::make('get_contact', 'A contact\'s complete history: details, company, opportunities with stage history, emails, calls, notes, tasks and meetings in one timeline.')
                ->group('Contacts')->read()->args(['contact_id' => $id, 'timeline_limit' => S::integer('Timeline entries to return (default 50).', 1, 200)], ['contact_id'])
                ->handle(fn (array $a) => $this->show((int) $a['contact_id'], (int) ($a['timeline_limit'] ?? 50))),

            Tool::make('create_contact', 'Create a contact. If a contact with the same email or phone already exists it is returned instead (duplicate: true) and nothing is created.')
                ->group('Contacts')->write()->args($fields, ['name'])
                ->handle(fn (array $a, Context $c) => $this->create($a, $c)),

            Tool::make('update_contact', 'Update a contact\'s name, emails, phones, job title, company, owner, tags or custom fields. Returns previous and new values.')
                ->group('Contacts')->write()->args(['contact_id' => $id] + $fields, ['contact_id'])
                ->handle(fn (array $a, Context $c) => $this->update($a, $c)),

            Tool::make('delete_contact', 'Delete a contact and its links to activities and tags. A contact that still has opportunities cannot be deleted: move or delete those first, or merge the contact. Asks for confirmation; undo_ai_change restores it.')
                ->group('Contacts')->manage()->destructive()->args(['contact_id' => $id], ['contact_id'])
                ->confirmAlways(fn (array $a) => $this->deletePreview((int) $a['contact_id']))
                ->handle(fn (array $a, Context $c) => $this->delete((int) $a['contact_id'], $c)),

            Tool::make('merge_contacts', 'Merge duplicate contacts into one: emails, phones, opportunities, activity, emails and tags move to the kept contact and the duplicates are deleted. Asks for confirmation; undo_ai_change reverses it.')
                ->group('Contacts')->manage()->destructive()->args(['keep_id' => S::id('Contact to keep.'), 'merge_ids' => S::ids('Duplicate contacts to merge into it.', 10)], ['keep_id', 'merge_ids'])
                ->confirmAlways(fn (array $a) => $this->mergePreview($a))
                ->handle(fn (array $a, Context $c) => $this->merge($a, $c)),

            Tool::make('import_contacts', 'Bulk-import up to 500 contacts with duplicate detection by email and phone. Companies are matched by name or created. Use dry_run first to see what would happen; imports over 25 rows ask for confirmation. undo_ai_change removes what was imported.')
                ->group('Contacts')->write()->args([
                    'contacts' => S::arrayOf('Rows to import.', S::object('One contact.', [
                        'name' => S::string('Full name.', 255, 1), 'email' => S::email('Email.'), 'phone' => S::string('Phone.', 50), 'job_title' => S::string('Job title.', 255),
                        'company' => S::string('Company name.', 255), 'tags' => S::strings('Tags.', 10, 60), 'notes' => S::text('Note to add to the contact.', 5000),
                    ], ['name']), 500, 1),
                    'on_duplicate' => S::enum('What to do when a row matches an existing contact (default skip).', ['skip', 'update']),
                    'owner_id' => S::id('Owner for new records (default you).'),
                    'source' => S::string('Acquisition source code for new companies (default csv).', 100),
                    'add_tags' => S::strings('Tags added to every imported contact.', 10, 60),
                    'dry_run' => S::boolean('Only report what would be created, updated or skipped.'),
                ], ['contacts'])
                ->confirmWhen(fn (array $a) => count($a['contacts']) > 25 && empty($a['dry_run']) ? $this->import($a + ['dry_run' => true], null) : null)
                ->handle(fn (array $a, Context $c) => $this->import($a, $c)),

            Tool::make('assign_records', 'Assign companies, contacts, opportunities or tasks to a team member. More than 25 records asks for confirmation. Returns previous owners; undo_ai_change reverts.')
                ->group('Team')->write()->args([
                    'entity' => S::enum('Record type.', ['company', 'contact', 'opportunity', 'task']),
                    'ids' => S::ids('Record ids.', 500),
                    'owner_id' => S::id('New owner user id (list_team_members).'),
                ], ['entity', 'ids', 'owner_id'])
                ->confirmWhen(fn (array $a) => count($a['ids']) > 25 ? ['assign' => count($a['ids']).' '.$a['entity'].' record(s)', 'to' => $this->teammates()->whereKey($a['owner_id'])->value('name')] : null)
                ->handle(fn (array $a, Context $c) => $this->assign($a, $c)),
        ];
    }

    protected function search(array $a): array
    {
        $query = $this->contacts()->with(['organization', 'user']);
        if (! empty($a['query'])) {
            $like = $this->like($a['query']);
            $digits = preg_replace('/\D+/', '', $a['query']);
            $query->where(fn ($q) => $q->where('persons.name', 'like', $like)->orWhere('persons.emails', 'like', $like)->orWhere('persons.contact_numbers', 'like', $like)
                ->when(strlen($digits) >= 7, fn ($q) => $q->orWhere('persons.contact_numbers', 'like', '%'.substr($digits, -10).'%')));
        }
        $query->when(! empty($a['company_id']), fn ($q) => $q->where('persons.organization_id', $a['company_id']))
            ->when(! empty($a['owner_id']), fn ($q) => $q->where('persons.user_id', $a['owner_id']))
            ->when(! empty($a['tag']), fn ($q) => $q->whereIn('persons.id', DB::table('person_tags')->join('tags', 'tags.id', '=', 'person_tags.tag_id')->select('person_id')->where('tags.name', $a['tag'])))
            ->when(isset($a['has_email']), fn ($q) => $a['has_email'] ? $q->where('persons.emails', 'like', '%"value":%"%@%') : $q->where(fn ($q) => $q->whereNull('persons.emails')->orWhere('persons.emails', 'not like', '%@%')))
            ->when(! empty($a['updated_after']), fn ($q) => $q->where('persons.updated_at', '>=', Carbon::parse($a['updated_after'])->startOfDay()));

        return $this->paginate($query, $a, ['name' => 'persons.name', 'created_at' => 'persons.created_at', 'updated_at' => 'persons.updated_at'], fn ($p) => $this->presentContact($p));
    }

    public function show(int $id, int $limit = 50): array
    {
        $person = $this->contacts()->with(['organization', 'user'])->findOrFail($id);
        $deals = $this->deals()->with(['stage', 'pipeline', 'person.organization', 'user', 'source', 'tags'])->where('person_id', $id)->latest('updated_at')->get();
        $activityIds = DB::table('person_activities')->where('person_id', $id)->pluck('activity_id')
            ->merge(DB::table('lead_activities')->whereIn('lead_id', $deals->pluck('id')->all() ?: [0])->pluck('activity_id'))->unique();
        $timeline = ActivityProxy::modelClass()::query()->with('user')->whereIn('id', $activityIds->all() ?: [0])->orderByDesc('created_at')->limit($limit)->get()
            ->map(fn ($activity) => $this->presentActivity($activity) + ['at' => $this->date($activity->schedule_from ?? $activity->created_at)]);

        $emails = DB::table('emails')->where(fn ($q) => $q->where('person_id', $id)->when($deals->isNotEmpty(), fn ($q) => $q->orWhereIn('lead_id', $deals->pluck('id'))))
            ->orderByDesc('created_at')->limit($limit)->get(['id', 'subject', 'from', 'reply', 'created_at'])
            ->map(fn ($e) => ['id' => 'email:'.$e->id, 'type' => 'email', 'title' => $e->subject, 'from' => collect(json_decode($e->from ?? '[]', true))->flatten()->first(), 'snippet' => mb_substr(trim(strip_tags((string) $e->reply)), 0, 300), 'at' => $this->date($e->created_at)]);
        $phones = collect($person->contact_numbers ?? [])->pluck('value')->map(fn ($p) => substr(preg_replace('/\D+/', '', (string) $p), -10))->filter(fn ($p) => strlen($p) >= 7);
        if ($person->organization_id) {
            $emails = $emails->merge(DB::table('workspace_communications')->where('organization_id', $person->organization_id)->orderByDesc('id')->limit($limit)->get()
                ->filter(fn ($m) => $phones->isEmpty() || $phones->contains(fn ($p) => str_contains(preg_replace('/\D+/', '', ($m->from_number ?? '').' '.($m->to_number ?? '')), $p)))
                ->map(fn ($m) => ['id' => 'communication:'.$m->id, 'type' => $m->kind, 'direction' => $m->direction, 'status' => $m->status, 'snippet' => mb_substr(trim(strip_tags((string) $m->body)), 0, 300), 'at' => $this->date($m->created_at)]));
        }
        $history = DB::table('workspace_stage_history as h')->leftJoin('lead_pipeline_stages as f', 'f.id', '=', 'h.previous_stage_id')->leftJoin('lead_pipeline_stages as t', 't.id', '=', 'h.new_stage_id')
            ->whereIn('h.lead_id', $deals->pluck('id')->all() ?: [0])->orderByDesc('h.id')->limit($limit)->get(['h.lead_id', 'f.name as from', 't.name as to', 'h.entered_at'])
            ->map(fn ($h) => ['type' => 'stage_change', 'opportunity_id' => $h->lead_id, 'title' => ($h->from ?? 'new').' → '.$h->to, 'at' => $this->date($h->entered_at)]);

        return $this->presentContact($person, true) + [
            'company' => $person->organization ? ['id' => $person->organization->id, 'name' => $person->organization->name] : null,
            'opportunities' => $deals->map(fn ($d) => $this->presentDeal($d))->values()->all(),
            'open_tasks' => $timeline->where('done', false)->where('type', 'task')->values()->all(),
            'last_activity_at' => $timeline->merge($emails)->pluck('at')->filter()->sortDesc()->first(),
            'timeline' => $timeline->merge($emails)->merge($history)->sortByDesc('at')->take($limit)->values()->all(),
        ];
    }

    /** Existing contact with any of these emails or phones (last 10 digits). */
    public function duplicateOf(array $emails, array $phones)
    {
        $query = app(PersonRepository::class)->getModel()->newQuery();
        $any = false;
        foreach (array_filter($emails) as $email) {
            $query->orWhere('emails', 'like', '%"'.addcslashes(mb_strtolower($email), '%_\\"').'"%');
            $query->orWhere('emails', 'like', '%"'.addcslashes($email, '%_\\"').'"%');
            $any = true;
        }
        foreach (array_filter($phones) as $phone) {
            $digits = substr(preg_replace('/\D+/', '', $phone), -10);
            if (strlen($digits) >= 7) {
                $query->orWhereRaw("REGEXP_REPLACE(contact_numbers, '[^0-9]', '') LIKE ?", ['%'.$digits.'%']);
                $any = true;
            }
        }

        return $any ? $query->first() : null;
    }

    protected function emailList(array $a, array $current = []): ?array
    {
        if (isset($a['emails'])) {
            return collect($a['emails'])->map(fn ($e) => ['value' => trim($e), 'label' => 'work'])->filter(fn ($e) => filter_var($e['value'], FILTER_VALIDATE_EMAIL))->values()->all();
        }
        if (! empty($a['email'])) {
            $rest = collect($current)->reject(fn ($e) => strcasecmp($e['value'] ?? '', $a['email']) === 0)->values()->all();

            return array_merge([['value' => trim($a['email']), 'label' => 'work']], $rest);
        }

        return null;
    }

    protected function phoneList(array $a, array $current = []): ?array
    {
        if (isset($a['phones'])) {
            return collect($a['phones'])->map(fn ($p) => ['value' => trim($p), 'label' => 'work'])->filter(fn ($p) => $p['value'] !== '')->values()->all();
        }
        if (! empty($a['phone'])) {
            $rest = collect($current)->reject(fn ($p) => preg_replace('/\D+/', '', $p['value'] ?? '') === preg_replace('/\D+/', '', $a['phone']))->values()->all();

            return array_merge([['value' => trim($a['phone']), 'label' => 'work']], $rest);
        }

        return null;
    }

    /** The company for a contact: the given id, an existing one by name, or a new one. */
    public function companyFor(array $a, int $owner): ?int
    {
        return $this->companyId($a, $owner);
    }

    protected function companyId(array $a, int $owner): ?int
    {
        if (! empty($a['company_id'])) {
            return $this->company((int) $a['company_id'])->id;
        }
        if (empty($a['company_name'])) {
            return null;
        }
        $existing = app(Companies::class)->duplicateOf($a['company_name']);
        if ($existing) {
            abort_unless($this->userIds() === null || in_array($existing->user_id, $this->userIds()), 403, 'A company named "'.$a['company_name'].'" exists but is outside your access.');

            return $existing->id;
        }
        $organization = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => trim($a['company_name']), 'user_id' => $owner]);
        app(AttributionService::class)->touch($organization->id, 'api', 'mcp:'.$organization->id, 'lead.created');
        app(LeadStatusRepository::class)->assign([$organization->id], app(LeadStatusRepository::class)->ordered()->first()?->id);

        return $organization->id;
    }

    public function create(array $a, Context $c, bool $standalone = true): array
    {
        $emails = $this->emailList($a) ?? [];
        $phones = $this->phoneList($a) ?? [];
        if ($existing = $this->duplicateOf(array_column($emails, 'value'), array_column($phones, 'value'))) {
            $visible = $this->userIds() === null || in_array($existing->user_id, $this->userIds());

            return ['ok' => true, 'action' => 'none', 'duplicate' => true, 'entity' => 'contact', 'id' => $existing->id, 'name' => $visible ? $existing->name : null, 'company_id' => $visible ? $existing->organization_id : null,
                'message' => $visible ? 'A contact with this email or phone already exists; nothing was created. Use update_contact to change it.' : 'A contact with this email or phone exists but belongs to someone outside your access.', 'changes' => (object) []];
        }
        $owner = $this->assignee($a['owner_id'] ?? null) ?? $c->user->id;
        $companyCreated = ! empty($a['company_name']) && empty($a['company_id']) && ! app(Companies::class)->duplicateOf($a['company_name']);
        $companyId = $this->companyId($a, $owner);

        Event::dispatch('contacts.person.create.before');
        $person = app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => trim($a['name']), 'job_title' => $a['job_title'] ?? null, 'emails' => $emails, 'contact_numbers' => $phones, 'organization_id' => $companyId, 'user_id' => $owner]);
        Event::dispatch('contacts.person.create.after', $person);
        $tags = $this->touchesTags($a) ? $this->applyTags('contact', $person->id, $a['tags'] ?? null, $a['add_tags'] ?? []) : [];
        $this->saveCustom('persons', $person->id, $a['custom_fields'] ?? []);

        if ($standalone) {
            $undo = [Undo::created('persons', $person->id, 'contact')];
            if ($companyCreated && $companyId) {
                array_unshift($undo, Undo::created('organizations', $companyId, 'company'));
            }
            $c->undo(Undo::combine(...$undo));
        }

        return ['ok' => true, 'action' => 'created', 'entity' => 'contact', 'id' => $person->id, 'name' => $person->name, 'company_id' => $companyId, 'company_created' => $companyCreated, 'tags' => $tags,
            'url' => $companyId ? route('admin.workspace.leads.view', $companyId) : route('admin.contacts.persons.view', $person->id), 'changes' => ['contact' => ['from' => null, 'to' => $person->name]]];
    }

    public function update(array $a, Context $c): array
    {
        $person = $this->contact((int) $a['contact_id']);
        $id = $person->id;
        $before = $this->presentContact($person->load(['organization', 'user']), true);
        $undo = Undo::capture(['persons' => ['id' => $id]], ['attribute_values' => ['entity_type' => 'persons', 'entity_id' => $id], 'person_tags' => ['person_id' => $id]]);

        $values = [];
        if (! empty($a['name'])) {
            $values['name'] = trim($a['name']);
        }
        if (array_key_exists('job_title', $a)) {
            $values['job_title'] = $a['job_title'];
        }
        if (($emails = $this->emailList($a, $person->emails ?? [])) !== null) {
            $values['emails'] = $emails;
        }
        if (($phones = $this->phoneList($a, $person->contact_numbers ?? [])) !== null) {
            $values['contact_numbers'] = $phones;
        }
        if (! empty($a['owner_id'])) {
            $values['user_id'] = $this->assignee($a['owner_id']);
        }
        if (! empty($a['company_id']) || ! empty($a['company_name'])) {
            $values['organization_id'] = $this->companyId($a, $values['user_id'] ?? $person->user_id ?? $c->user->id);
        }
        if ($values) {
            $data = $values + ['entity_type' => 'persons', 'user_id' => $values['user_id'] ?? $person->user_id, 'organization_id' => $values['organization_id'] ?? $person->organization_id, 'emails' => $values['emails'] ?? $person->emails, 'contact_numbers' => $values['contact_numbers'] ?? $person->contact_numbers];
            Event::dispatch('contacts.person.update.before', $id);
            $person = app(PersonRepository::class)->update($data, $id, array_keys($values));
            Event::dispatch('contacts.person.update.after', $person);
        }
        if ($this->touchesTags($a)) {
            $this->applyTags('contact', $id, $a['tags'] ?? null, $a['add_tags'] ?? [], $a['remove_tags'] ?? []);
        }
        $custom = $this->saveCustom('persons', $id, $a['custom_fields'] ?? []);

        $after = $this->presentContact($person->fresh(['organization', 'user']), true);
        $changes = $this->diff(collect($before)->except(['updated_at', 'custom_fields', 'url'])->all(), collect($after)->except(['updated_at', 'custom_fields', 'url'])->all());
        foreach ($custom as $code => $change) {
            $changes['custom_fields.'.$code] = $change;
        }
        $c->undo($undo);

        return $this->changed('contact', $id, $changes ? 'updated' : 'unchanged', $changes, ['name' => $after['name'], 'url' => $after['url']]);
    }

    protected function deletePreview(int $id): array
    {
        $person = $this->contact($id);
        $deals = DB::table('leads')->where('person_id', $id)->get(['id', 'title']);
        abort_if($deals->isNotEmpty(), 422, "{$person->name} still has ".$deals->count().' opportunit'.($deals->count() === 1 ? 'y' : 'ies').' ('.$deals->map(fn ($d) => "#{$d->id} {$d->title}")->implode(', ').'). Use update_opportunity to give them another contact, delete_opportunity, or merge_contacts.');

        return ['delete_contact' => ['id' => $id, 'name' => $person->name, 'emails' => collect($person->emails ?? [])->pluck('value')->all()], 'activities_unlinked' => DB::table('person_activities')->where('person_id', $id)->count(), 'recoverable' => 'Yes, with undo_ai_change.'];
    }

    protected function delete(int $id, Context $c): array
    {
        $preview = $this->deletePreview($id);
        $snapshot = Snapshot::contact($id);
        Event::dispatch('contacts.person.delete.before', $id);
        app(PersonRepository::class)->delete($id);
        Event::dispatch('contacts.person.delete.after', $id);
        $c->undo(['steps' => [['op' => 'snapshot', 'snapshot' => $snapshot]]]);

        return $this->changed('contact', $id, 'deleted', ['contact' => ['from' => $preview['delete_contact']['name'], 'to' => null]]);
    }

    protected function mergeTargets(array $a): array
    {
        $ids = array_values(array_unique(array_map('intval', $a['merge_ids'])));
        abort_if(in_array((int) $a['keep_id'], $ids), 422, 'keep_id cannot also be in merge_ids.');
        $keep = $this->contact((int) $a['keep_id']);
        $merge = $this->contacts()->whereIn('id', $ids)->get();
        abort_unless($merge->count() === count($ids), 404, 'One or more merge_ids were not found or are outside your access.');

        return [$keep, $merge];
    }

    protected function mergePreview(array $a): array
    {
        [$keep, $merge] = $this->mergeTargets($a);

        return ['keep' => $this->presentContact($keep), 'merge_and_delete' => $merge->map(fn ($p) => $this->presentContact($p) + ['opportunities' => DB::table('leads')->where('person_id', $p->id)->count()])->all(), 'recoverable' => 'Yes, with undo_ai_change.'];
    }

    protected function merge(array $a, Context $c): array
    {
        [$keep, $merge] = $this->mergeTargets($a);
        $keepId = $keep->id;
        $primary = Undo::capture(['persons' => ['id' => $keepId]]);
        $snapshots = [];
        $moves = [];
        $added = [];
        $counts = ['opportunities' => 0, 'emails' => 0, 'activities' => 0, 'tags' => 0];
        $emails = collect($keep->emails ?? []);
        $phones = collect($keep->contact_numbers ?? []);

        foreach ($merge as $duplicate) {
            $from = $duplicate->id;
            foreach (self::MOVED as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach (DB::table($table)->where('person_id', $from)->pluck('id') as $rowId) {
                    if (rescue(fn () => DB::table($table)->where('id', $rowId)->update(['person_id' => $keepId]), 0, false)) {
                        $moves[] = ['op' => 'update', 'table' => $table, 'where' => ['id' => $rowId], 'values' => ['person_id' => $from]];
                        $counts['opportunities'] += $table === 'leads' ? 1 : 0;
                        $counts['emails'] += $table === 'emails' ? 1 : 0;
                    }
                }
            }
            foreach (self::LINKS as $table => $column) {
                foreach (DB::table($table)->where('person_id', $from)->pluck($column) as $value) {
                    if (DB::table($table)->insertOrIgnore(['person_id' => $keepId, $column => $value])) {
                        $added[] = ['op' => 'delete', 'table' => $table, 'where' => ['person_id' => $keepId, $column => $value]];
                        $counts[$table === 'person_tags' ? 'tags' : 'activities'] += $table === 'activity_participants' ? 0 : 1;
                    }
                }
            }
            $emails = $emails->merge($duplicate->emails ?? []);
            $phones = $phones->merge($duplicate->contact_numbers ?? []);
            $keep->organization_id = $keep->organization_id ?: $duplicate->organization_id;
            $keep->job_title = $keep->job_title ?: $duplicate->job_title;
            $snapshots[] = Snapshot::contact($from);
            app(PersonRepository::class)->delete($from);
        }
        $emails = $emails->unique(fn ($e) => mb_strtolower($e['value'] ?? ''))->filter(fn ($e) => ! empty($e['value']))->values()->all();
        $phones = $phones->unique(fn ($p) => preg_replace('/\D+/', '', $p['value'] ?? ''))->filter(fn ($p) => ! empty($p['value']))->values()->all();
        app(PersonRepository::class)->update(['entity_type' => 'persons', 'emails' => $emails, 'contact_numbers' => $phones, 'organization_id' => $keep->organization_id, 'job_title' => $keep->job_title, 'user_id' => $keep->user_id], $keepId, ['emails', 'contact_numbers', 'organization_id', 'job_title']);

        $c->undo(['steps' => array_merge(array_map(fn ($s) => ['op' => 'snapshot', 'snapshot' => $s], $snapshots), $moves, $added, $primary['steps'])]);

        return $this->changed('contact', $keepId, 'merged', ['merged_contact_ids' => ['from' => $merge->pluck('id')->all(), 'to' => []], 'emails' => ['from' => collect($keep->getOriginal('emails') ?? [])->pluck('value')->all(), 'to' => array_column($emails, 'value')], 'phones' => ['from' => collect($keep->getOriginal('contact_numbers') ?? [])->pluck('value')->all(), 'to' => array_column($phones, 'value')]] + array_map(fn ($n) => ['from' => 0, 'to' => $n], array_filter($counts)), ['kept' => $keep->name, 'deleted_ids' => $merge->pluck('id')->all()]);
    }

    /** Imports rows; with a null context (preview) or dry_run nothing is written. */
    protected function import(array $a, ?Context $c): array
    {
        $dry = ! empty($a['dry_run']) || ! $c;
        $mode = $a['on_duplicate'] ?? 'skip';
        $owner = $this->assignee($a['owner_id'] ?? null) ?? $this->user()->id;
        $source = ! empty($a['source']) ? (DB::table('workspace_acquisition_sources')->where('code', $a['source'])->value('code') ?? abort(422, 'Unknown source code. See get_crm_schema → company_sources.')) : 'csv';
        $report = ['created' => [], 'updated' => [], 'skipped' => [], 'errors' => []];
        $undo = [];
        $seen = [];
        $companies = [];

        foreach ($a['contacts'] as $index => $row) {
            $row = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row);
            $key = mb_strtolower($row['email'] ?? '') ?: substr(preg_replace('/\D+/', '', $row['phone'] ?? ''), -10);
            if ($key && isset($seen[$key])) {
                $report['skipped'][] = ['row' => $index + 1, 'name' => $row['name'], 'reason' => 'Duplicate of row '.$seen[$key].' in this import.'];

                continue;
            }
            if ($key) {
                $seen[$key] = $index + 1;
            }
            $existing = $this->duplicateOf([$row['email'] ?? null], [$row['phone'] ?? null]);
            if ($existing && ($mode === 'skip' || ($this->userIds() !== null && ! in_array($existing->user_id, $this->userIds())))) {
                $report['skipped'][] = ['row' => $index + 1, 'name' => $row['name'], 'reason' => 'Matches existing contact #'.$existing->id.' ('.$existing->name.').', 'existing_id' => $existing->id];

                continue;
            }
            if ($dry) {
                $report[$existing ? 'updated' : 'created'][] = ['row' => $index + 1, 'name' => $row['name'], 'id' => $existing?->id, 'company' => $row['company'] ?? null];

                continue;
            }
            try {
                DB::transaction(function () use ($row, $index, $existing, $owner, $source, $a, &$report, &$undo, &$companies) {
                    $companyId = null;
                    if (! empty($row['company'])) {
                        $lower = mb_strtolower($row['company']);
                        if (! isset($companies[$lower])) {
                            $found = app(Companies::class)->duplicateOf($row['company']);
                            if (! $found) {
                                $found = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => $row['company'], 'user_id' => $owner]);
                                app(AttributionService::class)->touch($found->id, $source, 'mcp-import:'.$found->id, 'lead.created');
                                app(LeadStatusRepository::class)->assign([$found->id], app(LeadStatusRepository::class)->ordered()->first()?->id);
                                $undo[] = Undo::created('organizations', $found->id, 'company');
                            }
                            $companies[$lower] = $found->id;
                        }
                        $companyId = $companies[$lower];
                    }
                    $tags = array_merge($row['tags'] ?? [], $a['add_tags'] ?? []);
                    if ($existing) {
                        $undo[] = Undo::capture(['persons' => ['id' => $existing->id]], ['person_tags' => ['person_id' => $existing->id]]);
                        $values = array_filter(['job_title' => $row['job_title'] ?? null, 'organization_id' => $companyId]);
                        $values['emails'] = $this->emailList(['email' => $row['email'] ?? null], $existing->emails ?? []) ?? $existing->emails;
                        $values['contact_numbers'] = $this->phoneList(['phone' => $row['phone'] ?? null], $existing->contact_numbers ?? []) ?? $existing->contact_numbers;
                        app(PersonRepository::class)->update($values + ['entity_type' => 'persons', 'user_id' => $existing->user_id, 'organization_id' => $companyId ?? $existing->organization_id], $existing->id, array_keys($values));
                        if ($tags) {
                            $this->applyTags('contact', $existing->id, null, $tags);
                        }
                        $report['updated'][] = ['row' => $index + 1, 'id' => $existing->id, 'name' => $existing->name];
                        $personId = $existing->id;
                    } else {
                        $person = app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => $row['name'], 'job_title' => $row['job_title'] ?? null, 'organization_id' => $companyId, 'user_id' => $owner,
                            'emails' => ! empty($row['email']) ? [['value' => $row['email'], 'label' => 'work']] : [], 'contact_numbers' => ! empty($row['phone']) ? [['value' => $row['phone'], 'label' => 'work']] : []]);
                        if ($tags) {
                            $this->applyTags('contact', $person->id, null, $tags);
                        }
                        $undo[] = Undo::created('persons', $person->id, 'contact');
                        $report['created'][] = ['row' => $index + 1, 'id' => $person->id, 'name' => $person->name, 'company_id' => $companyId];
                        $personId = $person->id;
                    }
                    if (! empty($row['notes'])) {
                        $activity = ActivityProxy::modelClass()::query()->create(['type' => 'note', 'title' => 'Imported note', 'comment' => $row['notes'], 'is_done' => 1, 'user_id' => $this->user()->id]);
                        DB::table('person_activities')->insert(['person_id' => $personId, 'activity_id' => $activity->id]);
                        $undo[] = Undo::created('activities', $activity->id, 'note');
                    }
                });
            } catch (\Throwable $e) {
                $report['errors'][] = ['row' => $index + 1, 'name' => $row['name'], 'error' => $e instanceof HttpException ? $e->getMessage() : 'Could not import this row.'];
            }
        }
        if ($c && ! $dry && $undo) {
            $c->undo(Undo::combine(...$undo));
        }

        return ['ok' => true, 'action' => $dry ? 'dry_run' : 'imported', 'entity' => 'contact',
            'summary' => ['rows' => count($a['contacts']), 'created' => count($report['created']), 'updated' => count($report['updated']), 'skipped' => count($report['skipped']), 'errors' => count($report['errors'])]] + $report;
    }

    protected function assign(array $a, Context $c): array
    {
        $owner = $this->assignee((int) $a['owner_id']);
        $ids = array_values(array_unique(array_map('intval', $a['ids'])));
        [$table, $query] = match ($a['entity']) {
            'company' => ['organizations', $this->companies()],
            'contact' => ['persons', $this->contacts()],
            'opportunity' => ['leads', $this->deals()],
            'task' => ['activities', $this->scope(ActivityProxy::modelClass()::query())],
        };
        $rows = $query->whereIn($table.'.id', $ids)->get([$table.'.id', $table.'.user_id']);
        $missing = array_values(array_diff($ids, $rows->pluck('id')->all()));
        $undo = ['steps' => $rows->map(fn ($r) => ['op' => 'update', 'table' => $table, 'where' => ['id' => $r->id], 'values' => ['user_id' => $r->user_id]])->all()];
        $changed = $rows->where('user_id', '!=', $owner);
        DB::table($table)->whereIn('id', $changed->pluck('id')->all() ?: [0])->update(['user_id' => $owner, 'updated_at' => now()]);
        if ($a['entity'] === 'contact') {
            foreach ($changed as $row) {
                $person = app(PersonRepository::class)->getModel()->newQuery()->find($row->id);
                rescue(fn () => DB::table('persons')->where('id', $row->id)->update(['unique_id' => implode('|', array_filter([$owner, $person->organization_id, $person->emails[0]['value'] ?? null])).(! empty($person->contact_numbers[0]['value']) ? '|'.$person->contact_numbers[0]['value'] : '')]), report: false);
            }
        }
        $c->undo($undo);
        $name = $this->teammates()->whereKey($owner)->value('name');

        return ['ok' => true, 'action' => 'assigned', 'entity' => $a['entity'], 'owner_id' => $owner, 'owner' => $name,
            'changed' => $changed->map(fn ($r) => ['id' => $r->id, 'owner_id' => ['from' => $r->user_id, 'to' => $owner]])->values()->all(),
            'already_owned' => $rows->where('user_id', $owner)->pluck('id')->values()->all(), 'not_found' => $missing];
    }
}
