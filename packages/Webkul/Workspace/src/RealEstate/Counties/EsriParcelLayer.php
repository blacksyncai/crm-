<?php

namespace Webkul\Workspace\RealEstate\Counties;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\RealEstate\Providers\ProviderException;
use Webkul\Workspace\RealEstate\Providers\Registry;

/**
 * A county's public parcel layer on an ArcGIS (Esri) server, read with the standard REST query API: paged JSON with
 * polygons in WGS84. Columns are matched by name, so one reader covers counties that name them differently
 * (PARCELID or FinalPIN, OWNERSTATE or MailingState). The same approach as ezesri and geodatadownloader (both MIT);
 * no code is taken from them.
 */
class EsriParcelLayer
{
    /** What we need from a layer, and the column names counties use for it (first match wins). */
    public const ROLES = [
        'parcel' => ['FinalPIN', 'PARCELID', 'PARCEL_ID', 'PARCELNO', 'PARCEL_NO', 'PARCELNUM', 'PIN', 'PNUM', 'TAXPARCELID', 'PARCEL', 'TAXID', 'TAX_ID', 'PARCELNUMBER'],
        'packed' => ['FinalPackedPIN', 'PACKEDPIN', 'PIN_PACKED'],
        'address' => ['PropertyAddress', 'PROPADDRESS', 'SITEADDRESS', 'SITE_ADDR', 'SITUSADDRESS', 'SITUS', 'PROP_ADDR', 'ADDRESS', 'FULLADDRESS'],
        'house' => ['AddressNumber', 'PROPNUMBER', 'PROPADDRNU', 'SITEHOUSENO', 'HOUSENO', 'ADDRNUM'],
        'street' => ['StreetName', 'PROPSTREET', 'SITESTREET', 'STREET'],
        'city' => ['PropertyCity', 'PROPCITY', 'SITECITY', 'SITUSCITY', 'CITY'],
        'zip' => ['PropertyZip', 'PROPZIP', 'SITEZIP', 'SITUSZIP', 'ZIP', 'ZIPCODE'],
        'owner' => ['OwnerName', 'OWNERNAME', 'OWNER', 'OWNER1', 'OWNER_NAME', 'OWNERNME1', 'TAXPAYER'],
        'owner2' => ['OWNERNAME2', 'OWNER2', 'OWNERNME2'],
        'mail_line' => ['MailingAddress', 'OWNERADDRESS', 'MAILADDRESS', 'MAIL_ADDR', 'MAILADDR', 'OWNERADDR', 'OWNER_ADDR', 'MAILINGADDR', 'OWNERSTREE', 'OWNERSTREET'],
        'mail_city' => ['MailingCity', 'OWNERCITY', 'MAILCITY', 'MAIL_CITY', 'OWNER_CITY'],
        'mail_state' => ['MailingState', 'OWNERSTATE', 'MAILSTATE', 'MAIL_STATE', 'OWNER_STATE'],
        'mail_zip' => ['MailingZip', 'OWNERZIP', 'MAILZIP', 'MAIL_ZIP', 'OWNER_ZIP'],
        'class' => ['PropertyClass', 'PROPCLASS', 'PROP_CLASS', 'CLASS', 'CLASSCODE', 'CLASS_CODE', 'PROPERTYCLASS'],
        'acres' => ['Acreage', 'ACREAGE', 'ACRES', 'TOTALACRES', 'GISACRES', 'CALCACRES', 'DEEDACRES'],
        'sev' => ['SEVValue', 'STATEEQVALUE', 'SEV', 'SEV_VALUE', 'STATEEQUALIZEDVALUE'],
        'taxable' => ['TaxableValue', 'TAXVALUE', 'TAXABLE', 'TAXABLEVALUE'],
        'assessed' => ['AssessedValue', 'ASSESSEDVALUE', 'ASSESSED'],
        'pre' => ['PrincipalResidenceExemption', 'PREPERCENTAGE', 'PRE', 'HOMESTEAD', 'PRE_PCT'],
        'legal' => ['LegalDesc', 'LEGALDESC', 'LEGAL', 'LEGAL_DESC'],
        'unit' => ['GovernmentUnitDescription', 'MUNICIPALITY', 'TOWNSHIP', 'UNITNAME', 'GOVUNIT'],
    ];

