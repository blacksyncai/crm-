<?php

namespace Webkul\Workspace\Platform;

use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Models\Connection;

class ConnectionAccess
{
    public function assertActive(Connection $connection, string $permission = 'workspace'): void
    {
        $owner = UserProxy::modelClass()::query()->with('role')->find($connection->user_id);
        $role = $owner?->role;
        if (! $owner || ! $owner->status || ! $role || (($role->permission_type ?? '') !== 'all' && ! in_array($permission, $role->permissions ?? [], true)) || ! ($connection->data['enabled'] ?? true) || $connection->status === 'disconnected') {
            throw new \RuntimeException('Connection disabled or owner authorization revoked.');
        }
    }
}
