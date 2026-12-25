<?php

namespace Webkul\Workspace\RealEstate\Estates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Everything a wholesaler needs on one property, for the lead page: facts with their source, money, the estate and its
 * people, the redemption deadline, an offer worksheet and a call script for an heir. Only stored values are shown;
 * a value no source has is null, and the view says where to look for it.
 */
class EstateFile
{
    public const SOURCES = [
        'wayne_assessor' => 'County roll 2026',
        'wayne_forfeit' => 'Forfeiture list',
        'census' => 'Census geocoder',
        'manual' => 'Typed in the CRM',
        'rentcast' => 'RentCast',
        'homeharvest' => 'Public listings',
    ];

    public const LINKS = [
        'treasurer' => 'https://www.waynecountymi.gov/Government/Elected-Officials/Treasurer',
        'deeds' => 'https://www.waynecountymi.gov/Government/Elected-Officials/Register-of-Deeds',
        'probate' => 'https://www.wcpc.us/',
        'assessment' => WayneCountyAssessor::PAGE,
    ];

    public static function forOrganization(int $organizationId, ?Carbon $now = null): ?array
    {
        $p = DB::table('re_properties')->where('organization_id', $organizationId)->where('is_demo', false)->orderBy('id')->first();
        if (! $p) {
            return null;
        }
        $now ??= now();
        $events = DB::table('re_property_events')->where('property_id', $p->id)->orderByDesc('event_date')->get()
            ->map(function ($e) {
                $e->data = json_decode((string) $e->data, true) ?: [];

                return $e;
            });
        $forfeit = $events->firstWhere('kind', 'tax_forfeiture');
        $assessment = $events->firstWhere('kind', 'assessment');
        $fields = json_decode((string) $p->fields, true) ?: [];
        $extra = $assessment?->data ?? [];
        $estate = $forfeit?->data ?? [];
        $owners = json_decode((string) $p->owner_names, true) ?: [];
        $mailing = json_decode((string) $p->owner_mailing, true) ?: [];
        $deadline = ! empty($estate['redeem_by']) ? Carbon::parse($estate['redeem_by'])->endOfDay() : null;
        $people = DB::table('persons')->where('organization_id', $organizationId)->orderBy('id')->get(['id', 'name', 'job_title', 'contact_numbers']);

        $source = fn (string $field) => isset($fields[$field]['source']) ? (self::SOURCES[$fields[$field]['source']] ?? $fields[$field]['source']) : null;
        $fact = fn (string $label, $value, ?string $field = null, ?string $from = null) => ['label' => $label, 'value' => $value, 'source' => $from ?? ($field ? $source($field) : null)];
        $roll = self::SOURCES['wayne_assessor'];

        $decedent = $estate['decedent'] ?? null;
        $ownerOfRecord = $owners ? implode(' & ', $owners) : null;

        return [
            'property' => $p,
            'address' => trim($p->address_line.', '.$p->city.', '.$p->state.($p->zip ? ' '.$p->zip : '')),
            'maps' => self::maps($p),
            'facts' => [
                $fact('Type', trim(($p->property_type ?? '').(! empty($extra['style']) ? ' · '.ucwords(strtolower($extra['style'])) : '')) ?: null, 'property_type'),
                $fact('Beds', $p->beds !== null ? rtrim(rtrim((string) $p->beds, '0'), '.') : null, 'beds'),
                $fact('Baths', $p->baths !== null ? rtrim(rtrim((string) $p->baths, '0'), '.') : null, 'baths'),
                $fact('Living area', $p->sqft ? number_format($p->sqft).' sq ft' : null, 'sqft'),
                $fact('Basement', ! empty($extra['basement_sqft']) ? number_format($extra['basement_sqft']).' sq ft' : null, null, ! empty($extra['basement_sqft']) ? $roll : null),
                $fact('Garage', ! empty($extra['garage_sqft']) ? number_format($extra['garage_sqft']).' sq ft'.(! empty($extra['garage']) ? ' · '.$extra['garage'] : '') : null, null, ! empty($extra['garage_sqft']) ? $roll : null),
                $fact('Year built', $p->year_built, 'year_built'),
                $fact('Lot', $p->lot_sqft ? number_format($p->lot_sqft).' sq ft ('.round($p->lot_sqft / 43560, 2).' ac)' : null, 'lot_sqft'),
                $fact('Heat', $extra['heat'] ?? null, null, ! empty($extra['heat']) ? $roll : null),
                $fact('Parcel', $p->apn, 'apn'),
            ],
            'money' => [
                $fact('County market value estimate', $p->est_value, 'est_value'),
                $fact('Assessed value (SEV)', $p->assessed_value, 'assessed_value'),
                $fact('Taxable value', $extra['taxable_value'] ?? null, null, isset($extra['taxable_value']) ? $roll : null),
                $fact('Last sale', $p->last_sale_price, 'last_sale_price'),
                $fact('Back taxes to redeem', null),
            ],
            'last_sale_date' => $p->last_sale_date,
            'homestead' => $extra['homestead_pct'] ?? null,
            'condition' => $extra['condition_depreciation_pct'] ?? null,
            'legal' => $extra['legal'] ?? null,
            'estate' => $estate ? [
                'decedent' => $decedent,
                'heirs' => $estate['heirs'] ?? [],
                'free_and_clear' => $estate['free_and_clear'] ?? 'unknown',
                'liens_named' => $estate['liens_named'] ?? null,
                'notes' => $estate['notes'] ?? null,
                'list_score' => $estate['list_score'] ?? null,
                'list' => $estate['label'] ?? null,
                'published' => $estate['published'] ?? null,
                'via' => $estate['via'] ?? null,
            ] : null,
            'owner_of_record' => $ownerOfRecord,
            'owner_mailing' => $mailing ? trim(implode(', ', array_filter([ucwords(strtolower($mailing['line'] ?? '')), ucwords(strtolower($mailing['city'] ?? '')), trim(($mailing['state'] ?? '').' '.($mailing['zip'] ?? ''))]))) : null,
            'business' => rescue(fn () => app(Tenancy::class)->current()?->name, null, false) ?: config('app.name'),
            'owner_differs' => $decedent && $ownerOfRecord && ! self::namesOverlap($decedent, $ownerOfRecord),
            'deadline' => $deadline ? ['date' => $deadline, 'days' => (int) max(0, $now->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false)), 'passed' => $now->gt($deadline)] : null,
            'people' => $people,
            'offer' => ['arv' => $p->est_value, 'arv_source' => $source('est_value'), 'percent' => 70],
            'script' => $estate ? self::script($p, $estate, $deadline, $now) : null,
            'links' => self::LINKS,
        ];
    }

    /** Free map links (no key): the map pin and Street View at the point, or a search by address. */
    public static function maps(object $p): array
    {
        $address = urlencode(trim($p->address_line.', '.$p->city.', '.$p->state.' '.($p->zip ?? '')));
        if ($p->lat !== null && $p->lng !== null) {
            return ['map' => 'https://www.google.com/maps/search/?api=1&query='.$p->lat.','.$p->lng,
                'street' => 'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint='.$p->lat.','.$p->lng];
        }

        return ['map' => 'https://www.google.com/maps/search/?api=1&query='.$address, 'street' => null];
    }

    /** True when any surname-length word of the decedent appears in the owner of record. */
    public static function namesOverlap(string $decedent, string $owner): bool
    {
        $owner = strtoupper($owner);
        foreach (preg_split('/[^A-Z]+/', strtoupper($decedent), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (strlen($word) >= 4 && str_contains($owner, $word)) {
                return true;
            }
        }

        return false;
    }

    /** A first call to an heir: respectful, short, honest about who is calling and why, and about the deadline. */
    public static function script(object $p, array $estate, ?Carbon $deadline, Carbon $now): array
    {
        $heir = $estate['heirs'][0] ?? null;
        $first = $heir ? explode(' ', $heir)[0] : null;
        $decedent = $estate['decedent'] ?? 'the owner';
        $street = $p->address_line;
        $date = $deadline?->format('F j, Y');
        $days = $deadline ? max(0, (int) $now->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false)) : null;

        return [
            ['step' => 'Open', 'say' => 'Hi'.($first ? ' '.$first : '').", this is {you} with {company}. I'm calling about the house on {$street}. Is now an okay time for a couple of minutes?"],
            ['step' => 'Respect', 'say' => "First, I'm sorry for your loss. I understand {$decedent} passed, and I know dealing with a house on top of that is a lot."],
            ['step' => 'Why you are calling', 'say' => 'The house is on the Wayne County forfeiture list for unpaid property taxes.'.($date ? " If the taxes aren't paid by {$date}".($days !== null ? " (about {$days} days from now)" : '').', the county takes the title and sells it at auction. After that, the family would have to file a claim with the county to get back any money left over.' : '').' I wanted to make sure you knew, and see if I can help.'],
            ['step' => 'Find out where they stand', 'say' => 'Has anyone opened probate or been named to handle the estate? Is anyone living in the house? Are there other family members who would need to agree?'],
            ['step' => 'Offer options', 'say' => 'There are a few ways this can go: the family pays the taxes and keeps it, lists it with an agent, or sells it as-is for cash, quickly, and the back taxes get paid at closing. We buy houses as-is, so nobody has to clean it out or fix anything.'],
            ['step' => 'Next step', 'say' => "Would it help if I took a look at the house and gave you a no-obligation number in writing? There's no cost, and you can share it with the family before anyone decides anything."],
            ['step' => 'If not interested', 'say' => "Totally understand. Would it be okay if I checked back closer to the deadline, just in case? And if you'd rather I don't call again, I'll take you off my list right now."],
        ];
    }
}
