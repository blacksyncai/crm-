<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Tools\Companies;
use Webkul\Workspace\Mcp\Tools\Deals;
use Webkul\Workspace\RealEstate\Providers\CensusGeocoder;
use Webkul\Workspace\RealEstate\Providers\HomeHarvest;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;

/**
 * Vacant land for wholesaling, from free data: Michigan's vacant class codes on the county roll, the forfeited list,
 * and sold land on Realtor.com (HomeHarvest). Land is priced per acre and offered low (default 25% of market value),
 * by mail first. Nothing here sends a message, calls anyone or pays for data.
 *
 * Land facts live on the property under fields.land: use, acres, frontage_ft, land_value, sev, out_of_state,
 * delinquent, market_value, per_acre, offer, offer_pct.
 */
class Land
{
    public const ACRE = 43560;

    public const OFFER_PCT = 25;

    public const PIPELINE_TAG = 'land';

    /** Acreage bands for comps: a 0.2 acre lot and a 20 acre parcel aren't priced alike. */
    public const BANDS = [[0, 0.5], [0.5, 2], [2, 5], [5, 10], [10, 40], [40, null]];

    public static function acres(?int $lotSqft): ?float
    {
        return $lotSqft && $lotSqft > 0 ? round($lotSqft / self::ACRE, 2) : null;
    }

    /** @return array{0: float, 1: ?float} */
    public static function band(float $acres): array
    {
        foreach (self::BANDS as [$min, $max]) {
            if ($acres >= $min && ($max === null || $acres < $max)) {
                return [$min, $max];
            }
        }

        return [40, null];
    }

    public static function bandLabel(array $band): string
    {
        return $band[1] === null ? $band[0].'+ acres' : $band[0].' to '.$band[1].' acres';
    }

    /** True when the owner gets mail outside the property's state, false when inside, null when the mailing state isn't known. */
    public static function outOfState($mailing, ?string $state = 'MI'): ?bool
    {
        $mailing = is_string($mailing) ? (json_decode($mailing, true) ?: []) : (array) $mailing;
        $mailState = strtoupper(trim((string) ($mailing['state'] ?? '')));
        if ($mailState === '' && ! empty($mailing['formattedAddress']) && preg_match('/,\s*([A-Z]{2})\s+\d{5}/', strtoupper($mailing['formattedAddress']), $m)) {
            $mailState = $m[1];
        }
        if ($mailState === '' || ! $state) {
            return null;
        }

        return $mailState !== strtoupper($state);
    }

    public static function facts(?object $property): array
    {
        $fields = $property ? (json_decode((string) ($property->fields ?? ''), true) ?: []) : [];

        return $fields['land'] ?? [];
    }

    public static function isLand(?object $property): bool
    {
        return $property && ($property->property_type === 'Land' || ! empty(self::facts($property)['use']));
    }

    /** Years since the last recorded sale, or null. */
    public static function yearsOwned(?string $lastSale): ?int
    {
        return $lastSale ? (int) floor(Carbon::parse($lastSale)->diffInDays(now()) / 365.25) : null;
    }

    /** Merge land facts into a property's fields.land. */
    public static function remember(int $id, array $facts): void
    {
        $row = DB::table('re_properties')->where('id', $id)->first(['fields']);
        $fields = json_decode((string) ($row->fields ?? ''), true) ?: [];
        $fields['land'] = array_filter(array_merge($fields['land'] ?? [], $facts), fn ($v) => $v !== null);
        DB::table('re_properties')->where('id', $id)->update(['fields' => json_encode($fields), 'updated_at' => now()]);
    }