    /** @param  ?string  $base  a where clause every query keeps, for a regional layer (county = 'Lake') */
    public function __construct(protected string $url, protected ?string $base = null) {}

    public function where(string $where): string
    {
        return $this->base ? '('.$this->base.') AND ('.$where.')' : $where;
    }

    /** "FIELD IN (…)" with values quoted or not to match the column's type. */
    public function in(string $role, array $values): ?string
    {
        $info = $this->describe();
        $field = $info['fields'][$role] ?? null;
        if (! $field || ! $values) {
            return null;
        }
        $numeric = in_array($info['types'][$field] ?? '', ['esriFieldTypeInteger', 'esriFieldTypeSmallInteger', 'esriFieldTypeDouble', 'esriFieldTypeSingle'], true);
        $values = array_map(fn ($v) => $numeric ? (string) (0 + $v) : "'".str_replace("'", "''", (string) $v)."'", array_values($values));

        return $field.' IN ('.implode(',', $values).')';
    }

    public static function validUrl(string $url): bool
    {
        return (bool) preg_match('#^https://[a-z0-9.-]+/[^?\#]*/(FeatureServer|MapServer)/\d+$#i', rtrim($url, '/'));
    }

    /** Layer name, record limit, and which column plays which role. */
    public function describe(): array
    {
        return Cache::remember('esri-layer:'.sha1($this->url), now()->addHours(6), function () {
            $meta = $this->get('', []);
            $names = array_column($meta['fields'] ?? [], 'name');
            throw_unless($names, ProviderException::class, 'That address is not a parcel layer (no columns came back).', 422);
            $map = self::mapFields($names);
            throw_unless(isset($map['parcel']), ProviderException::class, 'This layer has no parcel number column we recognise.', 422);

            return ['name' => $meta['name'] ?? 'Parcels', 'max' => max(1, min((int) ($meta['maxRecordCount'] ?? 1000), 2000)), 'fields' => $map,
                'types' => array_column($meta['fields'], 'type', 'name'),
                'copyright' => trim(strip_tags((string) ($meta['copyrightText'] ?? ''))) ?: null, 'geometry' => $meta['geometryType'] ?? null];
        });
    }

