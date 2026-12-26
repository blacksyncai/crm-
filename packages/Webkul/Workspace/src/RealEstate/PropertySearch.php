<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Filters for the map and the list. Both use the same query, so the map and the table always agree.
 * MySQL has no PostGIS here: areas use an indexed bounding box, then an exact point-in-polygon check in PHP.
 */
class PropertySearch
{
    public const TYPES = ['Single Family', 'Condo', 'Townhouse', 'Multi-Family', 'Manufactured', 'Land', 'Apartment'];

    public const LISTING = ['active', 'pending', 'sold', 'withdrawn', 'expired', 'canceled', 'off_market'];

    /**
     * One-tap lists that need no marking: worked out from what the property records already say.
     * "Likely high equity" is an estimate: owned 10+ years and worth 1.5x what was paid. Mortgage balances aren't in the data.
     */
    public const QUICK = [
        'absentee' => 'Absentee owners',
        'high_equity' => 'Likely high equity',
        'long_owned' => 'Owned 15+ years',
        'stale' => 'Stale listings (90+ days)',
        'expired' => 'Expired & withdrawn',
        'company' => 'Owned by a company',
        // Land lists (shown under Land): vacant classes on the county roll.
        'land_vacant' => 'Vacant land',
        'land_out_of_state' => 'Out-of-state land owners',
        'land_delinquent' => 'Delinquent land',
        'land_inherited' => 'Inherited land',
    ];

    public const LAND_QUICK = ['land_vacant', 'land_out_of_state', 'land_delinquent', 'land_inherited'];

    public const LAND_USES = ['agricultural' => 'Agricultural', 'commercial' => 'Commercial', 'industrial' => 'Industrial', 'residential' => 'Residential', 'timber' => 'Timber'];

    /** Land use as recorded under fields.land.use. */
    protected const LAND_USE_SQL = "JSON_UNQUOTE(JSON_EXTRACT(p.fields, '$.land.use'))";

