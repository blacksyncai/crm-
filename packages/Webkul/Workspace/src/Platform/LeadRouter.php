<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Models\Connection;

/**
 * Who gets a new lead from a lead source. By default the source's owner gets every lead. With round robin on,
 * new leads go to the chosen teammates in turn. Only active users take part, and the pointer is advanced under a
 * row lock so two leads arriving together never land on the same person by accident.
 */
class LeadRouter
{
    /** Every user a lead from this source may belong to: the source owner plus the round-robin team. */
    public function members(Connection $connection): array
    {
        $pool = $this->pool($connection);

        return array_values(array_unique(array_merge([(int) $connection->user_id], $pool)));
    }

    public function pool(Connection $connection): array
    {
        $config = $connection->data ?? [];
        if (($config['assign'] ?? 'owner') !== 'round_robin') {
            return [];
        }
        $ids = array_map('intval', (array) ($config['round_robin'] ?? []));

        return $ids ? DB::table('users')->whereIn('id', $ids)->where('status', 1)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    /** The owner for a brand-new lead from this source. */
    public function next(Connection $connection): int
    {
        $pool = $this->pool($connection);
        if (! $pool) {
            return (int) $connection->user_id;
        }

        return DB::transaction(function () use ($connection, $pool) {
            $row = DB::table('workspace_connections')->where('id', $connection->id)->lockForUpdate()->first(['data']);
            $data = json_decode($row->data ?? '[]', true) ?: [];
            $last = (int) ($data['rr_last'] ?? 0);
            $next = collect($pool)->first(fn ($id) => $id > $last) ?? $pool[0];
            $data['rr_last'] = $next;
            DB::table('workspace_connections')->where('id', $connection->id)->update(['data' => json_encode($data)]);
            $connection->data = $data;

            return $next;
        });
    }
}