    /** @param  array<int, string>  $names */
    public static function mapFields(array $names): array
    {
        $byKey = [];
        foreach ($names as $n) {
            $byKey[strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $n))] = $n;
        }
        $map = [];
        foreach (self::ROLES as $role => $candidates) {
            foreach ($candidates as $c) {
                $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c));
                if (isset($byKey[$key]) && ! in_array($byKey[$key], $map, true)) {
                    $map[$role] = $byKey[$key];
                    break;
                }
            }
        }

        return $map;
    }

    public function count(string $where = '1=1'): int
    {
        return (int) ($this->get('/query', ['where' => $this->where($where), 'returnCountOnly' => 'true'])['count'] ?? 0);
    }

    /**
     * Rows matching a where clause, a page at a time, each as [attributes, GeoJSON polygon or null, [lat, lng] or null].
     *
     * @return \Generator<int, array{0: array, 1: ?array, 2: ?array}>
     */
    public function rows(string $where, int $limit): \Generator
    {
        $info = $this->describe();
        $offset = 0;
        $got = 0;
        while ($got < $limit) {
            $page = min($info['max'], $limit - $got);
            $data = $this->get('/query', ['where' => $this->where($where), 'outFields' => '*', 'returnGeometry' => 'true', 'outSR' => 4326, 'geometryPrecision' => 6,
                'resultOffset' => $offset, 'resultRecordCount' => $page, 'orderByFields' => $info['fields']['parcel']]);
            $features = $data['features'] ?? [];
            foreach ($features as $f) {
                [$polygon, $center] = self::shape($f['geometry'] ?? null);
                yield [$f['attributes'] ?? [], $polygon, $center];
                $got++;
            }
            if (! $features || (count($features) < $page && empty($data['exceededTransferLimit']))) {
                break;
            }
            $offset += count($features);
        }
    }

    /** Rows for given parcel numbers (any formatting), looked up in batches, keyed by the packed parcel number. */
    public function byParcels(array $parcels): array
    {
        $info = $this->describe();
        $packed = isset($info['fields']['packed']);
        $field = $packed ? $info['fields']['packed'] : $info['fields']['parcel'];
        $masks = $packed ? [] : $this->masks($field);
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('strval', $parcels))), 60) as $chunk) {
            // Each number as listed, packed, and in every way this layer writes numbers of that length.
            $values = [];
            foreach ($chunk as $p) {
                $key = self::normalise($p);
                $values[] = trim($p);
                $values[] = $key;
                foreach ($masks as $mask) {
                    $values[] = self::format($key, $mask);
                }
            }
            $values = array_map(fn ($v) => "'".str_replace("'", "''", $v)."'", array_values(array_unique(array_filter($values))));
            foreach ($this->rows($field.' IN ('.implode(',', $values).')', count($chunk) * 3) as $row) {
                $out[self::normalise((string) ($row[0][$info['fields']['parcel']] ?? ''))] = $row;
            }
        }

        return $out;
    }

    public static function normalise(?string $parcel): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $parcel));
    }

    /** How this layer writes parcel numbers, from a sample: "02-503-003-00" → "XX-XXX-XXX-XX". */
    protected function masks(string $field): array
    {
        return Cache::remember('esri-masks:'.sha1($this->url.'|'.$this->base), now()->addDay(), function () use ($field) {
            $rows = $this->get('/query', ['where' => $this->where($field.' IS NOT NULL'), 'outFields' => $field, 'returnGeometry' => 'false', 'resultRecordCount' => 50])['features'] ?? [];
            $masks = array_map(fn ($f) => preg_replace('/[A-Za-z0-9]/', 'X', (string) ($f['attributes'][$field] ?? '')), $rows);

            return array_values(array_unique(array_filter($masks, fn ($m) => $m !== '' && str_contains($m, 'X'))));
        });
    }

    public static function format(string $packed, string $mask): string
    {
        if (strlen($packed) !== substr_count($mask, 'X')) {
            return '';
        }
        $i = 0;

        return preg_replace_callback('/X/', function () use ($packed, &$i) {
            return $packed[$i++];
        }, $mask);
    }

    /** Esri rings → a GeoJSON polygon (outer ring, at most 400 points) and its center. */
    public static function shape(?array $geometry): array
    {
        $ring = $geometry['rings'][0] ?? null;
        if (! $ring || count($ring) < 3) {
            return [null, isset($geometry['x'], $geometry['y']) ? [(float) $geometry['y'], (float) $geometry['x']] : null];
        }
        $step = max(1, (int) ceil(count($ring) / 400));
        $points = [];
        foreach ($ring as $k => $pt) {
            if ($k % $step === 0) {
                $points[] = [round((float) $pt[0], 6), round((float) $pt[1], 6)];
            }
        }
        if ($points[0] !== end($points)) {
            $points[] = $points[0];
        }
        // Area-weighted centroid of the outer ring.
        $a = $cx = $cy = 0.0;
        for ($k = 0, $n = count($ring) - 1; $k < $n; $k++) {
            [$x0, $y0] = $ring[$k];
            [$x1, $y1] = $ring[$k + 1];
            $cross = $x0 * $y1 - $x1 * $y0;
            $a += $cross;
            $cx += ($x0 + $x1) * $cross;
            $cy += ($y0 + $y1) * $cross;
        }
        $center = abs($a) > 1e-12 ? [round($cy / (3 * $a), 7), round($cx / (3 * $a), 7)]
            : [round(array_sum(array_column($ring, 1)) / count($ring), 7), round(array_sum(array_column($ring, 0)) / count($ring), 7)];

        return [['type' => 'Polygon', 'coordinates' => [$points]], $center];
    }

    protected function get(string $path, array $query): array
    {
        try {
            $response = Http::timeout(60)->retry(2, 800, throw: false)->acceptJson()->asForm()->post(rtrim($this->url, '/').$path, $query + ['f' => 'json']);
        } catch (\Throwable) {
            throw new ProviderException('The county parcel layer did not respond. Try again in a minute.', 503);
        }
        $json = $response->json() ?: [];
        if (! $response->successful() || isset($json['error'])) {
            throw new ProviderException('The county parcel layer refused the request'.(isset($json['error']['message']) ? ': '.mb_substr((string) $json['error']['message'], 0, 160) : ' (HTTP '.$response->status().')').'.', 502);
        }
        Registry::record('county_parcels', parse_url($this->url, PHP_URL_HOST) ?: 'esri', 'ok', 0);

        return $json;
    }
}
