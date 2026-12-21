<?php

namespace Webkul\Workspace\RealEstate\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * HUD Fair Market Rents: the government's yearly rent benchmark by county, or by ZIP code in metro areas
 * that use Small Area FMRs. Free with a HUD User token. A benchmark for the area, not this property's rent.
 */
class HudFairMarketRent
{
    public const SIZES = [0 => 'Efficiency', 1 => 'One-Bedroom', 2 => 'Two-Bedroom', 3 => 'Three-Bedroom', 4 => 'Four-Bedroom'];

    public function configured(): bool
    {
        return Registry::configured('hud');
    }

    /** ['year' => 2026, 'area' => '…', 'zip' => '46204'|null, 'rents' => [0 => 1050, …], 'small_area' => bool] or null. */
    public function forArea(string $fips, ?string $zip): ?array
    {
        if (! preg_match('/^\d{5}$/', $fips)) {
            return null;
        }
        $data = Cache::remember('re:hud-fmr:'.$fips.':'.now()->year, now()->addDays(30), fn () => $this->fetch($fips));
        if (! $data) {
            return null;
        }
        $basic = $data['basicdata'] ?? null;
        $smallArea = is_array($basic) && array_is_list($basic);
        $row = $smallArea ? (collect($basic)->firstWhere('zip_code', $zip) ?? collect($basic)->firstWhere('zip_code', 'MSA level')) : $basic;
        if (! is_array($row)) {
            return null;
        }
        $rents = [];
        foreach (self::SIZES as $beds => $field) {
            if (isset($row[$field]) && is_numeric($row[$field])) {
                $rents[$beds] = (int) $row[$field];
            }
        }

        return $rents ? ['year' => (int) ($data['year'] ?? $row['year'] ?? now()->year), 'area' => $data['area_name'] ?? $data['metro_name'] ?? $data['county_name'] ?? null,
            'zip' => $smallArea && ($row['zip_code'] ?? null) !== 'MSA level' ? $row['zip_code'] : null, 'small_area' => $smallArea, 'rents' => $rents] : null;
    }

    private function fetch(string $fips): ?array
    {
        try {
            $response = Http::timeout(12)->retry(1, 400, throw: false)->withToken((string) Registry::key('hud'))->acceptJson()
                ->get('https://www.huduser.gov/hudapi/public/fmr/data/'.$fips.'99999');
        } catch (\Throwable) {
            throw new ProviderException('HUD did not respond. Try again in a minute.', 503);
        }
        if (in_array($response->status(), [401, 403], true)) {
            Registry::record('hud', 'fmr', 'unauthorized', 0);
            throw new ProviderException('HUD rejected the token. Check it in Real Estate → Data sources.', 401);
        }
        if (! $response->successful()) {
            Registry::record('hud', 'fmr', 'error', 0);

            return null;
        }
        Registry::record('hud', 'fmr', 'ok', 0);
        $data = $response->json('data');

        return is_array($data) ? $data : null;
    }
}
