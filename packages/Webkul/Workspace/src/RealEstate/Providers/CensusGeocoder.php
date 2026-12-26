<?php

namespace Webkul\Workspace\RealEstate\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * US Census Bureau geocoder: free, no key, public domain. Turns an address into a map point with its
 * county, and a point into its county. It knows addresses, not property facts or owners.
 */
class CensusGeocoder
{
    private const BASE = 'https://geocoding.geo.census.gov/geocoder/geographies/';

    private const PARAMS = ['benchmark' => 'Public_AR_Current', 'vintage' => 'Current_Current', 'layers' => 'Counties', 'format' => 'json'];

    public function lookup(string $address): ?array
    {
        $match = $this->get('onelineaddress', ['address' => $address])['result']['addressMatches'][0] ?? null;
        if (! $match || empty($match['coordinates'])) {
            return null;
        }
        $parts = array_map('trim', explode(',', (string) ($match['matchedAddress'] ?? '')));
        $components = $match['addressComponents'] ?? [];
        $county = $match['geographies']['Counties'][0] ?? null;

        return [
            'provider_id' => 'census:'.md5(strtoupper((string) $match['matchedAddress'])),
            'address_line' => $this->title($parts[0] ?? ''),
            'city' => $this->title($components['city'] ?? ($parts[1] ?? '')) ?: null,
            'state' => strtoupper((string) ($components['state'] ?? ($parts[2] ?? ''))) ?: null,
            'zip' => $components['zip'] ?? ($parts[3] ?? null),
            'county' => $county['NAME'] ?? null,
            'fips' => $county ? ($county['STATE'] ?? '').($county['COUNTY'] ?? '') : null,
            'lat' => round((float) $match['coordinates']['y'], 7),
            'lng' => round((float) $match['coordinates']['x'], 7),
        ];
    }

    /** County for a point, cached: ['fips' => '18097', 'name' => 'Marion County'] or null. */
    public function county(float $lat, float $lng): ?array
    {
        return Cache::remember('re:census-county:'.round($lat, 4).','.round($lng, 4), now()->addDays(90), function () use ($lat, $lng) {
            $county = $this->get('coordinates', ['x' => $lng, 'y' => $lat])['result']['geographies']['Counties'][0] ?? null;

            return $county ? ['fips' => ($county['STATE'] ?? '').($county['COUNTY'] ?? ''), 'name' => $county['NAME'] ?? null] : null;
        });
    }

    /**
     * Many addresses in one request (the Census batch service takes up to 10,000, free). Returns map points by the
     * caller's own keys; addresses the Census can't place are left out.
     *
     * @param  array<int|string, array{street: string, city: ?string, state: ?string, zip: ?string}>  $addresses
     * @return array<int|string, array{lat: float, lng: float}>
     */
    public function batch(array $addresses): array
    {
        if (! $addresses) {
            return [];
        }
        $csv = '';
        foreach (array_slice($addresses, 0, 10000, true) as $key => $a) {
            $csv .= implode(',', array_map(fn ($v) => '"'.str_replace('"', '', (string) $v).'"', [$key, $a['street'], $a['city'] ?? '', $a['state'] ?? '', $a['zip'] ?? '']))."\n";
        }
        try {
            $response = Http::timeout(300)->asMultipart()->attach('addressFile', $csv, 'addresses.csv')
                ->post('https://geocoding.geo.census.gov/geocoder/locations/addressbatch', ['benchmark' => 'Public_AR_Current']);
        } catch (\Throwable) {
            throw new ProviderException('The Census address service did not respond. Try again in a minute.', 503);
        }
        if (! $response->successful()) {
            throw new ProviderException('The Census address service is unavailable right now (HTTP '.$response->status().').', 503);
        }
        Registry::record('census', 'batch', 'ok', 0);
        $points = [];
        foreach (preg_split('/\r?\n/', trim($response->body())) as $line) {
            $cols = str_getcsv($line);
            // id, input, Match/No_Match/Tie, Exact/Non_Exact, matched address, "lng,lat", tiger id, side
            if (($cols[2] ?? '') !== 'Match' || empty($cols[5]) || ! str_contains($cols[5], ',')) {
                continue;
            }
            [$lng, $lat] = array_map('floatval', explode(',', $cols[5]));
            if ($lat && $lng) {
                $points[$cols[0]] = ['lat' => round($lat, 7), 'lng' => round($lng, 7)];
            }
        }

        return $points;
    }

    private function get(string $path, array $query): array
    {
        try {
            $response = Http::timeout(12)->retry(1, 400, throw: false)->acceptJson()->get(self::BASE.$path, $query + self::PARAMS);
        } catch (\Throwable) {
            throw new ProviderException('The Census address service did not respond. Try again in a minute.', 503);
        }
        if (! $response->successful()) {
            throw new ProviderException('The Census address service is unavailable right now (HTTP '.$response->status().').', 503);
        }
        Registry::record('census', $path, 'ok', 0);

        return $response->json() ?: [];
    }

    private function title(string $value): string
    {
        return preg_replace_callback('/\b(Nw|Ne|Sw|Se|Us|Po)\b/', fn ($m) => strtoupper($m[1]), ucwords(strtolower(trim($value))));
    }
}
