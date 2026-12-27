<?php

namespace Webkul\Workspace\RealEstate\Counties;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\RealEstate\BuyerFinder;
use Webkul\Workspace\RealEstate\Land;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\CensusGeocoder;
use Webkul\Workspace\RealEstate\Providers\ProviderException;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;
use Webkul\Workspace\RealEstate\Wholesaling;

/**
 * Free county land pipeline for Michigan counties outside Wayne: the county's public parcel layer (owner, mailing
 * address, acres, class, SEV and the parcel outline), its tax foreclosure or forfeiture list joined by parcel number,
 * and a CSV upload for counties that post neither. Vacant classes are labeled Land with the same facts and markers as
 * the Wayne import, so the Land tab's filters, lists, comps and letters work on them unchanged.
 *
 * Every import is started by a person. A county whose terms need its permission, or say nothing, imports only after
 * the person confirms they have it; that confirmation is kept with the import record. Nothing here pays for data.
 */
class CountyLand
{
    public const SOURCE = 'county_parcels';

    /** West Michigan Shoreline Regional Development Commission parcels, hosted by Michigan State University. */
    public const WMSRDC = 'https://enterprise.rsgis.msu.edu/server/rest/services/Hosted/WMSRDC_Parcels/FeatureServer/0';

    protected const WMSRDC_NOTE = 'From the West Michigan Shoreline Regional Development Commission parcel layer (hosted by MSU), built from county records. It publishes no terms of use, so confirm with the county equalization office that you may use it.';

    /**
     * terms: open (licensed for any use), permission (the county requires written permission), unstated (no terms published).
     * classes: whether the layer carries Michigan class codes, needed to pick out vacant land.
     */
    public const COUNTIES = [
        'lake' => ['name' => 'Lake', 'fips' => '26085', 'layer' => 'https://services6.arcgis.com/077PZZsPIOhJKfvk/arcgis/rest/services/Parcels2026_View/FeatureServer/0',
            'where' => null, 'classes' => true, 'terms' => 'permission',
            'terms_note' => "Lake County's GIS map says its parcel data may not be reproduced in any form without the county's written permission. Get that from the Equalization office in Baldwin before importing.",
            'terms_url' => 'https://lakecounty-mi.maps.arcgis.com/apps/webappviewer/index.html?id=afaee30ca6e542c0876f9996d9d72452',
            'list_note' => 'Lake posts no foreclosure list online; its auction lots go to tax-sale.info. Upload the show cause list (PDF or CSV) from the treasurer.'],
        'muskegon' => ['name' => 'Muskegon', 'fips' => '26121', 'layer' => self::WMSRDC, 'where' => "county = 'Muskegon'", 'classes' => true, 'terms' => 'unstated', 'terms_note' => self::WMSRDC_NOTE],
        'ottawa' => ['name' => 'Ottawa', 'fips' => '26139', 'layer' => 'https://gis.miottawa.org/arcgis/rest/services/HostedServices/ParcelsPublic/FeatureServer/0',
            'where' => null, 'classes' => true, 'terms' => 'open', 'attribution' => 'Data provided by Ottawa County, Michigan (Geospatial Insights & Solutions)',
            'terms_note' => 'Ottawa County licenses its GIS data for any use, commercial included, with credit to the county and the date it was pulled.'],
        'mason' => ['name' => 'Mason', 'fips' => '26105', 'layer' => self::WMSRDC, 'where' => "county = 'Mason'", 'classes' => false, 'terms' => 'unstated', 'terms_note' => self::WMSRDC_NOTE],
        'newaygo' => ['name' => 'Newaygo', 'fips' => '26123', 'layer' => self::WMSRDC, 'where' => "county = 'Newaygo'", 'classes' => false, 'terms' => 'unstated', 'terms_note' => self::WMSRDC_NOTE],
        'oceana' => ['name' => 'Oceana', 'fips' => '26127', 'layer' => self::WMSRDC, 'where' => "county = 'Oceana'", 'classes' => false, 'terms' => 'unstated', 'terms_note' => self::WMSRDC_NOTE],
    ];

    public static function county(string $slug): array
    {
        return (self::COUNTIES[$slug] ?? throw new ProviderException('Unknown county.', 422)) + ['slug' => $slug];
    }

    public static function layer(array $county): EsriParcelLayer
    {
        return new EsriParcelLayer($county['layer'], $county['where'] ?? null);
    }

