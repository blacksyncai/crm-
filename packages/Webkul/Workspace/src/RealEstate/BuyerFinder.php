<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Workspace\RealEstate\Providers\RentCast;

/**
 * Finds active investor buyers from real purchase records: every property in a ZIP that sold in the last year,
 * bought by a company (LLC, trust, holdings) or by someone who doesn't live there. The same buyer under different
 * spellings or LLC names at one mailing address is merged into one, then ranked by how often and how recently
 * they bought. The method (entity merging, 12-month and 3-month velocity, recency decay, hot/warm/cold tiers)
 * follows the open-source cash-buyer-scraper (Apache-2.0). Their buy box comes from what they actually bought.
 */
class BuyerFinder
{
    public const DAYS = 365;

    /** Scan one ZIP (one RentCast request). Results are kept 30 days, so scanning again costs nothing. */
    public function scan(string $zip, bool $fresh = false): array
    {
        $key = 're_buyer_scan:'.$zip;
        $cached = DB::table('workspace_records')->where('external_key', $key)->first();
        if ($cached && ! $fresh && Carbon::parse($cached->updated_at)->gt(now()->subDays(30))) {
            return json_decode((string) $cached->data, true) + ['cached' => true];
        }
        $sales = app(RentCast::class)->recentSales($zip, self::DAYS);
        $result = ['zip' => $zip, 'scanned_at' => now()->toIso8601String(), 'sales' => count($sales), 'buyers' => $this->cluster($sales)->values()->all()];
        DB::table('workspace_records')->updateOrInsert(['external_key' => $key], ['kind' => 're_buyer_scan', 'title' => 'Investor buyers in '.$zip, 'status' => 'done',
            'user_id' => auth()->guard('user')->id(), 'data' => json_encode($result), 'created_at' => $cached->created_at ?? now(), 'updated_at' => now()]);

        return $result + ['cached' => false];
    }

    /** Group investor purchases into buyers, strongest first. */
    public function cluster(array $sales, ?Carbon $now = null): Collection
    {
        $now ??= now();
        $groups = [];
        foreach ($sales as $s) {
            if (! $this->isInvestorPurchase($s, $now)) {
                continue;
            }
            $names = $s['owner_names'] ?? [];
            $name = trim((string) ($names[0] ?? ''));
            $mail = $s['owner_mailing']['formattedAddress'] ?? null;
            $key = $mail ? 'm:'.self::normalise($mail) : 'n:'.self::normalise($name);
            $groups[$key][] = $s + ['buyer_name' => $name];
        }

        return collect($groups)->map(function ($rows) use ($now) {
            $names = collect($rows)->pluck('buyer_name')->filter()->countBy()->sortDesc()->keys();
            $prices = collect($rows)->pluck('last_sale_price')->filter()->sort()->values();
            $months = collect($rows)->map(fn ($r) => max(0, Carbon::parse($r['last_sale_date'])->diffInDays($now) / 30.4));
            $v12 = count($rows);
            $v3 = $months->filter(fn ($m) => $m <= 3)->count();
            $recency = round($months->sum(fn ($m) => exp(-$m / 6)), 2);
            $first = $rows[0];

            return [
                'key' => md5(($first['owner_mailing']['formattedAddress'] ?? '').$names->first()),
                'name' => self::display($names->first() ?: 'Unknown buyer'),
                'aliases' => $names->slice(1)->map(fn ($n) => self::display($n))->values()->all(),
                'company' => self::isCompany($names->first()),
                'mailing' => $first['owner_mailing']['formattedAddress'] ?? null,
                'state' => $first['owner_mailing']['state'] ?? null,
                'purchases_12m' => $v12, 'purchases_3m' => $v3, 'recency' => $recency,
                'tier' => match (true) {
                    $v3 >= 1 && $v12 >= 3 => 'hot', $v12 >= 3 => 'warm', default => 'cold'
                },
                'zips' => collect($rows)->pluck('zip')->filter()->unique()->values()->all(),
                'states' => collect($rows)->pluck('state')->filter()->unique()->values()->all(),
                'property_types' => collect($rows)->pluck('property_type')->filter()->unique()->values()->all(),
                'price_min' => $prices->first(), 'price_max' => $prices->last(),
                'last_bought' => collect($rows)->max('last_sale_date'),
                'purchases' => collect($rows)->sortByDesc('last_sale_date')->take(5)->map(fn ($r) => ['address' => $r['address_line'], 'date' => $r['last_sale_date'], 'price' => $r['last_sale_price']])->values()->all(),
            ];
        })->sortBy([['tier', fn ($a, $b) => array_search($a, ['hot', 'warm', 'cold']) <=> array_search($b, ['hot', 'warm', 'cold'])], ['recency', 'desc'], ['purchases_12m', 'desc']]);
    }

