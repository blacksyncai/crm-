<?php

namespace Webkul\Workspace\RealEstate\Providers;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Realtor.com listing data through HomeHarvest (the blacksyncai/lead-finder-re fork), run as a
 * Python bridge installed in the app image. Free: no key and no per-request bill. It knows
 * listings, estimates and assessor facts, not owners of record.
 */
class HomeHarvest implements PropertyProvider
{
    protected const PASS_ENV = ['HTTPS_PROXY', 'https_proxy', 'HTTP_PROXY', 'http_proxy', 'NO_PROXY', 'no_proxy', 'REQUESTS_CA_BUNDLE', 'SSL_CERT_FILE', 'CURL_CA_BUNDLE'];

    public const TYPES = ['for_sale' => 'For sale', 'foreclosure' => 'Foreclosures', 'stale' => 'Stale (90+ days on market)', 'pending' => 'Pending', 'sold' => 'Sold',
        'expired' => 'Expired & withdrawn', 'for_rent' => 'For rent'];

    public function key(): string
    {
        return 'homeharvest';
    }

    public function capabilities(): array
    {
        return Registry::PROVIDERS['homeharvest']['capabilities'];
    }

    public function configured(): bool
    {
        return is_file($this->python()) && is_file($this->bridge());
    }

    public function lookup(string $address): ?array
    {
        $row = $this->run(['mode' => 'address', 'address' => $address], 'address')[0] ?? null;

        return $row ? $this->normalise($row) : null;
    }

    public function valuation(array $property): ?array
    {
        return null;
    }

    public function listing(array $property): ?array
    {
        return null;
    }

    /**
     * Listings in a city, ZIP or address radius. Expired means Realtor.com off-market sale
     * listings whose MLS status is expired, withdrawn or cancelled.
     *
     * @return array<int, array> normalised records, each with 'estimate' and 'listing'
     */
    public function area(string $location, string $type, int $days, int $limit): array
    {
        throw_unless(isset(self::TYPES[$type]), ProviderException::class, 'Unknown listing type.', 422);
        $listingType = match ($type) {
            'expired' => 'off_market', 'foreclosure', 'stale' => 'for_sale', default => $type
        };
        $rows = $this->run(['mode' => 'area', 'location' => $location, 'listing_type' => $listingType, 'foreclosure' => $type === 'foreclosure',
            // Stale: everything still for sale that was listed in the last year, then only those 90+ days on market.
            'past_days' => $type === 'stale' ? 365 : $days, 'limit' => in_array($type, ['expired', 'stale'], true) ? min(300, $limit * 3) : $limit], 'area');

        if ($type === 'stale') {
            $rows = array_filter($rows, fn ($r) => (int) ($r['days_on_mls'] ?? 0) >= 90);
        }

        if ($type === 'expired') {
            $rows = array_filter($rows, fn ($r) => in_array(strtolower((string) ($r['mls_status'] ?? '')), ['expired', 'withdrawn', 'cancelled', 'canceled'], true)
                && (int) ($r['list_price'] ?? 0) >= 10000);
        }

        return array_slice(array_map(fn ($r) => $this->normalise($r), array_values($rows)), 0, $limit);
    }

    /**
     * Homes that sold near an address (Realtor.com, free): the comparable sales for an ARV.
     *
     * @return array<int, array> normalised records with sold price and date
     */
    public function comps(string $address, float $radius = 1.0, int $days = 180, int $limit = 20, array $types = []): array
    {
        $rows = $this->run(['mode' => 'comps', 'address' => $address, 'radius' => $radius, 'past_days' => $days, 'limit' => $limit] + ($types ? ['property_type' => array_values($types)] : []), $types ? 'land_comps' : 'comps');

        return array_values(array_filter(array_map(fn ($r) => $this->normalise($r) + ['sold_price' => $this->int($r['sold_price'] ?? null), 'sold_date' => $this->date($r['last_sold_date'] ?? null)], $rows),
            fn ($c) => $c['sold_price'] && $c['address_line']));
    }