    protected static function checkTerms(array $county, array $opts): void
    {
        if ($county['terms'] !== 'open' && empty($opts['terms_ok'])) {
            throw new ProviderException($county['terms_note'].' Tick the box once you have it.', 422);
        }
    }

    /**
     * Vacant parcels from the county's layer, narrowed by size and owner, up to $limit.
     *
     * @return array{found: int, created: int, refreshed: int, mapped: int, by_use: array<string, int>, out_of_state: int}
     */
    public static function import(string $slug, array $opts = []): array
    {
        $county = self::county($slug);
        self::checkTerms($county, $opts);
        throw_unless($county['classes'], ProviderException::class, "{$county['name']} County's layer has no class codes, so vacant land can't be picked out of it. Upload its foreclosure list, or a parcel CSV with class codes.", 422);
        $layer = self::layer($county);
        $info = $layer->describe();
        $where = [$layer->in('class', WayneCountyAssessor::landClasses()) ?? throw new ProviderException('This layer has no class column.', 422)];
        if (! empty($opts['min_acres']) && isset($info['fields']['acres'])) {
            $where[] = $info['fields']['acres'].' >= '.(float) $opts['min_acres'];
        }
        if (! empty($opts['out_of_state']) && isset($info['fields']['mail_state'])) {
            $where[] = $info['fields']['mail_state']." NOT IN ('MI', 'MICHIGAN', '', ' ', 'XX')";
        }
        $report = ['found' => 0, 'created' => 0, 'refreshed' => 0, 'mapped' => 0, 'by_use' => [], 'out_of_state' => 0];
        foreach ($layer->rows(implode(' AND ', $where), max(1, min((int) ($opts['limit'] ?? 500), 5000))) as [$attrs, $polygon, $center]) {
            $row = self::normalise($attrs, $info['fields'], $county);
            if (! $row || (! empty($opts['company']) && ! BuyerFinder::isCompany($row['owners'][0] ?? ''))) {
                continue;
            }
            self::count($report, self::store($county, $row, $polygon, $center));
        }

        return $report;
    }

    /**
     * Join a foreclosure or forfeiture list to the county's layer by parcel number. Every matched parcel is marked tax
     * delinquent with what the list says is owed; vacant ones are labeled Land. With land_only, built parcels are skipped.
     *
     * @param  array<string, array>  $list  rows from ForfeitureList
     * @return array{listed: int, matched: int, found: int, created: int, refreshed: int, mapped: int, by_use: array<string, int>, out_of_state: int, skipped_built: int, unmatched: array<int, string>}
     */
    public static function importList(string $slug, array $list, array $opts = []): array
    {
        $county = self::county($slug);
        self::checkTerms($county, $opts);
        $name = trim((string) ($opts['list_name'] ?? '')) ?: $county['name'].' County foreclosure list';
        $layer = self::layer($county);
        $info = $layer->describe();
        $found = $layer->byParcels(array_column($list, 'display'));
        $report = ['listed' => count($list), 'matched' => 0, 'found' => 0, 'created' => 0, 'refreshed' => 0, 'mapped' => 0, 'by_use' => [], 'out_of_state' => 0, 'skipped_built' => 0, 'unmatched' => []];
        foreach ($list as $key => $item) {
            [$attrs, $polygon, $center] = $found[$key] ?? [null, null, null];
            $row = $attrs ? self::normalise($attrs, $info['fields'], $county) : null;
            if (! $row) {
                $report['unmatched'][] = $item['display'];

                continue;
            }
            $report['matched']++;
            if (! empty($opts['land_only']) && $county['classes'] && ! WayneCountyAssessor::landUse($row['class'])) {
                $report['skipped_built']++;

                continue;
            }
            $row['address'] ??= $item['address'] ?? null;
            $row['city'] = $row['city_known'] ? $row['city'] : ($item['city'] ?? $row['city']);
            self::count($report, self::store($county, $row, $polygon, $center, [
                'kind' => 'tax_forfeiture', 'event_date' => $opts['as_of'] ?? now()->toDateString(), 'price' => $item['amount'] ? (int) round($item['amount']) : null,
                'data' => array_filter(['list' => $name, 'amount' => $item['amount'], 'owners_on_list' => array_slice($item['owners'], 0, 12), 'decedent' => $item['decedent'],
                    'since' => $opts['since'] ?? null, 'pay_by' => $opts['pay_by'] ?? null, 'county' => $county['name']]),
            ]));
        }
        $report['unmatched'] = array_slice($report['unmatched'], 0, 25);

        return $report;
    }