    /**
     * Label a property as land from its county roll row, when the class is vacant. Records acres, frontage, land value,
     * whether the owner is out of state and whether it is on the forfeited list, and sets the matching markers.
     * Returns false (and changes nothing) for a parcel with a building class.
     */
    public static function tag(int $id, array $assessment): bool
    {
        $extra = $assessment['extra'] ?? [];
        $use = $extra['land_use'] ?? WayneCountyAssessor::landUse($extra['prop_class'] ?? null);
        if (! $use) {
            return false;
        }
        $property = DB::table('re_properties')->find($id);
        $outOfState = self::outOfState($assessment['owner_mailing'] ?? $property->owner_mailing, $property->state ?: 'MI');
        $forfeiture = DB::table('re_property_events')->where('property_id', $id)->where('kind', 'tax_forfeiture')->latest('event_date')->first();
        $forfeited = (bool) $forfeiture;
        $listed = $forfeiture ? (json_decode((string) $forfeiture->data, true) ?: []) : [];
        $inherited = ! empty($listed['decedent']);
        DB::table('re_properties')->where('id', $id)->update(['property_type' => 'Land', 'beds' => null, 'baths' => null, 'sqft' => null, 'year_built' => null,
            'owner_occupied' => false, 'updated_at' => now()]);
        self::remember($id, [
            'use' => $use, 'prop_class' => $extra['prop_class'] ?? null,
            'acres' => self::acres($assessment['lot_sqft'] ?? $property->lot_sqft),
            'frontage_ft' => $extra['frontage_ft'] ?? null, 'land_value' => $extra['land_value'] ?? null, 'sev' => $extra['sev'] ?? null,
            'out_of_state' => $outOfState,
            // Wayne's forfeited list is the default; county lists say which list it was and what is owed.
            'delinquent' => $forfeited ? ['since' => $listed['since'] ?? (isset($listed['list']) ? null : '2024 or earlier'), 'list' => $listed['list'] ?? 'Wayne County 2027 forfeited list',
                'pay_by' => $listed['pay_by'] ?? (isset($listed['list']) ? null : '2027-03-31'), 'amount' => $listed['amount'] ?? ($forfeiture->price ? (float) $forfeiture->price : null)] : null,
        ]);
        $outOfState && Wholesaling::mark([$id], 'out_of_state', true);
        $forfeited && Wholesaling::mark([$id], 'tax_delinquent', true);
        $inherited && Wholesaling::mark([$id], 'inherited', true);

        return true;
    }

    /**
     * Label the vacant parcels already brought in from the forfeited list as land, from the class code their county
     * assessment recorded. Changes the type and adds land facts and markers only; deals and contacts stay as they are.
     *
     * @return array{checked: int, tagged: int, ids: array<int, int>}
     */
    public static function tagForfeited(bool $apply = true): array
    {
        $report = ['checked' => 0, 'tagged' => 0, 'ids' => []];
        $ids = DB::table('re_property_events')->where('kind', 'tax_forfeiture')->distinct()->pluck('property_id');
        foreach (DB::table('re_properties')->whereIn('id', $ids)->where('is_demo', false)->get() as $p) {
            $report['checked']++;
            $data = json_decode((string) DB::table('re_property_events')->where('property_id', $p->id)->where('kind', 'assessment')->latest('event_date')->value('data'), true) ?: [];
            if (! WayneCountyAssessor::landUse($data['prop_class'] ?? null)) {
                continue;
            }
            $report['ids'][] = $p->id;
            if ($apply && self::tag($p->id, ['extra' => $data, 'lot_sqft' => $p->lot_sqft, 'owner_mailing' => $p->owner_mailing])) {
                $p->opportunity_id && self::tagDeal($p->opportunity_id);
            }
            $report['tagged']++;
        }

        return $report;
    }

