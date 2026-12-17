<?php

namespace Webkul\Workspace\Mcp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Raw row snapshots of a record and everything that cascades with it, so an
 * AI delete or merge can be restored with the same ids.
 */
class Snapshot
{
    /** Rows removed (by delete or cascade) along with a company. */
    public static function company(int $id): array
    {
        $tables = ['organizations' => ['id' => $id], 'attribute_values' => ['entity_type' => 'organizations', 'entity_id' => $id]];
        foreach (['workspace_organization_statuses', 'workspace_lead_labels', 'workspace_lead_profiles', 'workspace_communications', 'workspace_attribution_events', 'workspace_organization_activities', 'workspace_ai_briefs', 'workspace_records', 'workspace_customers', 'workspace_blacksync_fits', 'workspace_industry_assignments'] as $table) {
            $tables[$table] = ['organization_id' => $id];
        }

        return self::take($tables, ['persons' => ['organization_id', $id], 'workspace_external_events' => ['organization_id', $id]]);
    }

    public static function contact(int $id): array
    {
        $tables = ['persons' => ['id' => $id], 'attribute_values' => ['entity_type' => 'persons', 'entity_id' => $id]];
        foreach (['person_activities', 'activity_participants', 'person_tags', 'workspace_mail_people', 'workspace_campaign_enrollments'] as $table) {
            $tables[$table] = ['person_id' => $id];
        }

        return self::take($tables, ['emails' => ['person_id', $id]]);
    }

    public static function deal(int $id): array
    {
        $tables = ['leads' => ['id' => $id], 'attribute_values' => ['entity_type' => 'leads', 'entity_id' => $id]];
        foreach (['lead_activities', 'lead_tags', 'workspace_stage_history', 'workspace_opportunity_profiles', 'lead_products', 'lead_quotes'] as $table) {
            $tables[$table] = ['lead_id' => $id];
        }

        return self::take($tables, ['emails' => ['lead_id', $id]]);
    }

    /**
     * @param  array  $tables  table => where conditions for rows that will be deleted
     * @param  array  $links  table => [column, value] for rows whose column will be nulled
     */
    public static function take(array $tables, array $links = []): array
    {
        $rows = [];
        foreach ($tables as $table => $where) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $found = DB::table($table)->where($where)->get()->map(fn ($row) => (array) $row)->all();
            if ($found) {
                $rows[$table] = $found;
            }
        }
        $nulled = [];
        foreach ($links as $table => [$column, $value]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $ids = DB::table($table)->where($column, $value)->pluck('id')->all();
            if ($ids) {
                $nulled[] = ['table' => $table, 'column' => $column, 'value' => $value, 'ids' => $ids];
            }
        }

        return ['rows' => $rows, 'links' => $nulled];
    }

    /** Re-inserts snapshot rows that are missing and restores nulled links. */
    public static function restore(array $snapshot): array
    {
        $restored = [];
        // Parents first so child rows can reference them.
        $order = ['organizations', 'persons', 'leads', 'workspace_customers'];
        $tables = $snapshot['rows'] ?? [];
        uksort($tables, fn ($a, $b) => (array_search($a, $order) === false ? 99 : array_search($a, $order)) <=> (array_search($b, $order) === false ? 99 : array_search($b, $order)));

        foreach ($tables as $table => $rows) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $columns = Schema::getColumnListing($table);
            $count = 0;
            foreach ($rows as $row) {
                $row = array_intersect_key($row, array_flip($columns));
                $count += DB::table($table)->insertOrIgnore($row);
            }
            $restored[$table] = $count;
        }
        foreach ($snapshot['links'] ?? [] as $link) {
            if (Schema::hasTable($link['table'])) {
                DB::table($link['table'])->whereIn('id', $link['ids'])->whereNull($link['column'])->update([$link['column'] => $link['value']]);
            }
        }

        return $restored;
    }
}