    /**
     * Parcels from a CSV for a county with no public layer: the same column names a layer would use (Parcel ID, Owner,
     * Mailing Address, Acres, Class, SEV…). Lots with a street address are placed on the map with the Census geocoder.
     */
    public static function importCsv(string $countyName, string $text, array $opts = []): array
    {
        $countyName = trim(preg_replace('/\s+county$/i', '', trim($countyName)));
        throw_if($countyName === '', ProviderException::class, 'Name the county.', 422);
        $lines = array_values(array_filter(preg_split('/\R/', $text), fn ($l) => trim($l) !== ''));
        throw_if(count($lines) < 2, ProviderException::class, 'The CSV has no rows.', 422);
        $delimiter = substr_count($lines[0], "\t") > substr_count($lines[0], ',') ? "\t" : ',';
        $header = array_map('trim', str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"), $delimiter));
        $map = EsriParcelLayer::mapFields($header);
        throw_unless(isset($map['parcel']), ProviderException::class, 'The CSV needs a parcel number column (Parcel ID, PIN or Tax ID).', 422);
        $county = ['slug' => 'upload', 'name' => $countyName, 'fips' => preg_replace('/\D/', '', (string) ($opts['fips'] ?? '')) ?: 'mi-'.strtolower(preg_replace('/\W+/', '-', $countyName)),
            'classes' => isset($map['class'])];
        $report = ['found' => 0, 'created' => 0, 'refreshed' => 0, 'mapped' => 0, 'by_use' => [], 'out_of_state' => 0, 'skipped_built' => 0];
        $toMap = [];
        foreach (array_slice($lines, 1, 5000) as $line) {
            $cells = str_getcsv($line, $delimiter);
            $row = self::normalise(array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null)), $map, $county);
            if (! $row) {
                continue;
            }
            if (! empty($opts['land_only']) && $county['classes'] && ! WayneCountyAssessor::landUse($row['class'])) {
                $report['skipped_built']++;

                continue;
            }
            $result = self::store($county, $row, null, null);
            self::count($report, $result);
            if (! $result['mapped'] && $row['address'] && preg_match('/^\d/', $row['address'])) {
                $toMap[$result['id']] = ['street' => $row['address'], 'city' => $row['city'], 'state' => 'MI', 'zip' => $row['zip']];
            }
        }
        foreach (array_chunk($toMap, 2000, true) as $chunk) {
            $points = rescue(fn () => app(CensusGeocoder::class)->batch($chunk), [], false);
            foreach (array_intersect_key($points, $chunk) as $id => $point) {
                DB::table('re_properties')->where('id', $id)->update(['lat' => $point['lat'], 'lng' => $point['lng']]);
                $report['mapped']++;
            }
        }