    /** A purchase in the last year by a company, or by an owner who gets their mail somewhere else. */
    public function isInvestorPurchase(array $s, Carbon $now): bool
    {
        if (empty($s['last_sale_date']) || Carbon::parse($s['last_sale_date'])->lt($now->copy()->subDays(self::DAYS)) || empty($s['owner_names'])) {
            return false;
        }
        if (($s['owner_type'] ?? null) === 'organization' || self::isCompany($s['owner_names'][0] ?? '')) {
            return true;
        }
        $mail = self::normalise($s['owner_mailing']['addressLine1'] ?? '');

        return ($s['owner_occupied'] ?? null) === false && $mail !== '' && $mail !== self::normalise($s['address_line'] ?? '');
    }

    public static function isCompany(?string $name): bool
    {
        return (bool) preg_match('/\b(LLC|L\.L\.C|INC|CORP|CO|LP|LLP|LTD|TRUST|HOLDINGS|PROPERTIES|INVESTMENTS?|CAPITAL|VENTURES|HOMES|REALTY|GROUP|PARTNERS|ENTERPRISES|ASSETS|EQUITY|FUND)\b/i', (string) $name);
    }

    /** "EASTSIDE HOMES L.L.C." → "Eastside Homes LLC". */
    public static function display(string $name): string
    {
        return preg_replace_callback('/\b(Llc|L\.l\.c\.?|Inc|Lp|Llp|Ltd|Ii|Iii|Iv)\b/', fn ($m) => strtoupper(str_replace('.', '', $m[1])), Str::title(Str::lower(trim($name))));
    }

    public static function normalise(?string $s): string
    {
        $s = strtoupper(str_replace(['L.L.C.', 'L.L.C'], 'LLC', (string) $s));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9 ]/', ' ', $s)));
    }

    /** Save chosen buyers to the cash buyer list with the buy box from their purchases. Skips ones already saved. */
    public function save(array $buyers, int $userId): int
    {
        $saved = 0;
        foreach ($buyers as $b) {
            if (DB::table('re_buyers')->where('name', $b['name'])->exists()) {
                continue;
            }
            $pad = fn ($v, $f) => $v ? (int) (round($v * $f / 5000) * 5000) : null;
            DB::table('re_buyers')->insert([
                'name' => Str::limit($b['name'], 150, ''), 'company' => $b['company'] ? Str::limit($b['name'], 150, '') : null,
                'zips' => json_encode($b['zips']), 'states' => json_encode($b['states']), 'property_types' => json_encode($b['property_types']),
                'price_min' => $pad($b['price_min'], 0.8), 'price_max' => $pad($b['price_max'], 1.2), 'funding' => 'either', 'reliability' => 100,
                'closed_count' => 0, 'backed_out_count' => 0, 'active' => true, 'user_id' => $userId,
                'notes' => trim("Found from purchase records: {$b['purchases_12m']} buys in 12 months, last ".($b['last_bought'] ?? '?').'.'
                    .($b['mailing'] ? "\nMailing address: {$b['mailing']}" : '').($b['aliases'] ? "\nAlso buys as: ".implode(', ', $b['aliases']) : '')
                    ."\nRecent: ".collect($b['purchases'])->map(fn ($p) => $p['address'].' ($'.number_format((int) $p['price']).', '.$p['date'].')')->implode('; ')),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $saved++;
        }

        return $saved;
    }
}