    /** One Realtor.com record in the shape PropertyStore stores, plus its estimate and listing. */
    public function normalise(array $r): array
    {
        $events = [];
        foreach ((array) ($r['tax_history'] ?? []) as $item) {
            if (is_array($item) && isset($item['year'])) {
                $value = $item['assessment']['total'] ?? $item['market']['total'] ?? null;
                $events[] = ['kind' => 'assessment', 'event_date' => ((int) $item['year']).'-01-01', 'price' => $this->int($value), 'arms_length' => null, 'data' => ['tax' => $item['tax'] ?? null]];
            }
        }
        if ($r['last_sold_date'] ?? null) {
            $events[] = ['kind' => 'sale', 'event_date' => $this->date($r['last_sold_date']), 'price' => $this->int($r['last_sold_price'] ?? null), 'arms_length' => null, 'data' => []];
        }
        $baths = ($r['full_baths'] ?? null) !== null ? (float) $r['full_baths'] + 0.5 * (float) ($r['half_baths'] ?? 0) : null;
        $status = strtolower((string) ($r['status'] ?? ''));
        $mls = strtolower((string) ($r['mls_status'] ?? ''));

        return [
            'provider_id' => (string) ($r['property_id'] ?? ''), 'address_line' => (string) ($r['full_street_line'] ?? ''), 'unit' => $r['unit'] ?? null,
            'city' => $r['city'] ?? null, 'state' => $r['state'] ?? null, 'zip' => $r['zip_code'] ?? null, 'county' => $r['county'] ?? null, 'fips' => $r['fips_code'] ?? null,
            'lat' => $r['latitude'] ?? null, 'lng' => $r['longitude'] ?? null, 'property_type' => isset($r['style']) ? ucwords(strtolower(str_replace('_', ' ', $r['style']))) : null,
            'beds' => $r['beds'] ?? null, 'baths' => $baths, 'sqft' => $this->int($r['sqft'] ?? null), 'lot_sqft' => $this->int($r['lot_sqft'] ?? null), 'year_built' => $r['year_built'] ?? null,
            'last_sale_date' => $this->date($r['last_sold_date'] ?? null), 'last_sale_price' => $this->int($r['last_sold_price'] ?? $r['sold_price'] ?? null),
            'assessed_value' => $this->int($r['assessed_value'] ?? null), 'events' => $events,
            'estimate' => $this->int($r['estimated_value'] ?? null),
            // Listing photos (Realtor.com's CDN, https only) and the seller's own description.
            'photos' => $this->photos($r), 'description' => is_string($r['text'] ?? null) ? mb_substr(trim($r['text']), 0, 2000) : null,
            'listing' => [
                'status' => match (true) {
                    $mls === 'expired' => 'expired',
                    in_array($mls, ['withdrawn', 'cancelled', 'canceled'], true) => 'withdrawn',
                    $status === 'for_sale' => 'active',
                    $status === 'pending', $status === 'contingent' => 'pending',
                    $status === 'sold' => 'sold',
                    $status === 'off_market' => 'off_market',
                    $status === 'for_rent' => 'for_rent',
                    default => null,
                },
                'price' => $this->int($r['list_price'] ?? null), 'listed_at' => $this->date($r['list_date'] ?? null), 'days_on_market' => $r['days_on_mls'] ?? null,
                'url' => is_string($r['property_url'] ?? null) && str_starts_with($r['property_url'], 'https://www.realtor.com/') ? $r['property_url'] : null,
                'events' => [],
            ],
        ];
    }

    protected function run(array $request, string $kind): array
    {
        throw_unless($this->configured(), ProviderException::class, 'Realtor.com listings are not installed on this server.', 409);
        // Realtor.com answers the same question the same way for a while: keep it a few hours.
        $cacheKey = 'homeharvest:'.sha1(json_encode($request));
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        // Web servers often start children without the shell's proxy and certificate settings: pass those on.
        $env = array_filter(array_combine(self::PASS_ENV, array_map(fn ($name) => getenv($name) ?: null, self::PASS_ENV)));
        $process = new Process([$this->python(), '-I', $this->bridge()], null, $env, json_encode($request), $kind === 'area' ? 120 : 60);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            Registry::record('homeharvest', $kind, 'error');
            throw new ProviderException('Realtor.com took too long to answer. Try a smaller area or fewer days.', 504);
        }
        $answer = json_decode($process->getOutput(), true);
        if (! is_array($answer) || isset($answer['error']) || ! isset($answer['rows'])) {
            Registry::record('homeharvest', $kind, 'error');
            logger()->warning('HomeHarvest bridge failed', ['kind' => $kind, 'error' => mb_substr((string) ($answer['error'] ?? $process->getErrorOutput() ?: $process->getOutput()), 0, 400)]);
            $blocked = str_contains((string) ($answer['error'] ?? ''), '403') || str_contains((string) ($answer['error'] ?? ''), '429');
            throw new ProviderException($blocked ? 'Realtor.com is limiting requests from this server right now. Try again in a few minutes.' : 'Realtor.com listings could not be loaded. Try again shortly.', 502);
        }
        Registry::record('homeharvest', $kind, 'ok');
        Cache::put($cacheKey, $answer['rows'], now()->addHours(6));

        return $answer['rows'];
    }

    /** @return array<int, string> */
    protected function photos(array $r): array
    {
        $all = array_merge([$r['primary_photo'] ?? null], is_string($r['alt_photos'] ?? null) ? explode(',', $r['alt_photos']) : (array) ($r['alt_photos'] ?? []));
        $clean = array_filter(array_map(fn ($u) => is_string($u) ? trim($u) : null, $all), fn ($u) => $u && preg_match('#^https://[a-z0-9.-]+\.rdcpix\.com/#i', $u));

        return array_slice(array_values(array_unique($clean)), 0, 16);
    }

    protected function python(): string
    {
        return (string) config('workspace.real_estate.homeharvest.python');
    }

    protected function bridge(): string
    {
        return base_path('docker/homeharvest/bridge.py');
    }

    protected function int($value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    protected function date($value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }
}
