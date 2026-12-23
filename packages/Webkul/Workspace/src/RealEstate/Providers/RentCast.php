<?php

namespace Webkul\Workspace\RealEstate\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * RentCast adapter (https://developers.rentcast.io). Called only on an explicit user action, never while panning the
 * map, and blocked once the workspace's monthly request limit is reached. Field mapping tolerates missing fields:
 * anything RentCast does not return stays null (unknown), never zero.
 */
class RentCast implements PropertyProvider
{
    public const BASE = 'https://api.rentcast.io/v1/';

    public function key(): string
    {
        return 'rentcast';
    }

    public function capabilities(): array
    {
        return Registry::PROVIDERS['rentcast']['capabilities'];
    }

    public function configured(): bool
    {
        return Registry::configured('rentcast');
    }

    public function lookup(string $address): ?array
    {
        $rows = $this->get('properties', ['address' => $address, 'limit' => 1]);
        $row = is_array($rows) && array_is_list($rows) ? ($rows[0] ?? null) : $rows;

        return $row ? $this->normalise($row) : null;
    }

    public function valuation(array $property): ?array
    {
        $avm = $this->get('avm/value', ['address' => $property['full_address'], 'compCount' => 10]);
        if (! $avm) {
            return null;
        }

        return [
            'value' => $this->int($avm['price'] ?? null), 'low' => $this->int($avm['priceRangeLow'] ?? null), 'high' => $this->int($avm['priceRangeHigh'] ?? null),
            // RentCast comparables are listings: their prices are asking prices, not recorded sale prices.
            'comps' => array_values(array_filter(array_map(fn ($c) => [
                'basis' => 'listing', 'address' => $c['formattedAddress'] ?? null, 'lat' => $c['latitude'] ?? null, 'lng' => $c['longitude'] ?? null,
                'beds' => $c['bedrooms'] ?? null, 'baths' => $c['bathrooms'] ?? null, 'sqft' => $this->int($c['squareFootage'] ?? null), 'price' => $this->int($c['price'] ?? null),
                'event_date' => $this->date($c['removedDate'] ?? $c['listedDate'] ?? null), 'distance_mi' => isset($c['distance']) ? round((float) $c['distance'], 2) : null,
                'status' => isset($c['status']) ? strtolower($c['status']) : null, 'data' => Arr::only($c, ['id', 'daysOnMarket', 'correlation', 'listedDate', 'removedDate', 'propertyType']),
            ], $avm['comparables'] ?? []), fn ($c) => $c['address'])),
        ];
    }

    public function rent(array $property): ?int
    {
        return $this->int($this->get('avm/rent/long-term', ['address' => $property['full_address']])['rent'] ?? null);
    }

    public function listing(array $property): ?array
    {
        $rows = $this->get('listings/sale', ['address' => $property['full_address'], 'limit' => 1]);
        $row = is_array($rows) && array_is_list($rows) ? ($rows[0] ?? null) : $rows;
        if (! $row) {
            return ['status' => null];
        }
        $events = [];
        foreach ((array) ($row['history'] ?? []) as $date => $item) {
            $events[] = ['kind' => in_array(strtolower($item['event'] ?? ''), ['sale listing', 'listing'], true) ? 'listed' : 'listing_update', 'event_date' => $this->date($item['listedDate'] ?? $date),
                'price' => $this->int($item['price'] ?? null), 'data' => Arr::only($item, ['event', 'listingType', 'removedDate', 'daysOnMarket'])];
        }

        return ['status' => $this->listingStatus($row['status'] ?? null, $row['removedDate'] ?? null), 'price' => $this->int($row['price'] ?? null), 'listed_at' => $this->date($row['listedDate'] ?? null),
            'days_on_market' => $row['daysOnMarket'] ?? null, 'events' => $events];
    }

    /** Properties in a ZIP that last sold within $days days: one request, up to 500 records. */
    public function recentSales(string $zip, int $days = 365, int $limit = 500): array
    {
        $rows = $this->get('properties', ['zipCode' => $zip, 'saleDateRange' => '*:'.$days, 'limit' => $limit]);

        return is_array($rows) && array_is_list($rows) ? array_map(fn ($r) => $this->normalise($r), $rows) : [];
    }

    /** Maps one RentCast property record to the normalised shape the importer stores. */
    public function normalise(array $r): array
    {
        $events = [];
        foreach ((array) ($r['history'] ?? []) as $date => $item) {
            $kind = strtolower((string) ($item['event'] ?? '')) === 'sale' ? 'sale' : 'transfer';
            $events[] = ['kind' => $kind, 'event_date' => $this->date($item['date'] ?? $date), 'price' => $this->int($item['price'] ?? null), 'arms_length' => null, 'data' => Arr::only($item, ['event'])];
        }
        $assessments = (array) ($r['taxAssessments'] ?? []);
        krsort($assessments);
        $latest = $assessments ? reset($assessments) : null;
        foreach ($assessments as $year => $item) {
            $events[] = ['kind' => 'assessment', 'event_date' => ((int) ($item['year'] ?? $year)).'-01-01', 'price' => $this->int($item['value'] ?? null), 'arms_length' => null, 'data' => Arr::only($item, ['land', 'improvements'])];
        }
        $owner = $r['owner'] ?? [];
        $type = strtolower((string) ($owner['type'] ?? ''));

        return [
            'provider_id' => (string) ($r['id'] ?? ''), 'address_line' => $r['addressLine1'] ?? $r['formattedAddress'] ?? '', 'unit' => $r['addressLine2'] ?? null,
            'city' => $r['city'] ?? null, 'state' => $r['state'] ?? null, 'zip' => $r['zipCode'] ?? null, 'county' => $r['county'] ?? null, 'fips' => $r['countyFips'] ?? null,
            'apn' => $r['assessorID'] ?? null, 'lat' => $r['latitude'] ?? null, 'lng' => $r['longitude'] ?? null, 'property_type' => $r['propertyType'] ?? null,
            'beds' => $r['bedrooms'] ?? null, 'baths' => $r['bathrooms'] ?? null, 'sqft' => $this->int($r['squareFootage'] ?? null), 'lot_sqft' => $this->int($r['lotSize'] ?? null),
            'year_built' => $r['yearBuilt'] ?? null, 'owner_names' => array_values(array_filter((array) ($owner['names'] ?? []))) ?: null,
            'owner_type' => $type === '' ? null : ($type === 'individual' ? 'individual' : 'organization'),
            'owner_mailing' => isset($owner['mailingAddress']) ? Arr::only($owner['mailingAddress'], ['formattedAddress', 'addressLine1', 'city', 'state', 'zipCode']) : null,
            'owner_occupied' => array_key_exists('ownerOccupied', $r) ? (bool) $r['ownerOccupied'] : null,
            'last_sale_date' => $this->date($r['lastSaleDate'] ?? null), 'last_sale_price' => $this->int($r['lastSalePrice'] ?? null),
            'assessed_value' => $this->int($latest['value'] ?? null), 'assessed_year' => $latest['year'] ?? null, 'events' => $events,
        ];
    }

    protected function get(string $path, array $query): ?array
    {
        $key = Registry::key('rentcast');
        throw_unless($key && $this->configured(), ProviderException::class, 'RentCast is not connected. Add a key in Settings → Property data.', 409);
        $limit = Registry::monthlyLimit('rentcast');
        if (Registry::usedThisMonth('rentcast') >= $limit) {
            Registry::record('rentcast', $path, 'blocked', 0);
            throw new ProviderException("This month's RentCast limit ({$limit} requests) is used up. Raise it in Settings → Property data if your plan allows.", 429);
        }

        try {
            $response = Http::withHeaders(['X-Api-Key' => $key, 'Accept' => 'application/json'])->timeout(15)
                ->retry(2, 400, fn ($e) => $e instanceof ConnectionException || in_array(optional($e->response ?? null)->status(), [429, 500, 502, 503, 504], true), throw: false)
                ->get(self::BASE.$path, $query);
        } catch (ConnectionException) {
            Registry::record('rentcast', $path, 'error');
            throw new ProviderException('RentCast did not answer. Try again shortly.', 504);
        }
        Registry::record('rentcast', $path, $response->successful() || $response->status() === 404 ? 'ok' : 'error');

        return match (true) {
            $response->status() === 404 => null,
            $response->status() === 401 || $response->status() === 403 => throw new ProviderException(str_contains((string) $response->body(), 'subscription')
                ? 'Property details are paused: the RentCast API plan on this account is not active. Turn it on at app.rentcast.io (API → plan), then try again.'
                : 'RentCast refused the key. Check it in Settings → Property data.', 502),
            $response->status() === 429 => throw new ProviderException('RentCast rate limit reached. Try again in a minute.', 429),
            ! $response->successful() => throw new ProviderException('RentCast returned an error ('.$response->status().').', 502),
            default => $response->json(),
        };
    }

    protected function listingStatus(?string $status, ?string $removed): ?string
    {
        $status = strtolower((string) $status);

        return match (true) {
            $status === 'active' => 'active',
            $status === 'pending' => 'pending',
            $status === 'sold' => 'sold',
            // RentCast does not say why a listing ended, so it is not reported as expired or withdrawn.
            $status === 'inactive' => 'off_market',
            $status === '' => null,
            default => $status,
        };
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
