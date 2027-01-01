<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Ai\AiException;
use Webkul\Workspace\Ai\Mistral;

/**
 * Swarm analysis: pull many listings in an area at once and give each a quick wholesale read
 * (ARV, rough repairs, max offer at a % of ARV, spread against the asking price, motivation
 * signs from the listing). Every figure is an estimate from listing data, never a fact.
 * Nothing here is saved: results live in the cache until someone saves a property.
 */
class Swarm
{
    /** Repair cost per square foot by level. Starting points only, editable on the property. */
    public const REHAB = ['light' => 15, 'medium' => 30, 'heavy' => 50];

    /**
     * Repairs never run past this share of the after-repair value. Flat $/sqft rates fit pricier markets; on a $64k
     * Detroit house "heavy" at $50/sqft would cost nearly what the house is worth and zero out every offer.
     */
    public const REHAB_CAP = ['light' => 10, 'medium' => 25, 'heavy' => 40];

    public const OFFER_PCT = 70;

    /** Words in a listing that usually mean work is needed or the seller wants out. */
    protected const HEAVY = '/\b(tlc|handyman|fixer|fixer[- ]upper|as[- ]is|needs? (work|updating|updates|repairs?|rehab|tlc)|investor special|investors? (welcome|take note)|cash only|cash buyers?|rehab|gut|fire damage|water damage|foundation (issue|problem|repair)s?|bring your (tools|vision)|sweat equity)\b/i';

    protected const MOTIVATED = '/\b(motivated|must sell|priced to sell|bring (all )?offers|price (reduced|improved|drop)|reduced|estate sale|probate|relocat\w*|vacant|sold as[- ]is|quick (close|sale)|all offers)\b/i';

