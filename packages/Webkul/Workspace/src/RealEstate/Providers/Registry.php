<?php

namespace Webkul\Workspace\RealEstate\Providers;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Models\Connection;

/**
 * Real Estate providers, what each supplies, and their keys. Keys live encrypted in workspace_connections
 * (kind re_provider), falling back to environment variables. Server-side keys are never sent to the browser;
 * map keys are browser keys by design and must be restricted to this domain at the provider.
 */
class Registry
{
    public const KIND = 're_provider';

    public const PROVIDERS = [
        'rentcast' => [
            'name' => 'RentCast', 'env' => 'RENTCAST_API_KEY', 'side' => 'server', 'default_limit' => 50,
            'capabilities' => ['facts', 'ownership', 'sale_history', 'tax_assessments', 'valuation', 'rent', 'comps_listings', 'listings'],
            'about' => 'Property facts, owner of record, sale history, value and rent estimates, comparable listings and sale listings. One request per lookup.',
            'docs' => 'https://developers.rentcast.io/reference/introduction', 'signup' => 'https://app.rentcast.io/app/api',
        ],
        'homeharvest' => [
            'name' => 'Realtor.com listings', 'env' => null, 'side' => 'server', 'keyless' => true,
            'capabilities' => ['facts', 'valuation', 'listings', 'sale_history', 'tax_assessments', 'area_search'],
            'about' => 'Built in and free, through HomeHarvest. Looks up any address for its value estimate, beds, baths, size, listing status, sale and tax history, and pulls for-sale, pending, sold and expired listings by city or ZIP. No owner of record.',
            'docs' => 'https://github.com/blacksyncai/lead-finder-re', 'signup' => null,
        ],
        'census' => [
            'name' => 'US Census address lookup', 'env' => null, 'side' => 'server', 'keyless' => true,
            'capabilities' => ['geocoding', 'county'],
            'about' => 'Built in and free. Puts any US address on the map with its county, without using RentCast lookups. Addresses only: no owner or property facts.',
            'docs' => 'https://geocoding.geo.census.gov/geocoder/', 'signup' => null,
        ],
        'hud' => [
            'name' => 'HUD Fair Market Rents', 'env' => 'HUD_API_TOKEN', 'side' => 'server',
            'capabilities' => ['rent_benchmark'],
            'about' => 'Free. The government rent benchmark by bedroom count for each property\'s county, or ZIP code in metros with Small Area rents. Create a free HUD User account, then an access token.',
            'docs' => 'https://www.huduser.gov/portal/dataset/fmr-api.html', 'signup' => 'https://www.huduser.gov/hudapi/public/register',
        ],
        'maptiler' => [
            'name' => 'MapTiler', 'env' => 'MAPTILER_KEY', 'side' => 'browser',
            'capabilities' => ['basemap', 'satellite', 'terrain', 'buildings_3d', 'geocoding'],
            'about' => 'Optional. Aerial imagery, terrain and MapTiler street styles. Without it the map uses free OpenFreeMap streets. Restrict the key to crm.blacksync.ai.',
            'docs' => 'https://docs.maptiler.com/cloud/api/', 'signup' => 'https://cloud.maptiler.com/account/keys/',
        ],
        'google_3d' => [
            'name' => 'Google Photorealistic 3D Tiles', 'env' => 'GOOGLE_MAP_TILES_KEY', 'side' => 'browser',
            'capabilities' => ['photorealistic_3d'],
            'about' => 'Real photorealistic 3D cities in the 3D view (shown with Google attribution, not cached). Enable the Map Tiles API and restrict the key to crm.blacksync.ai.',
            'docs' => 'https://developers.google.com/maps/documentation/tile/3d-tiles', 'signup' => 'https://console.cloud.google.com/google/maps-apis/api-list',
        ],
        'regrid' => [
            'name' => 'Regrid parcels', 'env' => 'REGRID_TOKEN', 'side' => 'server', 'planned' => true,
            'capabilities' => ['parcels', 'apn', 'zoning', 'area_search'],
            'about' => 'Parcel boundaries and APNs. Adapter not built yet: send a token and plan details to enable.',
            'docs' => 'https://regrid.com/api', 'signup' => 'https://regrid.com/api',
        ],
    ];

    public static function connection(string $provider): ?Connection
    {
        return Connection::query()->where('kind', self::KIND)->where('provider', $provider)->first();
    }

    public static function key(string $provider): ?string
    {
        $key = self::connection($provider)?->credentials['api_key'] ?? null;

        return $key ?: (config('workspace.real_estate.keys.'.$provider) ?: null);
    }

    public static function configured(string $provider): bool
    {
        if ($provider === 'homeharvest') {
            return app(HomeHarvest::class)->configured();
        }
        if (! empty(self::PROVIDERS[$provider]['keyless'])) {
            return true;
        }

        return empty(self::PROVIDERS[$provider]['planned']) && (bool) self::key($provider);
    }

    public static function monthlyLimit(string $provider): int
    {
        return (int) (self::connection($provider)?->data['monthly_limit'] ?? self::PROVIDERS[$provider]['default_limit'] ?? 0);
    }

    public static function usedThisMonth(string $provider): int
    {
        return (int) DB::table('re_provider_usage')->where('provider', $provider)->where('status', '!=', 'blocked')->where('created_at', '>=', now()->startOfMonth())->sum('units');
    }

    public static function record(string $provider, string $endpoint, string $status, int $units = 1): void
    {
        DB::table('re_provider_usage')->insert(['provider' => $provider, 'endpoint' => $endpoint, 'units' => $units, 'status' => $status, 'user_id' => auth()->guard('user')->id(), 'created_at' => now()]);
    }

    /** Status for settings and the Explore page. Never includes a key. */
    public static function status(): array
    {
        $out = [];
        foreach (self::PROVIDERS as $key => $provider) {
            $source = self::connection($key)?->credentials['api_key'] ?? null ? 'settings' : (config('workspace.real_estate.keys.'.$key) ? 'environment' : null);
            $out[$key] = ['key' => $key, 'configured' => self::configured($key), 'key_source' => $source, 'monthly_limit' => isset($provider['default_limit']) ? self::monthlyLimit($key) : null,
                'used_this_month' => isset($provider['default_limit']) ? self::usedThisMonth($key) : null] + $provider;
        }

        return $out;
    }

    /** Keys the map needs in the browser: only the browser-side providers. */
    public static function browserKeys(): array
    {
        return ['maptiler' => self::configured('maptiler') ? self::key('maptiler') : null, 'google_3d' => self::configured('google_3d') ? self::key('google_3d') : null];
    }
}
