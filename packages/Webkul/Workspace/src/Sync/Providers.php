<?php

namespace Webkul\Workspace\Sync;

use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Sync\Providers\CloseProvider;
use Webkul\Workspace\Sync\Providers\HubSpotProvider;
use Webkul\Workspace\Sync\Providers\PipedriveProvider;

/**
 * The CRMs records can be synced from.
 */
class Providers
{
    /**
     * Provider classes keyed by provider key.
     *
     * @var array<string, class-string<Provider>>
     */
    protected static array $providers = [
        'close' => CloseProvider::class,
        'hubspot' => HubSpotProvider::class,
        'pipedrive' => PipedriveProvider::class,
    ];

    /**
     * Every provider class, keyed by key.
     *
     * @return array<string, class-string<Provider>>
     */
    public static function all(): array
    {
        return static::$providers;
    }

    /**
     * Register another provider.
     */
    public static function register(string $class): void
    {
        static::$providers[$class::key()] = $class;
    }

    /**
     * Whether a key names a provider.
     */
    public static function has(string $key): bool
    {
        return isset(static::$providers[$key]);
    }

    /**
     * The provider class for a key.
     *
     * @return class-string<Provider>
     */
    public static function get(string $key): string
    {
        return static::$providers[$key] ?? throw new SyncException("Unknown provider [{$key}].");
    }

    /**
     * A provider instance for credentials.
     */
    public static function make(string $key, array $credentials): Provider
    {
        $class = static::get($key);

        return app()->makeWith($class, ['credentials' => $credentials]);
    }

    /**
     * A provider instance for an integration.
     */
    public static function for(Integration $integration): Provider
    {
        return static::make($integration->provider, $integration->credentials ?? []);
    }
}