    public static function filters(array $in): array
    {
        $num = fn ($key) => isset($in[$key]) && is_numeric($in[$key]) ? (float) $in[$key] : null;
        $bbox = array_map('floatval', array_slice(explode(',', (string) ($in['bbox'] ?? '')), 0, 4));

        return array_filter([
            'bbox' => count($bbox) === 4 && $bbox[0] < $bbox[2] && $bbox[1] < $bbox[3] ? $bbox : null,
            'q' => isset($in['q']) ? mb_substr(trim((string) $in['q']), 0, 120) : null,
            'type' => array_values(array_intersect((array) ($in['type'] ?? []), self::TYPES)) ?: null,
            'min_value' => $num('min_value'), 'max_value' => $num('max_value'),
            'min_beds' => $num('min_beds'),
            'sold_within' => $num('sold_within'), 'held_min' => $num('held_min'),
            'listing' => array_values(array_intersect((array) ($in['listing'] ?? []), self::LISTING)) ?: null,
            'absentee' => ! empty($in['absentee']) ?: null,
            'crm' => in_array($in['crm'] ?? null, ['saved', 'unsaved'], true) ? $in['crm'] : null,
            'list' => isset($in['list']) && is_numeric($in['list']) ? (int) $in['list'] : null,
            'unknown' => ! empty($in['unknown']) ?: null,
            'sample' => ! empty($in['sample']) ?: null,
            'distress' => isset($in['distress']) && isset(Wholesaling::MARKERS[$in['distress']]) ? $in['distress'] : null,
            'quick' => in_array($in['quick'] ?? null, array_keys(self::QUICK), true) ? $in['quick'] : null,
            'land' => ! empty($in['land']) ?: null,
            'min_acres' => $num('min_acres'), 'max_acres' => $num('max_acres'), 'max_per_acre' => $num('max_per_acre'),
            'land_use' => array_values(array_intersect((array) ($in['land_use'] ?? []), array_keys(self::LAND_USES))) ?: null,
            'out_of_state' => ! empty($in['out_of_state']) ?: null,
            'delinquent' => ! empty($in['delinquent']) ?: null,
            'inherited' => ! empty($in['inherited']) ?: null,
            'company_owner' => ! empty($in['company_owner']) ?: null,
            'free_clear' => ! empty($in['free_clear']) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public static function query(array $f): Builder
    {
        $q = DB::table('re_properties as p');
        // Sample data is only ever shown when asked for, and then only sample data.
        $q->where('p.is_demo', ! empty($f['sample']));
        $unknown = ! empty($f['unknown']);
        $range = function (string $column, ?float $min, ?float $max) use ($q, $unknown) {
            if ($min === null && $max === null) {
                return;
            }
            $q->where(function ($w) use ($column, $min, $max, $unknown) {
                $w->where(function ($r) use ($column, $min, $max) {
                    $min !== null && $r->whereRaw("$column >= ?", [$min]);
                    $max !== null && $r->whereRaw("$column <= ?", [$max]);
                });
                $unknown && $w->orWhereRaw("$column IS NULL");
            });
        };

        if (! empty($f['bbox'])) {
            [$w, $s, $e, $n] = $f['bbox'];
            $q->whereBetween('p.lat', [$s, $n])->whereBetween('p.lng', [$w, $e]);
        }
        if (! empty($f['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%';
            // A full typed address ("2792 Ashcombe Dr, Ann Arbor, MI 48105") matches on its street part too.
            $street = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim(explode(',', $f['q'])[0])).'%';
            $q->where(fn ($w) => $w->where('p.address_line', 'like', $term)->orWhere('p.address_line', 'like', $street)->orWhere('p.zip', 'like', $term)->orWhere('p.city', 'like', $term)->orWhere('p.apn', 'like', $term)->orWhere('p.county', 'like', $term));
        }
        if (! empty($f['type'])) {
            $q->where(fn ($w) => $unknown ? $w->whereIn('p.property_type', $f['type'])->orWhereNull('p.property_type') : $w->whereIn('p.property_type', $f['type']));
        }
        $range('COALESCE(p.list_price, p.est_value)', $f['min_value'] ?? null, $f['max_value'] ?? null);
        $range('p.beds', $f['min_beds'] ?? null, null);
        if (! empty($f['sold_within'])) {
            $q->where(fn ($w) => $unknown ? $w->where('p.last_sale_date', '>=', now()->subMonths((int) $f['sold_within'])->toDateString())->orWhereNull('p.last_sale_date')
                : $w->where('p.last_sale_date', '>=', now()->subMonths((int) $f['sold_within'])->toDateString()));
        }
        if (! empty($f['held_min'])) {
            $q->where(fn ($w) => $unknown ? $w->where('p.last_sale_date', '<=', now()->subYears((int) $f['held_min'])->toDateString())->orWhereNull('p.last_sale_date')
                : $w->where('p.last_sale_date', '<=', now()->subYears((int) $f['held_min'])->toDateString()));
        }
        if (! empty($f['listing'])) {
            $q->where(fn ($w) => $unknown ? $w->whereIn('p.listing_status', $f['listing'])->orWhereNull('p.listing_status') : $w->whereIn('p.listing_status', $f['listing']));
        }
        if (! empty($f['absentee'])) {
            $q->where(fn ($w) => $unknown ? $w->where('p.owner_occupied', false)->orWhereNull('p.owner_occupied') : $w->where('p.owner_occupied', false));
        }
        if (($f['crm'] ?? null) === 'saved') {
            $q->whereNotNull('p.saved_at');
        } elseif (($f['crm'] ?? null) === 'unsaved') {
            $q->whereNull('p.saved_at');
        }
        if (! empty($f['distress'])) {
            $q->whereNotNull('p.distress->'.$f['distress']);
        }
        if (! empty($f['land']) || in_array($f['quick'] ?? null, self::LAND_QUICK, true)) {
            $q->where('p.property_type', 'Land');
        }
        $range('p.lot_sqft / 43560', $f['min_acres'] ?? null, $f['max_acres'] ?? null);
        if (isset($f['max_per_acre'])) {
            $q->whereRaw('p.lot_sqft > 0 AND COALESCE(p.list_price, p.est_value) / (p.lot_sqft / 43560) <= ?', [$f['max_per_acre']]);
        }
        if (! empty($f['land_use'])) {
            $q->whereIn(DB::raw(self::LAND_USE_SQL), $f['land_use']);
        }
        ! empty($f['out_of_state']) && $q->whereNotNull('p.distress->out_of_state');
        ! empty($f['delinquent']) && $q->whereNotNull('p.distress->tax_delinquent');
        ! empty($f['inherited']) && $q->where(fn ($w) => $w->whereNotNull('p.distress->inherited')->orWhereNotNull('p.distress->probate'));
        ! empty($f['company_owner']) && $q->where('p.owner_type', 'organization');
        // "No mortgage holder": only where a list says so (the forfeited list notes free and clear). Loans aren't on the free roll.
        ! empty($f['free_clear']) && $q->whereExists(fn ($e) => $e->from('re_property_events as fe')->whereColumn('fe.property_id', 'p.id')
            ->where('fe.kind', 'tax_forfeiture')->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(fe.data, '$.free_and_clear')) = 'yes'"));
        match ($f['quick'] ?? null) {
            'absentee' => $q->where('p.owner_occupied', false),
            'high_equity' => $q->where('p.last_sale_date', '<=', now()->subYears(10)->toDateString())->where('p.last_sale_price', '>', 0)
                ->whereRaw('p.est_value >= p.last_sale_price * 1.5'),
            'long_owned' => $q->where('p.last_sale_date', '<=', now()->subYears(15)->toDateString()),
            'stale' => $q->where('p.listing_status', 'active')->where('p.listed_at', '<=', now()->subDays(90)->toDateString()),
            'expired' => $q->whereIn('p.listing_status', ['expired', 'withdrawn', 'canceled']),
            'company' => $q->where('p.owner_type', 'organization'),
            'land_out_of_state' => $q->whereNotNull('p.distress->out_of_state'),
            'land_delinquent' => $q->whereNotNull('p.distress->tax_delinquent'),
            'land_inherited' => $q->where(fn ($w) => $w->whereNotNull('p.distress->inherited')->orWhereNotNull('p.distress->probate')),
            default => null,
        };
        if (! empty($f['list'])) {
            $q->whereExists(fn ($e) => $e->from('re_list_members')->whereColumn('re_list_members.property_id', 'p.id')->where('re_list_members.list_id', $f['list']));
        }

        return $q;
    }

    /** Ids inside a polygon ring of [lng, lat] points, using the bounding box first. */
    public static function inArea(array $f, array $ring, int $max = 5000): array
    {
        [$w, $s, $e, $n] = Geo::bounds($ring);
        $ids = [];
        foreach (self::query(['bbox' => [$w, $s, $e, $n]] + $f)->whereNotNull('p.lat')->select('p.id', 'p.lat', 'p.lng')->orderBy('p.id')->cursor() as $row) {
            if (Geo::contains($ring, (float) $row->lng, (float) $row->lat)) {
                $ids[] = $row->id;
                if (count($ids) >= $max) {
                    break;
                }
            }
        }

        return $ids;
    }
}
