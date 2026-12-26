<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Wholesaling tools for real estate workspaces: seller motivation (distress markers and list stacking), cash buyers
 * matched to deals in Dispositions, and contract terms with a due-diligence countdown.
 *
 * The match rubric (zip 30, property type 25, price 20, state 15) and the distress / list-stacking signals follow
 * InsulaCRM (MIT license, https://github.com/InsulaCRM/InsulaCRM). Nothing here sends a message or moves a deal.
 */
class Wholesaling
{
    public const PIPELINE = 'Wholesaling';

    public const MARKERS = [
        'pre_foreclosure' => ['label' => 'Pre-foreclosure', 'points' => 25],
        'foreclosure' => ['label' => 'Foreclosure listing', 'points' => 20],
        'tax_delinquent' => ['label' => 'Tax delinquent', 'points' => 20],
        'probate' => ['label' => 'Probate', 'points' => 20],
        'vacant' => ['label' => 'Vacant', 'points' => 15],
        'code_violation' => ['label' => 'Code violation', 'points' => 10],
        'out_of_state' => ['label' => 'Out-of-state owner', 'points' => 15],
        'inherited' => ['label' => 'Inherited', 'points' => 20],
    ];

    /** Lists a property must be on to count as stacked. */
    public const STACKED = 3;

    public const FUNDING = ['cash' => 'Cash', 'hard_money' => 'Hard money', 'either' => 'Cash or hard money'];

    public const BUYER_STATUSES = ['drafted' => 'Blast drafted', 'interested' => 'Interested', 'passed' => 'Passed', 'backed_out' => 'Backed out', 'assigned' => 'Assigned'];

    protected static ?bool $enabled = null;

    /**
     * Shown only in real estate workspaces: those set up as Real Estate at sign-up, or switched on in Real Estate settings.
     * A saved switch (on or off) wins over the sign-up industry.
     */
    public static function enabled(): bool
    {
        if (! config('workspace.real_estate.enabled')) {
            return false;
        }
        if (static::$enabled !== null) {
            return static::$enabled;
        }
        $switch = DB::table('workspace_records')->where('kind', 're_wholesaling')->value('status');
        if ($switch !== null) {
            return static::$enabled = $switch === 'on';
        }

        return static::$enabled = DB::table('workspace_records')->where('kind', 'onboarding')->pluck('data')
            ->contains(fn ($data) => (json_decode((string) $data, true)['industry'] ?? null) === 'real-estate');
    }

    public static function setEnabled(bool $on, ?int $userId): void
    {
        $row = DB::table('workspace_records')->where('kind', 're_wholesaling')->first();
        $values = ['status' => $on ? 'on' : 'off', 'user_id' => $userId, 'title' => 'Wholesaling tools', 'updated_at' => now()];
        $row ? DB::table('workspace_records')->where('id', $row->id)->update($values) : DB::table('workspace_records')->insert($values + ['kind' => 're_wholesaling', 'created_at' => now()]);
        static::$enabled = null;
    }

    public static function forget(): void
    {
        static::$enabled = null;
    }

    // ── Motivation ───────────────────────────────────────────────────────

    /** @return array{score: int, reasons: array<int, array{points: int, text: string}>, stacked: bool, markers: array<int, string>, list_count: int} */
    public static function motivation(?array $distress, int $listCount): array
    {
        $reasons = [];
        $markers = [];
        foreach (self::MARKERS as $key => $marker) {
            if (! empty($distress[$key])) {
                $markers[] = $key;
                $reasons[] = ['points' => $marker['points'], 'text' => $marker['label']];
            }
        }
        if ($listCount >= self::STACKED) {
            $reasons[] = ['points' => 15, 'text' => "On {$listCount} lists (stacked)"];
        } elseif ($listCount === 2) {
            $reasons[] = ['points' => 5, 'text' => 'On 2 lists'];
        }

        return ['score' => min(100, array_sum(array_column($reasons, 'points'))), 'reasons' => $reasons, 'stacked' => $listCount >= self::STACKED, 'markers' => $markers, 'list_count' => $listCount];
    }

    /** Recount lists and rescore the given properties. */
    public static function recompute(iterable $ids): void
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        foreach ($ids->chunk(500) as $chunk) {
            $counts = DB::table('re_list_members')->whereIn('property_id', $chunk)->groupBy('property_id')->pluck(DB::raw('COUNT(*)'), 'property_id');
            foreach (DB::table('re_properties')->whereIn('id', $chunk)->get(['id', 'distress', 'list_count', 'motivation']) as $p) {
                $count = (int) ($counts[$p->id] ?? 0);
                $score = self::motivation(json_decode((string) $p->distress, true) ?: [], $count)['score'];
                if ($count !== (int) $p->list_count || $score !== (int) $p->motivation) {
                    DB::table('re_properties')->where('id', $p->id)->update(['list_count' => $count, 'motivation' => $score]);
                }
            }
        }
    }

    /** Turn one distress marker on or off for properties; returns how many changed. */
    public static function mark(array $ids, string $marker, bool $on): int
    {
        abort_unless(isset(self::MARKERS[$marker]), 422, 'Unknown marker.');
        $changed = 0;
        foreach (DB::table('re_properties')->whereIn('id', array_map('intval', $ids))->get(['id', 'distress']) as $p) {
            $distress = json_decode((string) $p->distress, true) ?: [];
            if ((bool) ($distress[$marker] ?? false) === $on) {
                continue;
            }
            if ($on) {
                $distress[$marker] = true;
            } else {
                unset($distress[$marker]);
            }
            DB::table('re_properties')->where('id', $p->id)->update(['distress' => $distress ? json_encode($distress) : null, 'updated_at' => now()]);
            $changed++;
        }
        self::recompute($ids);

        return $changed;
    }

    // ── Lead distribution ────────────────────────────────────────────────

    /** Teammates new seller leads rotate through, in order. Empty = no rotation (whoever adds the lead owns it). */
    public static function rotation(): array
    {
        $data = json_decode((string) DB::table('workspace_records')->where('kind', 're_distribution')->value('data'), true) ?: [];

        return array_values(array_map('intval', $data['user_ids'] ?? []));
    }

    public static function setRotation(array $userIds, ?int $by): void
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $row = DB::table('workspace_records')->where('kind', 're_distribution')->first();
        $values = ['title' => 'Seller lead rotation', 'status' => $ids ? 'on' : 'off', 'user_id' => $by, 'data' => json_encode(['user_ids' => $ids, 'next' => 0]), 'updated_at' => now()];
        $row ? DB::table('workspace_records')->where('id', $row->id)->update($values) : DB::table('workspace_records')->insert($values + ['kind' => 're_distribution', 'created_at' => now()]);
    }

    /** The next owner in the round-robin, or null when no rotation is set. Locked, so two leads never land on the same turn. */
    public static function nextOwner(): ?int
    {
        if (! self::enabled()) {
            return null;
        }

        return DB::transaction(function () {
            $row = DB::table('workspace_records')->where('kind', 're_distribution')->lockForUpdate()->first();
            $data = $row ? (json_decode((string) $row->data, true) ?: []) : [];
            $active = DB::table('users')->whereIn('id', $data['user_ids'] ?? [])->where('status', 1)->pluck('id')->all();
            $ids = array_values(array_filter(array_map('intval', $data['user_ids'] ?? []), fn ($id) => in_array($id, $active)));
            if (! $ids) {
                return null;
            }
            $turn = ((int) ($data['next'] ?? 0)) % count($ids);
            DB::table('workspace_records')->where('id', $row->id)->update(['data' => json_encode(['user_ids' => $data['user_ids'], 'next' => $turn + 1]), 'updated_at' => now()]);

            return $ids[$turn];
        });
    }

    /** Hand a newly saved seller lead (company, contact, deal and property) to the next teammate in the rotation. */
    public static function distribute(int $propertyId, ?int $companyId, ?int $personId, ?int $dealId): ?int
    {
        $owner = self::nextOwner();
        if (! $owner) {
            return null;
        }
        $companyId && DB::table('organizations')->where('id', $companyId)->update(['user_id' => $owner]);
        $personId && DB::table('persons')->where('id', $personId)->update(['user_id' => $owner]);
        $dealId && DB::table('leads')->where('id', $dealId)->update(['user_id' => $owner]);
        DB::table('re_properties')->where('id', $propertyId)->update(['user_id' => $owner]);

        return $owner;
    }

    // ── Calling hours ────────────────────────────────────────────────────

    /** Calls only between 8 AM and 9 PM where the contact lives (the TCPA window), judged from the property's state. */
    public const CALL_START = 8;

    public const CALL_END = 21;

    protected const STATE_ZONES = [
        'America/New_York' => ['CT', 'DE', 'DC', 'FL', 'GA', 'IN', 'KY', 'ME', 'MD', 'MA', 'MI', 'NH', 'NJ', 'NY', 'NC', 'OH', 'PA', 'RI', 'SC', 'VT', 'VA', 'WV'],
        'America/Chicago' => ['AL', 'AR', 'IL', 'IA', 'KS', 'LA', 'MN', 'MS', 'MO', 'NE', 'ND', 'OK', 'SD', 'TN', 'TX', 'WI'],
        'America/Denver' => ['CO', 'ID', 'MT', 'NM', 'UT', 'WY'],
        'America/Phoenix' => ['AZ'],
        'America/Los_Angeles' => ['CA', 'NV', 'OR', 'WA'],
        'America/Anchorage' => ['AK'],
        'Pacific/Honolulu' => ['HI'],
    ];

    public static function zoneForState(?string $state): ?string
    {
        $state = strtoupper(trim((string) $state));
        foreach (self::STATE_ZONES as $zone => $states) {
            if (in_array($state, $states, true)) {
                return $zone;
            }
        }

        return null;
    }

    /** ['zone' => ..., 'local' => '7:40 PM', 'open' => bool] for a state, or null when the zone is unknown. */
    public static function callWindow(?string $state, ?Carbon $now = null): ?array
    {
        $zone = self::zoneForState($state);
        if (! $zone) {
            return null;
        }
        $local = ($now ?? now())->copy()->setTimezone($zone);

        return ['zone' => $zone, 'local' => $local->format('g:i A'), 'open' => $local->hour >= self::CALL_START && $local->hour < self::CALL_END];
    }

    // ── Pipeline and deals ───────────────────────────────────────────────

    public static function pipeline(): ?object
    {
        return DB::table('lead_pipelines')->whereRaw('LOWER(name) = ?', [mb_strtolower(self::PIPELINE)])->first();
    }

    /** Deals in the wholesaling pipeline, with their property, terms and stage. */
    public static function deals(?array $ownerIds = null): Collection
    {
        $pipeline = self::pipeline();
        if (! $pipeline) {
            return collect();
        }

        return DB::table('leads as l')->join('lead_pipeline_stages as s', 's.id', '=', 'l.lead_pipeline_stage_id')
            ->leftJoin('re_deal_terms as t', 't.opportunity_id', '=', 'l.id')
            ->leftJoin('persons as pe', 'pe.id', '=', 'l.person_id')
            ->where('l.lead_pipeline_id', $pipeline->id)
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('l.user_id', $ownerIds ?: [0]))
            ->orderBy('s.sort_order')->orderByDesc('l.updated_at')
            ->get(['l.id', 'l.title', 'l.lead_value', 'l.user_id', 'l.updated_at', 's.id as stage_id', 's.name as stage', 's.code as stage_code', 's.sort_order',
                'pe.name as seller', 'pe.organization_id', 't.contract_price', 't.assignment_fee', 't.contract_signed_at', 't.due_diligence_hours', 't.buyer_id',
                't.title_company', 't.closing_date', 't.notes as terms_notes'])
            ->map(function ($d) {
                $d->property = DB::table('re_properties')->where('opportunity_id', $d->id)->orderBy('id')->first();
                $d->price = self::buyerPrice($d);
                $d->countdown = self::countdown($d->contract_signed_at, (int) ($d->due_diligence_hours ?: 48));

                return $d;
            });
    }

    /** What the deal is offered to buyers for: contract price plus assignment fee, else the analysis buyer price, else the deal value. */
    public static function buyerPrice(object $deal): ?int
    {
        if ($deal->contract_price && $deal->assignment_fee !== null) {
            return (int) $deal->contract_price + (int) $deal->assignment_fee;
        }
        $propertyId = $deal->property->id ?? null;
        $analysis = $propertyId ? DB::table('re_deal_analyses')->where('property_id', $propertyId)->orderByDesc('version')->value('inputs') : null;
        $price = json_decode((string) $analysis, true)['buyer_price'] ?? null;

        return $price ? (int) $price : ((float) $deal->lead_value > 0 ? (int) $deal->lead_value : null);
    }

    /** Hours left in due diligence, or null when no contract date is set. */
    public static function countdown($signedAt, int $hours = 48, ?Carbon $now = null): ?array
    {
        if (! $signedAt) {
            return null;
        }
        $ends = Carbon::parse($signedAt)->addHours($hours);
        $left = (int) floor(($ends->getTimestamp() - ($now ?? now())->getTimestamp()) / 3600);

        return ['ends_at' => $ends, 'hours_left' => $left, 'ended' => $left < 0, 'urgent' => $left >= 0 && $left < 12,
            'label' => $left < 0 ? 'Due diligence ended '.abs($left).'h ago' : ($left === 0 ? 'Due diligence ends within the hour' : "{$left}h left in due diligence")];
    }

    /** When a wholesale deal first reaches Under contract, start its due-diligence clock. */
    public static function onDealUpdated($lead): void
    {
        $lead = is_object($lead) ? $lead : null;
        if (! $lead || ! isset($lead->id, $lead->lead_pipeline_stage_id)) {
            return;
        }
        $stage = DB::table('lead_pipeline_stages as s')->join('lead_pipelines as p', 'p.id', '=', 's.lead_pipeline_id')->where('s.id', $lead->lead_pipeline_stage_id)->first(['s.name', 'p.name as pipeline']);
        if (! $stage || mb_strtolower($stage->pipeline) !== mb_strtolower(self::PIPELINE) || mb_strtolower($stage->name) !== 'under contract') {
            return;
        }
        $terms = DB::table('re_deal_terms')->where('opportunity_id', $lead->id)->first();
        if (! $terms) {
            DB::table('re_deal_terms')->insertOrIgnore(['opportunity_id' => $lead->id, 'contract_signed_at' => now(), 'due_diligence_hours' => 48, 'created_at' => now(), 'updated_at' => now()]);
        } elseif (! $terms->contract_signed_at) {
            DB::table('re_deal_terms')->where('id', $terms->id)->update(['contract_signed_at' => now(), 'updated_at' => now()]);
        }
    }

    // ── Buyers ───────────────────────────────────────────────────────────

    /**
     * Rank active buyers for a deal: zip 30, property type 25, price in range 20, state 15 (InsulaCRM's rubric).
     * A buyer with no preference on a point neither gains nor loses; a price well outside their range rules them out.
     *
     * @return Collection<int, array{buyer: object, score: int, reasons: array<int, string>, status: ?string}>
     */
    public static function matches(object $deal, int $limit = 25): Collection
    {
        $p = $deal->property ?? null;
        $zip = $p?->zip ? substr(trim($p->zip), 0, 5) : null;
        $state = $p?->state ? strtoupper($p->state) : null;
        $type = $p?->property_type ? mb_strtolower($p->property_type) : null;
        $price = $deal->price ?? null;
        $statuses = DB::table('re_deal_buyers')->where('opportunity_id', $deal->id)->pluck('status', 'buyer_id');

        return DB::table('re_buyers')->where('active', true)->get()->map(function ($b) use ($zip, $state, $type, $price, $statuses) {
            $zips = collect(json_decode((string) $b->zips, true) ?: [])->map(fn ($z) => substr(trim((string) $z), 0, 5))->filter();
            $states = collect(json_decode((string) $b->states, true) ?: [])->map(fn ($s) => strtoupper(trim((string) $s)))->filter();
            $types = collect(json_decode((string) $b->property_types, true) ?: [])->map(fn ($t) => mb_strtolower(trim((string) $t)))->filter();
            $score = 0;
            $reasons = [];
            if ($zip && $zips->contains($zip)) {
                $score += 30;
                $reasons[] = 'Buys in '.$zip;
            }
            if ($type && $types->contains($type)) {
                $score += 25;
                $reasons[] = 'Buys '.Str::lower($type).' homes';
            }
            if ($price && ($b->price_min || $b->price_max)) {
                $min = (int) $b->price_min;
                $max = $b->price_max ? (int) $b->price_max : PHP_INT_MAX;
                if ($price >= $min && $price <= $max) {
                    $score += 20;
                    $reasons[] = 'Price fits their range';
                } elseif ($price > $max * 1.1 || $price < $min * 0.9) {
                    return null;
                }
            }
            if ($state && $states->contains($state)) {
                $score += 15;
                $reasons[] = 'Buys in '.$state;
            }

            return $score > 0 ? ['buyer' => $b, 'score' => $score, 'reasons' => $reasons, 'status' => $statuses[$b->id] ?? null] : null;
        })->filter()->sortBy([['score', 'desc'], [fn ($m) => $m['buyer']->reliability, 'desc'], [fn ($m) => $m['buyer']->closed_count, 'desc']])->take($limit)->values();
    }

    /** Record a buyer's standing on a deal; backing out costs reliability, an assignment earns some back. */
    public static function setBuyerStatus(int $dealId, int $buyerId, string $status, ?int $score = null): void
    {
        abort_unless(isset(self::BUYER_STATUSES[$status]), 422, 'Unknown status.');
        DB::transaction(function () use ($dealId, $buyerId, $status, $score) {
            $buyer = DB::table('re_buyers')->where('id', $buyerId)->lockForUpdate()->first() ?? abort(404);
            $row = DB::table('re_deal_buyers')->where('opportunity_id', $dealId)->where('buyer_id', $buyerId)->first();
            if ($row && $row->status === $status) {
                return;
            }
            $row ? DB::table('re_deal_buyers')->where('id', $row->id)->update(['status' => $status, 'updated_at' => now()] + ($score !== null ? ['score' => $score] : []))
                : DB::table('re_deal_buyers')->insert(['opportunity_id' => $dealId, 'buyer_id' => $buyerId, 'status' => $status, 'score' => $score, 'created_at' => now(), 'updated_at' => now()]);
            if ($status === 'backed_out') {
                DB::table('re_buyers')->where('id', $buyerId)->update(['reliability' => max(0, $buyer->reliability - 20), 'backed_out_count' => $buyer->backed_out_count + 1, 'updated_at' => now()]);
            } elseif ($status === 'assigned') {
                DB::table('re_buyers')->where('id', $buyerId)->update(['reliability' => min(100, $buyer->reliability + 5), 'closed_count' => $buyer->closed_count + 1, 'updated_at' => now()]);
                DB::table('re_deal_terms')->updateOrInsert(['opportunity_id' => $dealId], ['buyer_id' => $buyerId, 'updated_at' => now()]);
            }
        });
    }

    /** A plain deal-blast email for one buyer; saved for review as a Jarvis draft, never sent from here. */
    public static function blastEmail(object $deal, object $buyer, string $senderName): array
    {
        $p = $deal->property ?? null;
        $address = $p ? trim($p->address_line.', '.implode(' ', array_filter([$p->city ? $p->city.',' : null, $p->state, $p->zip])), ' ,') : $deal->title;
        $analysis = $p ? json_decode((string) DB::table('re_deal_analyses')->where('property_id', $p->id)->orderByDesc('version')->value('inputs'), true) : null;
        $money = fn ($v) => '$'.number_format((float) $v);
        $facts = $p ? implode(' · ', array_filter([$p->property_type, $p->beds !== null ? (float) $p->beds.' bd' : null, $p->baths !== null ? (float) $p->baths.' ba' : null, $p->sqft ? number_format($p->sqft).' sq ft' : null, $p->year_built ? 'built '.$p->year_built : null])) : '';
        $numbers = array_filter([
            $deal->price ? 'Price: '.$money($deal->price) : null,
            ! empty($analysis['arv']) ? 'ARV: about '.$money($analysis['arv']) : ($p?->est_value ? 'Estimated value: about '.$money($p->est_value) : null),
            ! empty($analysis['repair_cost']) ? 'Estimated repairs: about '.$money($analysis['repair_cost']) : null,
        ]);
        $first = Str::of($buyer->name)->before(' ')->trim()->value() ?: 'there';
        $body = "Hi {$first},\n\nI have an off-market deal that fits what you buy: {$address}.".($facts ? "\n{$facts}" : '')
            .($numbers ? "\n\n".implode("\n", $numbers) : '')
            ."\n\nWant the details and a time to walk it? Happy to send photos.\n\n{$senderName}";

        return ['to' => $buyer->email, 'to_name' => $buyer->name, 'subject' => 'Off-market deal: '.$address.($deal->price ? ' — '.$money($deal->price) : ''), 'body' => $body];
    }
}
