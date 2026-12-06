<?php

namespace Webkul\Workspace\Repositories;

use Illuminate\Support\Facades\DB;
use Webkul\Core\Eloquent\Repository;

class LeadStatusRepository extends Repository
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return 'Webkul\Workspace\Contracts\LeadStatus';
    }

    /**
     * All statuses in display order.
     */
    public function ordered()
    {
        return $this->getModel()->newQuery()->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Assign a status to organizations, or clear it when the status is null.
     */
    public function assign(array $organizationIds, ?int $statusId): void
    {
        $organizationIds = array_values(array_unique(array_map('intval', $organizationIds)));

        if (empty($organizationIds)) {
            return;
        }

        DB::table('workspace_organization_statuses')
            ->whereIn('organization_id', $organizationIds)
            ->delete();

        if (! $statusId) {
            return;
        }

        $now = now();

        DB::table('workspace_organization_statuses')->insert(array_map(fn ($id) => [
            'organization_id' => $id,
            'lead_status_id' => $statusId,
            'created_at' => $now,
            'updated_at' => $now,
        ], $organizationIds));
    }

    /**
     * Status id keyed by organization id.
     */
    public function statusMap(array $organizationIds): array
    {
        if (empty($organizationIds)) {
            return [];
        }

        return DB::table('workspace_organization_statuses')
            ->whereIn('organization_id', $organizationIds)
            ->pluck('lead_status_id', 'organization_id')
            ->all();
    }
}
