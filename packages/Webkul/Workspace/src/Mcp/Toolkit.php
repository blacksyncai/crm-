<?php

namespace Webkul\Workspace\Mcp;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Repositories\AttributeValueRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Models\UserProxy;

/**
 * Shared scoping, lookup, presentation and change-tracking helpers for tool providers.
 * Every query goes through the signed-in user's CRM data scope (bouncer view permission).
 */
abstract class Toolkit
{
    /** @return Tool[] */
    abstract public function tools(): array;

    protected function user()
    {
        return auth()->guard('user')->user();
    }

    /** Owner ids the user may see, or null for everyone. */
    protected function userIds(): ?array
    {
        return bouncer()->getAuthorizedUserIds();
    }

    protected function scope(Builder $query, string $column = 'user_id'): Builder
    {
        if (($ids = $this->userIds()) !== null) {
            $query->whereIn($query->getModel()->qualifyColumn($column), $ids);
        }

        return $query;
    }

    protected function companies(): Builder
    {
        return $this->scope(app(OrganizationRepository::class)->getModel()->newQuery());
    }

    protected function contacts(): Builder
    {
        return $this->scope(app(PersonRepository::class)->getModel()->newQuery());
    }

    protected function deals(): Builder
    {
        return $this->scope(app(LeadRepository::class)->getModel()->newQuery());
    }

    protected function company(int $id)
    {
        return $this->companies()->findOrFail($id);
    }

    protected function contact(int $id)
    {
        return $this->contacts()->findOrFail($id);
    }

    protected function deal(int $id)
    {
        return $this->deals()->with(['stage', 'pipeline.stages', 'person.organization', 'user', 'source', 'tags'])->findOrFail($id);
    }

