<?php

namespace Webkul\Workspace\Services;

use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Tenancy\Tenancy;

class Connections
{
    public function __construct(protected ConnectionRepository $repository) {}

    public function settings(string $provider): array
    {
        $stored = $this->repository->getModel()->newQuery()->where('kind', 'settings')->where('provider', $provider)->first()?->credentials ?? [];

        // OAuth application credentials are platform configuration, not anyone's mailbox tokens.
        // A newly provisioned business can use the platform Google/Microsoft application.
        if (in_array($provider, ['google', 'microsoft'], true) && empty($stored['client_id']) && empty($stored['client_secret']) && ! app(Tenancy::class)->isMain()) {
            $platform = $this->repository->getModel()->newInstance()->setConnection(Tenancy::CENTRAL)->newQuery()->where('kind', 'settings')->where('provider', $provider)->whereNull('user_id')->first();
            $stored = array_intersect_key($platform?->credentials ?? [], array_flip(['client_id', 'client_secret']));
        }

        // Deployment variables (e.g. GOOGLE_CLIENT_ID) win over keys saved in the UI.
        return array_merge($stored, array_filter((array) config('workspace.mailboxes.'.$provider, []), fn ($value) => is_string($value) && $value !== ''));
    }

    public function saveSettings(string $provider, array $values): Connection
    {
        $model = $this->repository->getModel()->newQuery()->firstOrNew(['kind' => 'settings', 'provider' => $provider, 'user_id' => null, 'address' => '']);
        $model->credentials = array_merge($model->credentials ?? [], array_filter($values, fn ($value) => $value !== null && $value !== ''));
        $model->save();

        return $model;
    }
}
