<?php

namespace Webkul\Workspace\Services;

use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\ConnectionRepository;

class Connections
{
    public function __construct(protected ConnectionRepository $repository) {}

    public function settings(string $provider): array
    {
        return $this->repository->getModel()->newQuery()->where('kind', 'settings')->where('provider', $provider)->first()?->credentials ?? [];
    }

    public function saveSettings(string $provider, array $values): Connection
    {
        $model = $this->repository->getModel()->newQuery()->firstOrNew(['kind' => 'settings', 'provider' => $provider, 'user_id' => null, 'address' => '']);
        $model->credentials = array_merge($model->credentials ?? [], array_filter($values, fn ($value) => $value !== null && $value !== ''));
        $model->save();

        return $model;
    }
}
