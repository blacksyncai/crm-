<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Email\Models\EmailProxy;

/** One scope-aware read model, shared by overview, filters, detail and bulk editing. */
class IndustryExplorer
{
    public function groups(?array $ownerIds): Collection
    {
        $companies = DB::table('organizations')->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->get()->keyBy('id');
        $people = DB::table('persons')->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->where(fn ($q) => $q->whereNull('organization_id')->orWhereIn('organization_id', $companies->keys()))->get()->keyBy('id');
        $deals = DB::table('leads')->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->where(fn ($q) => $q->whereNull('person_id')->orWhereIn('person_id', $people->keys()))->get();
        $assignments = DB::table('workspace_industry_assignments')->get()->keyBy(fn ($row) => $row->entity_type.':'.$row->entity_id);
        $statuses = DB::table('workspace_organization_statuses')->join('workspace_lead_statuses', 'workspace_lead_statuses.id', '=', 'lead_status_id')->get()->keyBy('organization_id');
        $labels = DB::table('workspace_lead_labels')->whereIn('organization_id', $companies->keys())->get()->groupBy('organization_id');
        $stages = DB::table('lead_pipeline_stages')->get()->keyBy('id');
        $owners = DB::table('users')->pluck('name', 'id');
        $groups = collect();
        $personGroups = [];
        $dealGroups = [];
        $add = function ($type, $row) use (&$groups, $assignments, $owners, $statuses, $labels) {
            $key = $type.':'.$row->id;
            $assignment = $assignments->get($key);
            $status = $type === 'organization' ? $statuses->get($row->id) : null;
            $groups[$key] = ['key' => $key, 'type' => $type, 'id' => $row->id, 'name' => $row->name ?? $row->title, 'owner_id' => $row->user_id, 'owner' => $owners[$row->user_id] ?? 'Unassigned', 'industry_id' => $assignment?->industry_id, 'method' => $assignment?->method ?? 'pending', 'evidence' => json_decode($assignment?->evidence ?? '[]', true), 'status_id' => $status?->lead_status_id, 'status' => $status?->name ?? '', 'tags' => $type === 'organization' ? collect($labels->get($row->id, []))->pluck('label')->all() : [], 'contacts' => [], 'opportunities' => [], 'last_contact' => null, 'overdue' => []];

            return $key;
        };
        foreach ($companies as $company) {
            $add('organization', $company);
        }
        foreach ($people as $person) {
            $key = $person->organization_id ? 'organization:'.$person->organization_id : $add('person', $person);
            $personGroups[$person->id] = $key;
            $group = $groups[$key];
            $group['contacts'][] = ['id' => $person->id, 'name' => $person->name, 'email' => Presenter::first(json_decode($person->emails ?? '[]', true)), 'phone' => Presenter::first(json_decode($person->contact_numbers ?? '[]', true))];
            $groups[$key] = $group;
        }
        foreach ($deals as $deal) {
            $key = $deal->person_id ? $personGroups[$deal->person_id] : $add('lead', $deal);
            $dealGroups[$deal->id] = $key;
            $group = $groups[$key];
            $stage = $stages->get($deal->lead_pipeline_stage_id);
            $group['opportunities'][] = ['id' => $deal->id, 'title' => $deal->title, 'value' => (float) $deal->lead_value, 'stage_id' => $stage?->id, 'stage' => $stage?->name ?? '', 'code' => $stage?->code ?? '', 'source_id' => $deal->lead_source_id, 'status' => $deal->status];
            $groups[$key] = $group;
        }
        // Read each activity once, then associate through all three existing link types.
        $links = [];
        foreach (DB::table('workspace_organization_activities')->whereIn('organization_id', $companies->keys())->get() as $link) {
            $links[$link->activity_id][] = 'organization:'.$link->organization_id;
        }
        foreach (DB::table('person_activities')->whereIn('person_id', array_keys($personGroups))->get() as $link) {
            $links[$link->activity_id][] = $personGroups[$link->person_id];
        }
        foreach (DB::table('lead_activities')->whereIn('lead_id', array_keys($dealGroups))->get() as $link) {
            $links[$link->activity_id][] = $dealGroups[$link->lead_id];
        }
        foreach (DB::table('activities')->whereIn('id', array_keys($links))->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->get() as $activity) {
            foreach (array_unique($links[$activity->id]) as $key) {
                $group = $groups[$key];
                if (! $activity->is_done && ! in_array($activity->type, ['note', 'system']) && $activity->schedule_from && $activity->schedule_from < now()->toDateTimeString()) {
                    $group['overdue'][$activity->id] = true;
                }
                if ($activity->is_done && in_array($activity->type, ['call', 'meeting', 'lunch'])) {
                    $group['last_contact'] = max($group['last_contact'] ?? '', $activity->schedule_from ?? $activity->updated_at ?? $activity->created_at);
                }
                $groups[$key] = $group;
            }
        }
        foreach (DB::table('workspace_communications')->whereIn('organization_id', $companies->keys())->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->whereIn('status', ['sent', 'delivered', 'received', 'completed', 'answered'])->get(['organization_id', 'created_at']) as $message) {
            $key = 'organization:'.$message->organization_id;
            $group = $groups[$key];
            $group['last_contact'] = max($group['last_contact'] ?? '', $message->created_at);
            $groups[$key] = $group;
        }
        // Respect the personal mailbox privacy scope already defined on EmailProxy.
        foreach (EmailProxy::modelClass()::query()->where(fn ($q) => $q->whereNull('folders')->orWhere(fn ($q) => $q->whereJsonDoesntContain('folders', 'draft')->whereJsonDoesntContain('folders', 'outbox')))->where(fn ($q) => $q->whereIn('person_id', array_keys($personGroups))->orWhereIn('lead_id', array_keys($dealGroups)))->get(['person_id', 'lead_id', 'created_at']) as $email) {
            $key = $personGroups[$email->person_id] ?? $dealGroups[$email->lead_id] ?? null;
            if ($key) {
                $group = $groups[$key];
                $group['last_contact'] = max($group['last_contact'] ?? '', (string) $email->created_at);
                $groups[$key] = $group;
            }
        }

        return $groups;
    }