    /** Active team members the user can see and assign work to. */
    protected function teammates(): Builder
    {
        $query = UserProxy::modelClass()::query()->where('status', 1);
        if (($ids = $this->userIds()) !== null) {
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    protected function assignee(?int $id): ?int
    {
        if (! $id) {
            return null;
        }
        abort_unless($this->teammates()->whereKey($id)->exists(), 422, "User {$id} is not an active teammate you can assign to. Call list_team_members for valid ids.");

        return $id;
    }

    protected function like(string $term): string
    {
        return '%'.addcslashes(trim(mb_substr($term, 0, 200)), '%_\\').'%';
    }

    /** Paginates a query and maps its rows. */
    protected function paginate(Builder $query, array $args, array $sorts, callable $present, string $default = 'updated_at'): array
    {
        $perPage = (int) ($args['per_page'] ?? 25);
        $page = (int) ($args['page'] ?? 1);
        $column = $sorts[$args['sort'] ?? ''] ?? $sorts[$default] ?? $default;
        $total = (clone $query)->toBase()->getCountForPagination();
        $rows = $query->orderBy($column, ($args['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc')->orderByDesc($query->getModel()->qualifyColumn('id'))
            ->forPage($page, $perPage)->get();

        return [
            'data' => $rows->map($present)->values()->all(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'has_more' => $page * $perPage < $total,
            'next_page' => $page * $perPage < $total ? $page + 1 : null,
        ];
    }

    /** Field-level differences between two flat arrays. */
    protected function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            if ($this->normal($old) !== $this->normal($value)) {
                $changes[$key] = ['from' => $old, 'to' => $value];
            }
        }

        return $changes;
    }

    protected function normal(mixed $value): mixed
    {
        if (is_array($value)) {
            return json_encode($value);
        }
        if (is_numeric($value)) {
            return (string) (float) $value;
        }

        return $value === '' ? null : $value;
    }

    protected function changed(string $entity, int $id, string $action, array $changes, array $extra = []): array
    {
        return ['ok' => true, 'action' => $action, 'entity' => $entity, 'id' => $id] + $extra + ['changes' => $changes ?: (object) []];
    }

    protected function date(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return $value instanceof \DateTimeInterface ? Carbon::instance($value)->toIso8601String() : Carbon::parse($value)->toIso8601String();
    }

    protected function day(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }

    /* ---------- presentation ---------- */

    protected function presentCompany($organization, bool $full = false): array
    {
        $profile = DB::table('workspace_lead_profiles as p')->leftJoin('workspace_acquisition_sources as s', 's.id', '=', 'p.original_source_id')->where('p.organization_id', $organization->id)->first(['p.lifecycle', 'p.lead_score', 'p.domain', 'p.next_follow_up_at', 'p.last_contact_at', 's.code as source_code', 's.label as source']);
        $status = DB::table('workspace_organization_statuses as os')->join('workspace_lead_statuses as st', 'st.id', '=', 'os.lead_status_id')->where('os.organization_id', $organization->id)->first(['st.id', 'st.name']);

        $data = [
            'id' => $organization->id,
            'type' => 'company',
            'name' => $organization->name,
            'owner_id' => $organization->user_id,
            'owner' => $organization->user?->name,
            'status' => $status?->name,
            'status_id' => $status?->id,
            'tags' => DB::table('workspace_lead_labels')->where('organization_id', $organization->id)->orderBy('label')->pluck('label')->all(),
            'source' => $profile?->source,
            'lifecycle' => $profile?->lifecycle,
            'website' => $profile?->domain,
            'last_contact_at' => $this->date($profile?->last_contact_at),
            'next_follow_up_at' => $this->date($profile?->next_follow_up_at),
            'created_at' => $this->date($organization->created_at),
            'updated_at' => $this->date($organization->updated_at),
            'url' => route('admin.workspace.leads.view', $organization->id),
        ];

        if ($full) {
            $data['address'] = $organization->address;
            $data['lead_score'] = $profile?->lead_score;
            $data['custom_fields'] = $this->customValues('organizations', $organization->id);
        }

        return $data;
    }

    protected function presentContact($person, bool $full = false): array
    {
        $data = [
            'id' => $person->id,
            'type' => 'contact',
            'name' => $person->name,
            'job_title' => $person->job_title,
            'emails' => collect($person->emails ?? [])->pluck('value')->filter()->values()->all(),
            'phones' => collect($person->contact_numbers ?? [])->pluck('value')->filter()->values()->all(),
            'company_id' => $person->organization_id,
            'company' => $person->organization?->name,
            'owner_id' => $person->user_id,
            'owner' => $person->user?->name,
            'tags' => DB::table('person_tags')->join('tags', 'tags.id', '=', 'person_tags.tag_id')->where('person_id', $person->id)->orderBy('tags.name')->pluck('tags.name')->all(),
            'updated_at' => $this->date($person->updated_at),
            'url' => $person->organization_id ? route('admin.workspace.leads.view', $person->organization_id) : route('admin.contacts.persons.view', $person->id),
        ];

        if ($full) {
            $data['custom_fields'] = $this->customValues('persons', $person->id);
        }

        return $data;
    }

    protected function presentDeal($lead, bool $full = false): array
    {
        $data = [
            'id' => $lead->id,
            'type' => 'opportunity',
            'title' => $lead->title,
            'value' => (float) $lead->lead_value,
            'status' => in_array($lead->stage?->code, ['won', 'lost']) ? $lead->stage->code : 'open',
            'stage_id' => $lead->lead_pipeline_stage_id,
            'stage' => $lead->stage?->name,
            'pipeline_id' => $lead->lead_pipeline_id,
            'pipeline' => $lead->pipeline?->name,
            'contact_id' => $lead->person_id,
            'contact' => $lead->person?->name,
            'company_id' => $lead->person?->organization_id,
            'company' => $lead->person?->organization?->name,
            'owner_id' => $lead->user_id,
            'owner' => $lead->user?->name,
            'source' => $lead->source?->name,
            'expected_close_date' => $this->day($lead->expected_close_date),
            'closed_at' => $this->date($lead->closed_at),
            'lost_reason' => $lead->lost_reason,
            'tags' => $lead->relationLoaded('tags') ? $lead->tags->pluck('name')->values()->all() : $lead->tags()->pluck('name')->all(),
            'updated_at' => $this->date($lead->updated_at),
            'url' => route('admin.leads.view', $lead->id),
        ];

        if ($full) {
            $data['description'] = $lead->description;
            $data['custom_fields'] = $this->customValues('leads', $lead->id);
        }

        return $data;
    }

    protected function presentActivity($activity): array
    {
        $type = $activity->type === 'lunch' ? 'task' : $activity->type;

        return [
            'id' => $activity->id,
            'type' => $type,
            'title' => $activity->title,
            'notes' => $activity->comment ? Str::limit(trim(strip_tags($activity->comment)), 800) : null,
            'due_at' => $this->date($activity->schedule_from),
            'ends_at' => $this->date($activity->schedule_to),
            'done' => (bool) $activity->is_done,
            'overdue' => ! $activity->is_done && $activity->schedule_from && Carbon::parse($activity->schedule_from)->isPast(),
            'owner_id' => $activity->user_id,
            'owner' => $activity->user?->name,
            'created_at' => $this->date($activity->created_at),
        ];
    }

    /* ---------- tags ---------- */

    /** Applies tag changes to a company, contact or deal and returns the resulting tag list. */
    protected function applyTags(string $entity, int $id, ?array $set, array $add = [], array $remove = []): array
    {
        $clean = fn (array $tags) => collect($tags)->map(fn ($tag) => trim(mb_substr((string) $tag, 0, 60)))->filter()->unique(fn ($tag) => mb_strtolower($tag))->values();

        if ($entity === 'company') {
            $current = DB::table('workspace_lead_labels')->where('organization_id', $id)->pluck('label');
            $target = $set !== null ? $clean($set) : $clean($current->merge($add)->reject(fn ($tag) => in_array(mb_strtolower($tag), array_map('mb_strtolower', $remove))));
            abort_if($target->count() > 20, 422, 'A company can have at most 20 tags.');
            DB::table('workspace_lead_labels')->where('organization_id', $id)->delete();
            foreach ($target as $tag) {
                DB::table('workspace_lead_labels')->insert(['organization_id' => $id, 'label' => $tag]);
            }

            return $target->sort()->values()->all();
        }

        [$pivot, $column] = $entity === 'contact' ? ['person_tags', 'person_id'] : ['lead_tags', 'lead_id'];
        $current = DB::table($pivot)->join('tags', 'tags.id', '=', $pivot.'.tag_id')->where($column, $id)->pluck('tags.name');
        $target = $set !== null ? $clean($set) : $clean($current->merge($add)->reject(fn ($tag) => in_array(mb_strtolower($tag), array_map('mb_strtolower', $remove))));
        abort_if($target->count() > 30, 422, 'Use at most 30 tags.');
        $ids = $target->map(function ($name) {
            $existing = DB::table('tags')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');

            return $existing ?: DB::table('tags')->insertGetId(['name' => $name, 'color' => '#d2522b', 'user_id' => $this->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        DB::table($pivot)->where($column, $id)->delete();
        foreach ($ids as $tagId) {
            DB::table($pivot)->insert(['tag_id' => $tagId, $column => $id]);
        }

        return $target->sort()->values()->all();
    }

    protected function tagArgs(): array
    {
        return [
            'tags' => S::strings('Replace all tags with this list.', 30, 60),
            'add_tags' => S::strings('Tags to add.', 30, 60),
            'remove_tags' => S::strings('Tags to remove.', 30, 60),
        ];
    }

    protected function touchesTags(array $args): bool
    {
        return isset($args['tags']) || ! empty($args['add_tags']) || ! empty($args['remove_tags']);
    }

    /* ---------- custom fields ---------- */

    /** User-defined attributes for organizations, persons or leads. */
    protected function customAttributes(string $entityType)
    {
        return app(AttributeRepository::class)->getModel()->newQuery()->where('entity_type', $entityType)->where('is_user_defined', 1)->orderBy('sort_order')->get();
    }

    protected function customValues(string $entityType, int $id): array
    {
        $attributes = $this->customAttributes($entityType)->keyBy('id');
        if ($attributes->isEmpty()) {
            return [];
        }
        $values = [];
        foreach (DB::table('attribute_values')->where('entity_type', $entityType)->where('entity_id', $id)->whereIn('attribute_id', $attributes->keys())->get() as $row) {
            $attribute = $attributes[$row->attribute_id];
            $values[$attribute->code] = $row->text_value ?? $row->integer_value ?? $row->float_value ?? $row->date_value ?? $row->datetime_value ?? ($row->boolean_value === null ? null : (bool) $row->boolean_value) ?? $row->json_value;
        }

        return $values;
    }

    /** Saves custom field values after checking each code exists for the entity. */
    protected function saveCustom(string $entityType, int $id, array $values): array
    {
        if (! $values) {
            return [];
        }
        $attributes = $this->customAttributes($entityType)->keyBy('code');
        $unknown = array_diff(array_keys($values), $attributes->keys()->all());
        abort_if($unknown, 422, 'Unknown custom field(s): '.implode(', ', $unknown).'. Available: '.($attributes->keys()->implode(', ') ?: 'none').'. Call get_crm_schema for codes.');
        $before = $this->customValues($entityType, $id);
        foreach ($values as $code => $value) {
            if (in_array($attributes[$code]->type, ['multiselect', 'checkbox']) && is_string($value)) {
                $values[$code] = array_map('trim', explode(',', $value));
            }
        }
        app(AttributeValueRepository::class)->save(array_merge($values, ['entity_type' => $entityType, 'entity_id' => $id]), $attributes->only(array_keys($values))->values());

        return $this->diff(array_intersect_key($before, $values), array_intersect_key($this->customValues($entityType, $id), $values));
    }
}
