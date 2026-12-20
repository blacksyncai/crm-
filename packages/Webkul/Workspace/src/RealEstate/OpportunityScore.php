<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Carbon;

/**
 * An explainable score from property and transaction facts and the workspace's buy box. It never uses people's
 * characteristics, demographics or inferred circumstances, and it is a prioritisation aid, not a prediction that anyone will sell.
 */
class OpportunityScore
{
    public const KEY_FIELDS = ['last_sale_date', 'last_sale_price', 'est_value', 'property_type', 'beds', 'sqft', 'year_built', 'owner_occupied', 'listing_status'];

    public static function score(object $p, array $buyBox = [], ?Carbon $now = null): array
    {
        $now ??= now();
        $points = 0;
        $reasons = [];
        $unknowns = [];
        $add = function (int $value, string $text, string $field) use (&$points, &$reasons) {
            $points += $value;
            $reasons[] = ['points' => $value, 'text' => $text, 'field' => $field];
        };

        if ($p->last_sale_date) {
            $years = (int) Carbon::parse($p->last_sale_date)->diffInYears($now);
            match (true) {
                $years >= 15 => $add(20, "Last recorded sale {$years} years ago", 'last_sale_date'),
                $years >= 10 => $add(15, "Last recorded sale {$years} years ago", 'last_sale_date'),
                $years >= 7 => $add(8, "Last recorded sale {$years} years ago", 'last_sale_date'),
                default => null,
            };
        } else {
            $unknowns[] = 'Last sale date';
        }

        if ($p->est_value && $p->last_sale_price) {
            $gain = ($p->est_value - $p->last_sale_price) / max(1, $p->last_sale_price);
            if ($gain >= 0.5) {
                $add(15, 'Estimated value is '.round($gain * 100).'% above the last recorded sale price (loan balance unknown, so this is not equity)', 'est_value');
            } elseif ($gain >= 0.25) {
                $add(8, 'Estimated value is '.round($gain * 100).'% above the last recorded sale price (not equity)', 'est_value');
            }
        } elseif (! $p->est_value) {
            $unknowns[] = 'Estimated value';
        }

        if ($p->owner_occupied === false || $p->owner_occupied === 0) {
            $add(15, 'Owner mailing address differs from the property (reported absentee owner)', 'owner_occupied');
        } elseif ($p->owner_occupied === null) {
            $unknowns[] = 'Owner occupancy';
        }

        if (in_array($p->listing_status, ['expired', 'withdrawn', 'canceled'], true)) {
            $add(15, 'Listing '.$p->listing_status.($p->listing_as_of ? ' (as of '.Carbon::parse($p->listing_as_of)->toDateString().')' : ''), 'listing_status');
        } elseif ($p->listing_status === 'active') {
            $add(3, 'Currently listed for sale', 'listing_status');
        }

        if (in_array($p->owner_type, ['organization', 'trust'], true)) {
            $add(5, 'Owned by '.($p->owner_type === 'trust' ? 'a trust' : 'a company or LLC'), 'owner_type');
        }

        $price = $p->list_price ?: $p->est_value;
        if (! empty($buyBox['max_price']) && $price) {
            $price <= $buyBox['max_price'] ? $add(10, 'Within your buy box price ($'.number_format($buyBox['max_price']).' max)', 'est_value')
                : $add(-15, 'Above your buy box price', 'est_value');
        }
        if (! empty($buyBox['property_types']) && $p->property_type) {
            in_array($p->property_type, $buyBox['property_types'], true) ? $add(5, 'Property type is in your buy box', 'property_type') : $add(-10, 'Property type is outside your buy box', 'property_type');
        }

        $known = count(array_filter(self::KEY_FIELDS, fn ($f) => isset($p->{$f}) && $p->{$f} !== null && $p->{$f} !== ''));
        $completeness = round($known / count(self::KEY_FIELDS), 2);
        $score = (int) max(0, min(100, round(max(0, $points) * (0.6 + 0.4 * $completeness))));

        return ['score' => $score, 'band' => $score >= 45 ? 'high' : ($score >= 20 ? 'medium' : 'low'), 'reasons' => $reasons, 'unknowns' => $unknowns,
            'completeness' => $completeness, 'note' => 'Prioritisation aid from property facts only. It does not predict that an owner wants to sell.'];
    }
}