        return $report;
    }

    /** One layer or CSV row in a common shape, or null when it has no parcel number. */
    public static function normalise(array $attrs, array $map, array $county): ?array
    {
        $v = function (string $role) use ($attrs, $map) {
            $value = isset($map[$role]) ? ($attrs[$map[$role]] ?? null) : null;
            $value = is_string($value) ? trim(preg_replace('/\s+/', ' ', $value)) : $value;

            return $value === '' || $value === ',' ? null : $value;
        };
        $parcel = $v('parcel');
        if ($parcel === null || strlen(EsriParcelLayer::normalise((string) $parcel)) < 4) {
            return null;
        }
        $house = $v('house');
        $street = $v('street');
        $address = $v('address') ?: (trim((($house && (int) $house > 0) ? $house.' ' : '').($street ?? '')) ?: null);
        $city = $v('city') ?: $v('unit');
        $state = strtoupper((string) $v('mail_state'));
        $mailing = array_filter(['line' => $v('mail_line'), 'city' => $v('mail_city'), 'state' => in_array($state, ['XX', ''], true) ? null : $state,
            'zip' => $v('mail_zip') ? (string) $v('mail_zip') : null]);
        $owners = array_values(array_filter([$v('owner'), $v('owner2')]));
        $class = $v('class');
        $class = $class === null ? null : (is_numeric($class) ? (string) (int) $class : (string) $class);
        $acres = is_numeric($v('acres')) && $v('acres') > 0 ? round((float) $v('acres'), 3) : null;
        $num = fn ($role) => is_numeric($v($role)) && $v($role) > 0 ? (int) round((float) $v($role)) : null;

        return ['parcel' => (string) $parcel, 'key' => EsriParcelLayer::normalise((string) $parcel), 'address' => $address ? mb_substr($address, 0, 160) : null,
            'city' => $city ? ucwords(strtolower(mb_substr((string) $city, 0, 80))) : $county['name'].' County', 'city_known' => (bool) $city,
            'zip' => ($z = substr(preg_replace('/\D/', '', (string) $v('zip')), 0, 5)) !== '' ? $z : null,
            'owners' => array_map(fn ($o) => mb_substr((string) $o, 0, 160), $owners), 'mailing' => $mailing, 'class' => $class, 'acres' => $acres,
            'sev' => $num('sev'), 'taxable' => $num('taxable'), 'assessed' => $num('assessed'),
            'pre' => is_numeric($v('pre')) ? (int) $v('pre') : null, 'legal' => $v('legal') ? mb_substr((string) $v('legal'), 0, 300) : null];
    }

    /** @return array{id: int, created: bool, land: bool, use: ?string, mapped: bool, out_of_state: bool} */
    protected static function store(array $county, array $row, ?array $polygon, ?array $center, ?array $forfeiture = null): array
    {
        $providerId = $county['fips'].':'.$row['key'];
        $existing = DB::table('re_properties')->where('source', self::SOURCE)->where('provider_id', $providerId)->first(['id', 'lat']);
        $use = WayneCountyAssessor::landUse($row['class']);
        $assessed = $row['sev'] ?? $row['assessed'];
        $extra = array_filter(['prop_class' => $row['class'], 'land_use' => $use, 'sev' => $row['sev'], 'taxable_value' => $row['taxable'], 'homestead_pct' => $row['pre'],
            'legal' => $row['legal'], 'parcel_layer' => $county['slug'] === 'upload' ? 'CSV upload' : $county['name'].' County parcel layer',
            'attribution' => $county['attribution'] ?? null, 'pulled' => now()->toDateString()], fn ($x) => $x !== null);
        $record = ['provider_id' => $providerId, 'address_line' => $row['address'] ?? 'Parcel '.$row['parcel'], 'city' => $row['city'], 'state' => 'MI', 'zip' => $row['zip'],
            'county' => $county['name'].' County', 'fips' => is_numeric($county['fips']) ? $county['fips'] : null, 'apn' => $row['parcel'],
            'property_type' => $use ? 'Land' : null, 'lot_sqft' => $row['acres'] ? (int) round($row['acres'] * Land::ACRE) : null,
            'owner_names' => $row['owners'] ?: null, 'owner_mailing' => $row['mailing'] ?: null,
            'owner_type' => $row['owners'] ? (BuyerFinder::isCompany($row['owners'][0]) ? 'organization' : 'individual') : null,
            'owner_occupied' => $row['pre'] !== null ? $row['pre'] > 0 : null,
            'assessed_value' => $assessed, 'assessed_year' => $assessed ? (int) now()->format('Y') : null,
            'lat' => $center[0] ?? null, 'lng' => $center[1] ?? null,
            'events' => array_values(array_filter([['kind' => 'assessment', 'event_date' => now()->format('Y').'-01-01', 'price' => $assessed, 'data' => $extra], $forfeiture]))];
        $store = app(PropertyStore::class);
        $id = $store->upsert(self::SOURCE, $record);
        if ($polygon) {
            DB::table('re_properties')->where('id', $id)->update(['boundary' => json_encode($polygon)]);
        }
        // Michigan's SEV is half of true cash value by law.
        if ($row['sev']) {
            $store->apply($id, self::SOURCE, ['est_value' => $row['sev'] * 2], now()->toDateString());
        }
        $land = $use && Land::tag($id, ['extra' => $extra, 'lot_sqft' => $record['lot_sqft'], 'owner_mailing' => $row['mailing']]);
        if (! $land && $forfeiture) {
            Wholesaling::mark([$id], 'tax_delinquent', true);
        }
        $out = (bool) Land::outOfState($row['mailing'], 'MI');

        return ['id' => $id, 'created' => ! $existing, 'land' => $land, 'use' => $use, 'mapped' => (bool) ($center || ($existing->lat ?? null)), 'out_of_state' => $out];
    }

    protected static function count(array &$report, array $result): void
    {
        $report['found']++;
        $result['created'] ? $report['created']++ : $report['refreshed']++;
        $result['mapped'] && $report['mapped']++;
        $result['out_of_state'] && $report['out_of_state']++;
        $use = $result['use'] ?? 'built';
        $report['by_use'][$use] = ($report['by_use'][$use] ?? 0) + 1;
    }
}