    public function filter(Collection $groups, array $filters): Collection
    {
        return $groups->filter(function ($group) use ($filters) {
            if (! empty($filters['q']) && ! str_contains(mb_strtolower($group['name'].' '.implode(' ', array_column($group['contacts'], 'name'))), mb_strtolower($filters['q']))) {
                return false;
            }
            if (! empty($filters['status']) && (string) $group['status_id'] !== (string) $filters['status']) {
                return false;
            }
            if (! empty($filters['tag']) && ! in_array($filters['tag'], $group['tags'], true)) {
                return false;
            }
            if (! empty($filters['owner']) && (string) $group['owner_id'] !== (string) $filters['owner']) {
                return false;
            }
            if ((! empty($filters['stage']) || ! empty($filters['source'])) && ! collect($group['opportunities'])->contains(fn ($deal) => (empty($filters['stage']) || (string) $deal['stage_id'] === (string) $filters['stage']) && (empty($filters['source']) || (string) $deal['source_id'] === (string) $filters['source']))) {
                return false;
            }
            if (! empty($filters['last_from']) && (! $group['last_contact'] || substr($group['last_contact'], 0, 10) < $filters['last_from'])) {
                return false;
            }
            if (! empty($filters['last_to']) && (! $group['last_contact'] || substr($group['last_contact'], 0, 10) > $filters['last_to'])) {
                return false;
            }
            if (($filters['never_contacted'] ?? false) && $group['last_contact']) {
                return false;
            }
            if (! empty($filters['missing'])) {
                $hasEmail = collect($group['contacts'])->contains(fn ($p) => (bool) $p['email']);
                $hasPhone = collect($group['contacts'])->contains(fn ($p) => (bool) $p['phone']);
                if ($filters['missing'] === 'email' && $hasEmail) {
                    return false;
                }
                if ($filters['missing'] === 'phone' && $hasPhone) {
                    return false;
                }
                if ($filters['missing'] === 'any' && $hasEmail && $hasPhone) {
                    return false;
                }
                if ($filters['missing'] === 'contact' && count($group['contacts'])) {
                    return false;
                }
            }

            return true;
        });
    }

    public function metrics(Collection $groups): array
    {
        $companies = $groups->where('type', 'organization');
        $deals = $groups->flatMap(fn ($group) => $group['opportunities']);
        $counts = ['new' => 0, 'contacted' => 0, 'discovery' => 0, 'demo' => 0, 'active' => 0, 'customers' => 0, 'lost' => 0];
        $overdue = [];
        foreach ($groups as $group) {
            $overdue += $group['overdue'];
            if ($group['type'] !== 'organization') {
                continue;
            }
            $text = trim(mb_strtolower($group['status'].' '.implode(' ', array_column($group['opportunities'], 'stage'))));
            $codes = array_column($group['opportunities'], 'code');
            $customer = in_array('won', $codes) || preg_match('/customer|closed won/', $text);
            if ($customer) {
                $counts['customers']++;
            }
            if (in_array('lost', $codes) || preg_match('/lost|nurture|not interested|bad fit|canceled|cancelled/', $text)) {
                $counts['lost']++;
            }
            if (preg_match('/discovery|disco(?:very)? call/', $text)) {
                $counts['discovery']++;
            }
            if (preg_match('/demo.*sent|sent.*demo/', $text)) {
                $counts['demo']++;
            }
            if ($group['last_contact'] || preg_match('/contacted|email sent|sms sent/', $text)) {
                $counts['contacted']++;
            }

            if (! $group['last_contact'] && ! $customer && (! $text || preg_match('/new|potential|prospect/', $text)) && ! preg_match('/contacted|lost|nurture/', $text)) {
                $counts['new']++;
            }
        }
        $counts['active'] = $deals->whereNotIn('code', ['won', 'lost'])->count();
        $won = $deals->where('code', 'won')->count();
        $lost = $deals->where('code', 'lost')->count();

        return $counts + ['leads' => $companies->count(), 'contacts' => $groups->sum(fn ($g) => count($g['contacts'])), 'opportunities' => $deals->count(), 'pipeline_value' => $deals->whereNotIn('code', ['won', 'lost'])->sum('value'), 'conversion' => $companies->count() ? round(100 * $counts['customers'] / $companies->count(), 1) : null, 'win_rate' => $won + $lost ? round(100 * $won / ($won + $lost), 1) : null, 'overdue' => count($overdue)];
    }
}