    /**
     * The quick wholesale read for one normalised Realtor.com record.
     *
     * @return array<string, mixed>
     */
    /** The house photo for a property row: the first listing photo kept from Swarm, if any. */
    public static function photo(?object $property): ?string
    {
        $fields = $property ? (json_decode((string) ($property->fields ?? ''), true) ?: []) : [];
        $url = $fields['swarm']['photos'][0] ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    /**
     * House photos for deals on a board, keyed by deal id.
     *
     * @param  array<int, int>  $dealIds
     * @return array<int, string>
     */
    public static function photosForDeals(array $dealIds): array
    {
        if (! $dealIds) {
            return [];
        }

        return rescue(fn () => DB::table('re_properties')->whereIn('opportunity_id', $dealIds)->whereNotNull('fields')->orderBy('id')->get(['opportunity_id', 'fields'])
            ->mapWithKeys(fn ($p) => ($url = self::photo($p)) ? [(int) $p->opportunity_id => $url] : [])->all(), [], false);
    }

    public static function deal(array $r, string $market): array
    {
        $listing = (array) ($r['listing'] ?? []);
        $price = $listing['price'] ?? null;
        $text = (string) ($r['description'] ?? '');
        $level = self::level($r);
        $arv = $r['estimate'] ?? null;
        $arvFrom = $arv ? 'Realtor.com estimate' : null;
        if (! $arv && $price) {
            $arv = (int) $price;
            $arvFrom = 'asking price (no estimate yet)';
        }
        $rehab = self::rehab($level, $r['sqft'] ? (int) $r['sqft'] : null, $arv ? (int) $arv : null);
        $max = self::maxOffer($arv, $rehab, self::OFFER_PCT);
        $signals = self::signals($r);

        return [
            'key' => self::key($r), 'market' => $market,
            'address' => $r['address_line'], 'city' => $r['city'], 'state' => $r['state'], 'zip' => $r['zip'],
            'full' => trim($r['address_line'].', '.$r['city'].', '.$r['state'].' '.$r['zip']),
            'lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
            'beds' => $r['beds'] !== null ? (float) $r['beds'] : null, 'baths' => $r['baths'], 'sqft' => $r['sqft'], 'year_built' => $r['year_built'],
            'status' => $listing['status'] ?? null, 'price' => $price, 'days_on_market' => $listing['days_on_market'] ?? null, 'url' => $listing['url'] ?? null,
            'photos' => array_slice((array) ($r['photos'] ?? []), 0, 16), 'description' => $text ?: null,
            'arv' => $arv, 'arv_from' => $arvFrom, 'rehab_level' => $level, 'rehab' => $rehab, 'max_offer' => $max,
            'spread' => $max !== null && $price ? $max - (int) $price : null,
            'per_sqft' => $arv && $r['sqft'] ? (int) round($arv / $r['sqft']) : null,
            'signals' => $signals, 'last_sale_price' => $r['last_sale_price'] ?? null, 'last_sale_date' => $r['last_sale_date'] ?? null,
            // Without a size there is no repair figure, so the max offer is too rosy: rank those last.
            'score' => self::score($price, $max, $signals) - ($r['sqft'] ? 0 : 200),
        ];
    }

    /** Repair estimate: the $/sqft rate for the level, held under that level's share of the ARV. */
    public static function rehab(string $level, ?int $sqft, ?int $arv): ?int
    {
        if (! $sqft) {
            return null;
        }
        $byArea = self::REHAB[$level] * $sqft;
        $cap = $arv ? $arv * self::REHAB_CAP[$level] / 100 : $byArea;

        return (int) round(min($byArea, $cap), -2);
    }

    public static function maxOffer(?int $arv, ?int $rehab, int $pct): ?int
    {
        return $arv ? max(0, (int) round($arv * $pct / 100 - ($rehab ?? 0), -2)) : null;
    }

    /** Light, medium or heavy, from the listing's own words and the age of the house. */
    public static function level(array $r): string
    {
        $text = (string) ($r['description'] ?? '');
        if (preg_match(self::HEAVY, $text) || in_array($r['listing']['status'] ?? null, ['expired', 'withdrawn'], true) && (int) ($r['year_built'] ?? 2000) < 1970) {
            return 'heavy';
        }
        if ((int) ($r['year_built'] ?? 0) >= 2005) {
            return 'light';
        }

        return 'medium';
    }

    /** @return array<int, string> short, plain reasons this one may be worth a call */
    public static function signals(array $r): array
    {
        $out = [];
        $listing = (array) ($r['listing'] ?? []);
        $text = (string) ($r['description'] ?? '');
        if (preg_match(self::HEAVY, $text, $m)) {
            $out[] = 'Listing says "'.strtolower($m[0]).'"';
        }
        if (preg_match(self::MOTIVATED, $text, $m)) {
            $out[] = 'Seller may be motivated ("'.strtolower($m[0]).'")';
        }
        if ((int) ($listing['days_on_market'] ?? 0) >= 90) {
            $out[] = $listing['days_on_market'].' days on market';
        }
        if (in_array($listing['status'] ?? null, ['expired', 'withdrawn'], true)) {
            $out[] = 'Listing '.$listing['status'].': off market now';
        }
        if (! empty($r['foreclosure'])) {
            $out[] = 'Foreclosure';
        }

        return array_slice($out, 0, 3);
    }

    protected static function score(?int $price, ?int $max, array $signals): float
    {
        $spread = $price && $max !== null ? ($max - $price) / max(1, $price) : -0.5;

        return round(max(-1, min(1, $spread)) * 100 + count($signals) * 12, 1);
    }

    public static function key(array $r): string
    {
        return substr(sha1(strtolower(($r['provider_id'] ?? '').'|'.$r['address_line'].'|'.$r['zip'])), 0, 16);
    }

    /** Keep a run's deals so a card can be opened, estimated or saved later without asking Realtor.com again. */
    public static function remember(array $deals): void
    {
        foreach ($deals as $deal) {
            Cache::put('swarm:deal:'.$deal['key'], $deal, now()->addHours(12));
        }
    }

    public static function find(string $key): ?array
    {
        return preg_match('/^[a-f0-9]{16}$/', $key) ? Cache::get('swarm:deal:'.$key) : null;
    }

    /**
     * ARV from sold comps: the median price per square foot of the ones kept, times this house's size.
     *
     * @param  array<int, array>  $comps
     */
    public static function arvFromComps(?int $sqft, array $comps): ?int
    {
        $per = collect($comps)->filter(fn ($c) => ($c['sold_price'] ?? 0) > 0 && ($c['sqft'] ?? 0) > 300)->map(fn ($c) => $c['sold_price'] / $c['sqft'])->sort()->values();
        if (! $sqft || $per->isEmpty()) {
            return null;
        }
        $mid = intdiv($per->count(), 2);
        $median = $per->count() % 2 ? $per[$mid] : ($per[$mid - 1] + $per[$mid]) / 2;

        return (int) round($median * $sqft, -3);
    }

    /** Distance in miles between two points (for "0.4 mi" on comps). */
    public static function miles(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): ?float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return null;
        }
        $rad = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $rad / 2) ** 2 + cos($lat1 * $rad) * cos($lat2 * $rad) * sin(($lng2 - $lng1) * $rad / 2) ** 2;

        return round(3958.8 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }

    /**
     * Rough repair list from the listing photos and description, by an AI vision model. A starting
     * point for a walkthrough, never a bid: the answer says so and carries its own confidence.
     *
     * @return array{items: array<int, array>, total: int, confidence: int, summary: string, photos: int}
     */
    public static function repairs(array $deal, Mistral $ai): array
    {
        $photos = array_slice($deal['photos'] ?? [], 0, 8);
        throw_unless($photos || ! empty($deal['description']), AiException::class, 'This listing has no photos or description to estimate from.');

        return Cache::remember('swarm:repairs:'.$deal['key'], now()->addDays(7), function () use ($deal, $photos, $ai) {
            $content = [['type' => 'text', 'text' => "You estimate rehab costs for a real estate wholesaler from listing photos.\n"
                .'House: '.$deal['full'].', '.($deal['beds'] ?? '?').' bd, '.($deal['baths'] ?? '?').' ba, '.($deal['sqft'] ?? '?').' sqft, built '.($deal['year_built'] ?? 'unknown').".\n"
                .'Listing description: '.mb_substr((string) ($deal['description'] ?? 'none'), 0, 1200)."\n\n"
                ."Look at each photo. List only the items you can see or that the description names that need work, with a typical US contractor cost for this size of house.\n"
                ."Use these areas where they fit: Kitchen, Bathroom, Flooring, Interior paint, Exterior paint, Roof, Windows, HVAC, Electrical, Plumbing, Driveway, Porch/steps, Landscaping, Foundation, Cleanout.\n"
                .'Answer with JSON only: {"items":[{"area":"Kitchen","condition":"Needs replacement|Needs repair|Poor|Dated|Fair","note":"what you saw, under 12 words","cost":3200,"photo":1}],"confidence":0-100,"summary":"one sentence: overall level (light, medium or heavy rehab) and the main cost drivers"}'
                ."\nphoto is the 1-based number of the photo that shows it, or null. Do not invent items you cannot see. If the photos look move-in ready, return few or no items."]];
            foreach ($photos as $url) {
                $content[] = ['type' => 'image_url', 'image_url' => $url];
            }
            $raw = $ai->chat([['role' => 'user', 'content' => $content]], ['model' => config('workspace.ai.vision_model') ?: (str_contains((string) config('workspace.ai.url'), 'mistral') ? 'mistral-small-latest' : config('workspace.ai.model')), 'max_tokens' => 1400, 'temperature' => 0.2, 'response_format' => ['type' => 'json_object']]);
            $json = json_decode(preg_replace('/^```(?:json)?|```$/m', '', trim($raw)), true);
            throw_unless(is_array($json) && isset($json['items']) && is_array($json['items']), AiException::class, 'The repair estimate came back unreadable. Try again.');
            $items = collect($json['items'])->filter(fn ($i) => is_array($i) && ! empty($i['area']) && is_numeric($i['cost'] ?? null))
                ->map(fn ($i) => ['area' => mb_substr((string) $i['area'], 0, 40), 'condition' => mb_substr((string) ($i['condition'] ?? ''), 0, 30), 'note' => mb_substr((string) ($i['note'] ?? ''), 0, 120),
                    'cost' => (int) round(max(0, min(250000, (float) $i['cost'])), -2), 'photo' => is_numeric($i['photo'] ?? null) && $i['photo'] >= 1 && $i['photo'] <= count($photos) ? $photos[(int) $i['photo'] - 1] : null])
                ->take(20)->values()->all();

            return ['items' => $items, 'total' => (int) array_sum(array_column($items, 'cost')), 'confidence' => (int) max(0, min(100, (int) ($json['confidence'] ?? 50))),
                'summary' => mb_substr((string) ($json['summary'] ?? ''), 0, 300), 'photos' => count($photos)];
        });
    }
}
