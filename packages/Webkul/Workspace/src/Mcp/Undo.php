<?php

namespace Webkul\Workspace\Mcp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Captures the rows a change touches so undo_ai_change can put them back.
 *
 * Parent rows (organizations, persons, leads, activities...) are restored with an
 * UPDATE, never deleted and re-inserted, because deleting them would cascade.
 * Child rows (tags, attribute values, statuses, profiles) are replaced.
 */
class Undo
{
    /**
     * @param  array  $update  table => where, rows restored by update
     * @param  array  $replace  table => where, rows deleted and re-inserted
     */
    public static function capture(array $update = [], array $replace = []): array
    {
        $steps = [];
        foreach ($update as $table => $where) {
            foreach (DB::table($table)->where($where)->get() as $row) {
                $steps[] = ['op' => 'update', 'table' => $table, 'where' => ['id' => $row->id], 'values' => (array) $row];
            }
        }
        foreach ($replace as $table => $where) {
            $steps[] = ['op' => 'replace', 'table' => $table, 'where' => $where, 'rows' => DB::table($table)->where($where)->get()->map(fn ($row) => (array) $row)->all()];
        }

        return ['steps' => $steps];
    }

    public static function created(string $table, int $id, string $label): array
    {
        return ['steps' => [['op' => 'delete', 'table' => $table, 'where' => ['id' => $id]]], 'label' => $label];
    }

    public static function apply(array $undo): array
    {
        $done = [];
        foreach ($undo['steps'] ?? [] as $step) {
            if ($step['op'] !== 'snapshot' && ! Schema::hasTable($step['table'])) {
                continue;
            }
            $columns = $step['op'] === 'snapshot' ? [] : array_flip(Schema::getColumnListing($step['table']));
            switch ($step['op']) {
                case 'update':
                    $values = array_intersect_key($step['values'], $columns);
                    unset($values['id']);
                    $done[] = $step['table'].' #'.$step['where']['id'].(DB::table($step['table'])->where($step['where'])->update($values) ? ' restored' : ' unchanged or missing');
                    break;
                case 'replace':
                    DB::table($step['table'])->where($step['where'])->delete();
                    foreach ($step['rows'] as $row) {
                        DB::table($step['table'])->insert(array_intersect_key($row, $columns));
                    }
                    $done[] = $step['table'].' reset to '.count($step['rows']).' row(s)';
                    break;
                case 'delete':
                    $done[] = $step['table'].' #'.($step['where']['id'] ?? '?').(DB::table($step['table'])->where($step['where'])->delete() ? ' removed' : ' already gone');
                    break;
                case 'snapshot':
                    foreach (Snapshot::restore($step['snapshot']) as $table => $count) {
                        $done[] = "{$table}: {$count} row(s) restored";
                    }
                    break;
            }
        }

        return $done;
    }

    /** Merges several captures into one undo, applied in reverse order of capture. */
    public static function combine(array ...$parts): array
    {
        $steps = [];
        foreach ($parts as $part) {
            $steps = array_merge($part['steps'] ?? [], $steps);
        }

        return ['steps' => $steps];
    }
}