    /** Add the land tag to a deal (Krayin tags), leaving its stage and value alone. */
    public static function tagDeal(int $leadId): void
    {
        $tag = DB::table('tags')->whereRaw('LOWER(name) = ?', [self::PIPELINE_TAG])->value('id')
            ?? DB::table('tags')->insertGetId(['name' => self::PIPELINE_TAG, 'color' => '#65a30d', 'user_id' => auth()->guard('user')->id() ?? DB::table('users')->orderBy('id')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('lead_tags')->insertOrIgnore(['lead_id' => $leadId, 'tag_id' => $tag]);
    }

    /**
     * Bring one city's vacant parcels in from the free county roll: owner, mailing address, acres, values, last sale,
     * then map points from the Census batch geocoder. Parcels already in the CRM are refreshed, not doubled.
     *
     * @return array{found: int, created: int, refreshed: int, mapped: int, by_use: array<string, int>}
     */
    public static function importCity(string $city, int $limit = 500, bool $geocode = true, array $only = []): array
    {
        // Detroit alone has over 100,000 vacant parcels: narrow by ZIP, owner state or size before taking the first $limit.
        $zips = array_filter(array_map(fn ($z) => substr(preg_replace('/\D/', '', $z), 0, 5), (array) ($only['zips'] ?? [])));
        $minAcres = (float) ($only['min_acres'] ?? 0);
        $assessor = app(WayneCountyAssessor::class);
        $store = app(PropertyStore::class);
        $report = ['found' => 0, 'created' => 0, 'refreshed' => 0, 'mapped' => 0, 'by_use' => []];
        $toMap = [];
        foreach ($assessor->parcels($city, WayneCountyAssessor::landClasses()) as $parcel) {
            if ($report['found'] >= $limit) {
                break;
            }
            $a = $parcel['record'];
            if (($zips && ! in_array($a['zip'], $zips, true)) || ($minAcres && (self::acres($a['lot_sqft']) ?? 0) < $minAcres)
                || (! empty($only['out_of_state']) && ! self::outOfState($a['owner_mailing'] ?? [], 'MI'))
                || (! empty($only['company']) && ! BuyerFinder::isCompany($a['owner_names'][0] ?? ''))) {
                continue;
            }
            $report['found']++;
            $digits = preg_replace('/\D/', '', (string) $a['apn']);
            $providerId = $digits !== '' ? 'parcel:'.$digits : 'address:'.mb_strtolower($parcel['address'].'|'.$parcel['city']);
            $existing = DB::table('re_properties')->where('source', WayneCountyAssessor::SOURCE)->where('provider_id', $providerId)->first(['id', 'lat']);
            $owners = $a['owner_names'] ?? [];
            $record = ['provider_id' => $providerId, 'address_line' => $parcel['address'], 'city' => $parcel['city'], 'state' => 'MI', 'zip' => $a['zip'],
                'county' => 'Wayne County', 'apn' => $a['apn'], 'property_type' => 'Land', 'lot_sqft' => $a['lot_sqft'],
                'owner_names' => $owners ?: null, 'owner_mailing' => $a['owner_mailing'], 'owner_occupied' => false,
                'owner_type' => $owners ? (BuyerFinder::isCompany($owners[0]) ? 'organization' : 'individual') : null,
                'last_sale_date' => $a['last_sale_date'], 'last_sale_price' => $a['last_sale_price'],
                'assessed_value' => $a['assessed_value'], 'assessed_year' => $a['assessed_year'],
                'events' => array_values(array_filter([
                    ['kind' => 'assessment', 'event_date' => WayneCountyAssessor::YEAR.'-01-01', 'data' => $a['extra']],
                    $a['last_sale_date'] && $a['last_sale_price'] ? ['kind' => 'sale', 'event_date' => $a['last_sale_date'], 'price' => $a['last_sale_price']] : null,
                ]))];
            $id = $store->upsert(WayneCountyAssessor::SOURCE, $record);
            if ($a['est_value']) {
                $store->apply($id, WayneCountyAssessor::SOURCE, ['est_value' => $a['est_value']], WayneCountyAssessor::YEAR.'-05-01');
            }
            self::tag($id, $a);
            $existing ? $report['refreshed']++ : $report['created']++;
            $use = $a['extra']['land_use'] ?? 'other';
            $report['by_use'][$use] = ($report['by_use'][$use] ?? 0) + 1;
            if (! ($existing->lat ?? null)) {
                $toMap[$id] = ['street' => $parcel['address'], 'city' => $parcel['city'], 'state' => 'MI', 'zip' => $a['zip']];
            }
        }
        if ($geocode && $toMap) {
            foreach (array_chunk($toMap, 2000, true) as $chunk) {
                $points = rescue(fn () => app(CensusGeocoder::class)->batch($chunk), [], false);
                foreach (array_intersect_key($points, $chunk) as $id => $point) {
                    DB::table('re_properties')->where('id', $id)->update(['lat' => $point['lat'], 'lng' => $point['lng']]);
                    $report['mapped']++;
                }
            }
        }

        return $report;
    }

    /**
     * Sold land near a lot in its acreage band: median price per acre, market value and the opening offer.
     *
     * @return array{comps: array<int, array>, band: string, per_acre: ?int, market_value: ?int, floor: ?int, offer: ?int, pct: int, from: string}
     */
    public static function comps(object $property, float $radius = 5, int $days = 730, int $pct = self::OFFER_PCT): array
    {
        $facts = self::facts($property);
        $acres = $facts['acres'] ?? self::acres($property->lot_sqft);
        $address = trim($property->address_line.', '.implode(' ', array_filter([$property->city ? $property->city.',' : null, $property->state, $property->zip])), ' ,');
        // Realtor.com can read a street like "Michigan Ave" as a place: keep only sales in the lot's state and radius,
        // and if none are left, search around the ZIP instead.
        $near = fn (array $rows) => array_values(array_filter($rows, function ($s) use ($property, $radius) {
            if ($property->state && ! empty($s['state']) && strtoupper($s['state']) !== strtoupper($property->state)) {
                return false;
            }

            return ! ($property->lat && ! empty($s['lat'])) || Geo::miles((float) $property->lat, (float) $property->lng, (float) $s['lat'], (float) $s['lng']) <= $radius + 1;
        }));
        // Rural parcels often have no street address ("Parcel 02-503-003-00"): search the ZIP, town or county instead.
        $places = array_values(array_unique(array_filter([
            str_starts_with((string) $property->address_line, 'Parcel ') ? null : $address, $property->zip,
            $property->city && ! str_ends_with($property->city, ' County') ? $property->city.', '.$property->state : null,
            $property->county ? $property->county.', '.$property->state : null,
        ])));
        $sales = [];
        foreach ($places as $place) {
            if ($sales = $near(app(HomeHarvest::class)->comps($place, $radius, $days, 60, ['land']))) {
                break;
            }
        }
        $band = $acres ? self::band($acres) : null;
        $comps = [];
        $seen = [];
        foreach ($sales as $s) {
            $a = self::acres($s['lot_sqft'] ?? null);
            // One portfolio sale is recorded on every lot in it (same day, same price): count it once.
            $deal = $s['sold_date'].'|'.$s['sold_price'].'|'.($s['lot_sqft'] ?? '');
            if (! $a || ! $s['sold_price'] || isset($seen[$deal])) {
                continue;
            }
            $seen[$deal] = true;
            $miles = $property->lat && ! empty($s['lat']) ? Geo::miles((float) $property->lat, (float) $property->lng, (float) $s['lat'], (float) $s['lng']) : null;
            $in = ! $band || ($a >= $band[0] && ($band[1] === null || $a < $band[1]));
            $comps[] = ['address' => $s['address_line'], 'city' => $s['city'] ?? null, 'acres' => $a, 'sold_price' => (int) $s['sold_price'], 'sold_date' => $s['sold_date'],
                'per_acre' => (int) round($s['sold_price'] / $a), 'in_band' => $in, 'miles' => $miles !== null ? round($miles, 1) : null, 'lat' => $s['lat'] ?? null, 'lng' => $s['lng'] ?? null];
        }
        usort($comps, fn ($x, $y) => [$y['in_band'], $y['sold_date']] <=> [$x['in_band'], $x['sold_date']]);
        $used = array_values(array_filter($comps, fn ($c) => $c['in_band']));
        $perAcre = self::median(array_column($used, 'per_acre'));
        // Michigan assessed value (SEV) is half of market value by law: twice the SEV is a floor where comps are thin.
        $floor = ! empty($facts['sev']) ? (int) $facts['sev'] * 2 : ($property->assessed_value ? (int) $property->assessed_value * 2 : null);
        $fromComps = $perAcre && $acres ? (int) (round($perAcre * $acres / 100) * 100) : null;
        $market = $fromComps ?? $floor;
        $from = $fromComps ? count($used).' sold lots in '.($band ? self::bandLabel($band) : 'any size') : ($floor ? 'twice the assessed value (no comps in band)' : 'not known');
        $warning = null;
        // "Land" sales far above what the county says the lot is worth are usually lots sold with a new house on them.
        // Then the offer works from the county figure, and the comps stay on screen to check.
        if ($fromComps && $floor && $fromComps > $floor * 3) {
            $market = $floor;
            $from = 'twice the assessed value: the '.count($used).' sold lots nearby run '.round($fromComps / $floor, 1).'x higher, often lots sold with a new house';
            $warning = 'Sold land nearby averages $'.number_format($fromComps).' for a lot this size, far above the county value. Check the sales before offering more.';
        }

        return ['comps' => $comps, 'band' => $band ? self::bandLabel($band) : 'any size', 'used' => count($used), 'per_acre' => $perAcre, 'market_value' => $market,
            'comps_value' => $fromComps, 'floor' => $floor, 'offer' => self::offer($market, $pct), 'pct' => $pct, 'acres' => $acres, 'from' => $from, 'warning' => $warning];
    }

    public static function offer(?int $market, int $pct = self::OFFER_PCT): ?int
    {
        return $market ? (int) (round($market * max(1, min(100, $pct)) / 100 / 100) * 100) : null;
    }

    public static function median(array $values): ?int
    {
        $values = array_values(array_filter($values, fn ($v) => $v > 0));
        if (! $values) {
            return null;
        }
        sort($values);
        $m = intdiv(count($values), 2);

        return (int) round(count($values) % 2 ? $values[$m] : ($values[$m - 1] + $values[$m]) / 2);
    }

    /**
     * Owners of the parcels next to a lot on the county roll: same street, house numbers within 100 either side.
     * Neighbors buy land more than anyone else.
     */
    public static function adjacentOwners(object $property, int $span = 100, int $max = 12): array
    {
        if (! preg_match('/^\s*(\d+)\s+(.+)$/', (string) $property->address_line, $m) || ! $property->city) {
            return [];
        }
        $number = (int) $m[1];
        $street = WayneCountyAssessor::addressKey('1 '.$m[2]);
        $street = $street ? substr($street, 2) : null;
        $own = preg_replace('/\D/', '', (string) $property->apn);
        $out = [];
        foreach (app(WayneCountyAssessor::class)->parcels($property->city) as $parcel) {
            $key = WayneCountyAssessor::addressKey($parcel['address']);
            if (! $key || substr($key, strpos($key, ' ') + 1) !== $street) {
                continue;
            }
            $n = (int) strtok($key, ' ');
            $apn = preg_replace('/\D/', '', (string) $parcel['record']['apn']);
            if ($n === $number && $apn === $own || abs($n - $number) > $span || empty($parcel['record']['owner_names'])) {
                continue;
            }
            $mail = $parcel['record']['owner_mailing'] ?? [];
            $out[] = ['address' => $parcel['address'], 'distance' => abs($n - $number), 'owner' => BuyerFinder::display($parcel['record']['owner_names'][0]),
                'mailing' => trim(implode(', ', array_filter([$mail['line'] ?? null, $mail['city'] ?? null, trim(($mail['state'] ?? '').' '.($mail['zip'] ?? ''))]))),
                'vacant' => $parcel['record']['property_type'] === 'Land', 'apn' => $parcel['record']['apn']];
        }
        usort($out, fn ($a, $b) => $a['distance'] <=> $b['distance']);

        return array_slice($out, 0, $max);
    }

    /**
     * Who bought vacant land in a ZIP lately, from the county roll: the current owners of vacant parcels whose last
     * sale was in the window. Grouped by owner, most purchases first.
     */
    public static function recentBuyers(string $city, string $zip, int $months = 24): array
    {
        $since = now()->subMonths($months)->toDateString();
        $groups = [];
        foreach (app(WayneCountyAssessor::class)->parcels($city, WayneCountyAssessor::landClasses()) as $parcel) {
            $a = $parcel['record'];
            if ($a['zip'] !== $zip || ! $a['last_sale_date'] || $a['last_sale_date'] < $since || empty($a['owner_names'])) {
                continue;
            }
            $name = BuyerFinder::display($a['owner_names'][0]);
            $mail = $a['owner_mailing'] ?? [];
            $mailing = trim(implode(', ', array_filter([$mail['line'] ?? null, $mail['city'] ?? null, trim(($mail['state'] ?? '').' '.($mail['zip'] ?? ''))])));
            $key = md5(BuyerFinder::normalise($mailing ?: $name));
            $groups[$key] ??= ['key' => $key, 'name' => $name, 'company' => BuyerFinder::isCompany($name), 'mailing' => $mailing ?: null, 'state' => $mail['state'] ?? null,
                'purchases' => [], 'zips' => [$zip], 'states' => ['MI'], 'property_types' => ['Land']];
            $groups[$key]['purchases'][] = ['address' => $parcel['address'], 'date' => $a['last_sale_date'], 'price' => $a['last_sale_price'], 'acres' => self::acres($a['lot_sqft'])];
        }

        return collect($groups)->map(function ($g) {
            $prices = collect($g['purchases'])->pluck('price')->filter()->sort()->values();

            return $g + ['purchases_12m' => count($g['purchases']), 'purchases_3m' => 0, 'aliases' => [], 'tier' => count($g['purchases']) >= 3 ? 'hot' : (count($g['purchases']) === 2 ? 'warm' : 'cold'),
                'price_min' => $prices->first(), 'price_max' => $prices->last(), 'last_bought' => collect($g['purchases'])->max('date')];
        })->sortByDesc(fn ($g) => [count($g['purchases']), $g['last_bought']])->values()->all();
    }

    /**
     * A saved lot on the Wholesaling pipeline: company named for the address, the owner of record as the contact, and a
     * deal tagged land with the opening offer as its value. A lot already on a pipeline keeps its one deal.
     */
    public static function toPipeline(int $propertyId, ?int $offer, $user): array
    {
        $property = DB::table('re_properties')->find($propertyId);
        $pipeline = Wholesaling::pipeline();
        throw_unless($pipeline, \RuntimeException::class, 'This workspace has no Wholesaling pipeline. Turn on wholesaling in Real Estate settings first.');
        $lead = $property->opportunity_id ? DB::table('leads')->find($property->opportunity_id) : null;
        if (! $lead) {
            $name = trim($property->address_line.', '.implode(' ', array_filter([$property->city ? $property->city.',' : null, $property->state, $property->zip])), ' ,');
            $owners = json_decode((string) $property->owner_names, true) ?: [];
            $facts = self::facts($property);
            $context = new Context($user, ['read', 'write'], null, 'Land deal');
            $opportunity = ['title' => $name.' (land)', 'pipeline_id' => $pipeline->id, 'value' => (int) ($offer ?? 0), 'tags' => [self::PIPELINE_TAG]];
            $contact = ['name' => $owners ? BuyerFinder::display($owners[0]) : 'Owner of '.$property->address_line,
                'job_title' => mb_substr('Land owner'.(! empty($facts['acres']) ? ', '.$facts['acres'].' acres' : '').(count($owners) > 1 ? '; also on title: '.implode(', ', array_slice($owners, 1)) : ''), 0, 190)];
            $result = app(Companies::class)->create(['name' => $name, 'address' => $name, 'tags' => [self::PIPELINE_TAG], 'contact' => $contact, 'opportunity' => $opportunity], $context);
            if (! empty($result['duplicate'])) {
                $deal = app(Deals::class)->create($opportunity + ['company_id' => $result['id']], $context, false);
                $result = ['id' => $result['id'], 'contact_id' => DB::table('persons')->where('organization_id', $result['id'])->orderBy('id')->value('id'), 'opportunity_id' => $deal['id'] ?? null];
            }
            DB::table('re_properties')->where('id', $propertyId)->update(['organization_id' => $result['id'], 'person_id' => $result['contact_id'] ?? null,
                'opportunity_id' => $result['opportunity_id'] ?? null, 'saved_at' => now(), 'updated_at' => now()]);
            Wholesaling::distribute($propertyId, $result['id'], $result['contact_id'] ?? null, $result['opportunity_id'] ?? null);
            $lead = DB::table('leads')->find($result['opportunity_id'] ?? 0);
            $added = true;
        }
        throw_unless($lead, \RuntimeException::class, 'The deal could not be created.');
        $offer && self::remember($propertyId, ['offer' => $offer]);

        return ['deal_id' => $lead->id, 'added' => ! empty($added),
            'message' => ! empty($added) ? 'Added to Wholesaling, tagged land.' : 'Already on '.DB::table('lead_pipelines')->where('id', $lead->lead_pipeline_id)->value('name').'.'];
    }

    /**
     * Rows for a blind-offer letter mail merge: owner, mailing address, the lot, and the offer. Lots with no owner
     * mailing address are left out, as are ones with no offer and no value to work one out from.
     */
    public static function letterRows(array $ids, int $pct = self::OFFER_PCT): array
    {
        $rows = [];
        foreach (DB::table('re_properties')->whereIn('id', array_map('intval', $ids))->orderBy('address_line')->get() as $p) {
            $facts = self::facts($p);
            $mail = json_decode((string) $p->owner_mailing, true) ?: [];
            $owners = json_decode((string) $p->owner_names, true) ?: [];
            $line = $mail['line'] ?? $mail['addressLine1'] ?? null;
            $market = $facts['market_value'] ?? ($facts['sev'] ?? null ? $facts['sev'] * 2 : ($p->est_value ?: null));
            $offer = $facts['offer'] ?? self::offer($market ? (int) $market : null, $pct);
            if (! $line || ! $owners || ! $offer) {
                continue;
            }
            $rows[] = [
                'owner_name' => BuyerFinder::display($owners[0]), 'other_owners' => implode('; ', array_map([BuyerFinder::class, 'display'], array_slice($owners, 1))),
                'mail_address' => $line, 'mail_city' => $mail['city'] ?? '', 'mail_state' => $mail['state'] ?? '', 'mail_zip' => $mail['zip'] ?? $mail['zipCode'] ?? '',
                'property_address' => $p->address_line, 'property_city' => $p->city, 'property_state' => $p->state, 'property_zip' => $p->zip,
                'county' => $p->county, 'parcel_id' => $p->apn, 'acres' => $facts['acres'] ?? self::acres($p->lot_sqft), 'land_use' => $facts['use'] ?? '',
                'market_value' => $market ? (int) $market : '', 'offer_amount' => $offer, 'offer_pct' => $facts['offer'] ?? null ? round($offer / max(1, (int) $market) * 100) : $pct,
                'out_of_state_owner' => ($facts['out_of_state'] ?? null) ? 'yes' : '', 'tax_delinquent' => ! empty($facts['delinquent']) ? 'yes' : '',
            ];
        }

        return $rows;
    }
}
