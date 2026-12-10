<?php

namespace Webkul\Workspace\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Core\Eloquent\Repository;

class IndustryRepository extends Repository
{
    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\Industry';
    }

    public function named(string $name)
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        return $this->getModel()->newQuery()->firstOrCreate(['normalized_name' => Str::lower($name)], ['name' => $name]);
    }

    public function assignmentMap()
    {
        return DB::table('workspace_industry_assignments as a')->leftJoin('workspace_industries as i', 'i.id', '=', 'a.industry_id')->select('a.entity_type', 'a.entity_id', 'i.id', 'i.name')->get()->keyBy(fn ($row) => $row->entity_type.':'.$row->entity_id);
    }

    public function filterRelated($query, string $type, $industry): void
    {
        if (! $industry) {
            return;
        }
        $related = DB::table($type === 'person' ? 'persons as p' : 'leads as l');
        if ($type === 'lead') {
            $related->leftJoin('persons as p', 'p.id', '=', 'l.person_id');
        }
        $related->leftJoin('workspace_industry_assignments as a', function ($join) use ($type) {
            $join->whereRaw("((p.organization_id IS NOT NULL AND a.entity_type = 'organization' AND a.entity_id = p.organization_id) OR (p.organization_id IS NULL AND p.id IS NOT NULL AND a.entity_type = 'person' AND a.entity_id = p.id)".($type === 'lead' ? " OR (l.person_id IS NULL AND a.entity_type = 'lead' AND a.entity_id = l.id)" : '').')');
        });
        if ($industry === 'unclassified') {
            $related->whereNull('a.industry_id');
        } else {
            $related->where('a.industry_id', (int) $industry);
        }
        $query->whereIn($type === 'person' ? 'persons.id' : 'leads.id', $related->select($type === 'person' ? 'p.id' : 'l.id'));
    }

    public function companyMap(array $ids)
    {
        return DB::table('workspace_industry_assignments as a')->leftJoin('workspace_industries as i', 'i.id', '=', 'a.industry_id')->where('a.entity_type', 'organization')->whereIn('a.entity_id', $ids)->select('a.entity_id', 'i.id', 'i.name')->get()->keyBy('entity_id');
    }

    public function filterCompanies($query, $industry, string $column = 'organizations.id'): void
    {
        if (! $industry) {
            return;
        }
        $assigned = DB::table('workspace_industry_assignments')->where('entity_type', 'organization')->whereNotNull('industry_id');
        if ($industry === 'unclassified') {
            $query->whereNotIn($column, $assigned->select('entity_id'));
        } else {
            $query->whereIn($column, $assigned->where('industry_id', (int) $industry)->select('entity_id'));
        }
    }

    public function assign(string $type, int $id, ?int $industryId, string $method, array $evidence, ?int $userId = null): void
    {
        DB::table('workspace_industry_assignments')->updateOrInsert(['entity_type' => $type, 'entity_id' => $id], [
            'industry_id' => $industryId, 'method' => $method, 'evidence' => json_encode($evidence), 'assigned_by' => $userId, 'updated_at' => now(),
        ]);
    }
}
