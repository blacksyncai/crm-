<?php

namespace Webkul\Workspace\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Models\Organization;
use Webkul\Workspace\Platform\AttributionService;

/**
 * Keeps each lead's email memory, inbound/outbound channel and stage suggestions current.
 * Reads mail and calendars, writes only these derived notes; it never moves a deal or sends anything.
 */
class LeadInsights
{
    public const INBOUND = ['website', 'ai_inbound', 'cal_com', 'calendly', 'registration', 'trial', 'referral', 'partner'];

    public const OUTBOUND = ['ai_outbound', 'email', 'csv'];

    public const CHANNELS = ['inbound' => 'Inbound', 'outbound' => 'Outbound', 'unknown' => 'Not known yet'];

    public function __construct(protected EmailMemory $memory, protected StageAdvisor $advisor) {}

    /** The memory a viewer may see for a lead, refreshed when older than half an hour. */
    public function forViewer($organization, $viewer, bool $fresh = false): array
    {
        $owners = $this->memory->owners($organization, $viewer);
        $row = DB::table('workspace_records')->where('external_key', 'email_memory:'.$organization->id.':'.implode('-', $owners))->first();
        if (! $fresh && $row && Carbon::parse($row->updated_at)->gt(now()->subMinutes(30))) {
            return json_decode($row->data, true) ?: [];
        }

        return $this->refresh($organization->loadMissing('persons'), $owners);
    }

    /** Narrow a query of leads (companies) or deals to one channel. */
    public static function filterChannel($query, $channel, string $of = 'lead'): void
    {
        if (! array_key_exists((string) $channel, self::CHANNELS)) {
            return;
        }
        $orgs = DB::table('workspace_lead_profiles')->when($channel === 'unknown', fn ($q) => $q->where(fn ($q) => $q->whereNull('channel')->orWhere('channel', 'unknown')), fn ($q) => $q->where('channel', $channel))->select('organization_id');
        if ($of === 'deal') {
            $persons = DB::table('persons')->where(fn ($q) => $q->whereIn('organization_id', $orgs)->when($channel === 'unknown', fn ($q) => $q->orWhereNull('organization_id')
                ->orWhereNotIn('organization_id', DB::table('workspace_lead_profiles')->select('organization_id'))))->select('id');
            $query->whereIn('leads.person_id', $persons);
        } elseif ($channel === 'unknown') {
            $query->where(fn ($q) => $q->whereIn('organizations.id', $orgs)->orWhereNotIn('organizations.id', DB::table('workspace_lead_profiles')->select('organization_id')));
        } else {
            $query->whereIn('organizations.id', $orgs);
        }
    }

    /** Refresh the leads that have waited longest. */
    public function refreshBatch(int $limit = 40): int
    {
        $ids = Organization::query()->leftJoin('workspace_lead_profiles as p', 'p.organization_id', '=', 'organizations.id')
            ->orderByRaw('p.insights_at IS NOT NULL')->orderBy('p.insights_at')->orderBy('organizations.id')->limit($limit)->pluck('organizations.id');
        foreach ($ids as $id) {
            $organization = Organization::query()->with('persons')->find($id);
            $organization && $this->refresh($organization);
        }

        return $ids->count();
    }

    /** Memory as the lead's owner sees it, channel and suggestions for its open deals. */
    public function refresh($organization, ?array $owners = null): array
    {
        $owners ??= array_filter([(int) $organization->user_id]);
        $memory = $this->memory->get($organization, $owners, false);
        $key = 'email_memory:'.$organization->id.':'.implode('-', $owners);
        $old = DB::table('workspace_records')->where('external_key', $key)->first();
        $previous = $old ? (json_decode($old->data, true) ?: []) : [];
        // A dismissed suggestion stays away until new mail or meetings change the picture.
        $memory['dismissed'] = array_filter($previous['dismissed'] ?? [], fn ($signature) => $signature === $memory['signature']);
        $memory['suggestions'] = array_values(array_filter($this->suggestions($organization, $memory), fn ($s) => ! isset($memory['dismissed'][$s['deal_id']])));
        [$channel, $reason] = $this->channel($organization, $memory);
        $memory['channel'] = $channel;
        if (($previous['signature'] ?? null) === $memory['signature'] && ! empty($previous['ai_summary'])) {
            $memory['ai_summary'] = $previous['ai_summary'];
        }
        $values = ['kind' => 'email_memory', 'organization_id' => $organization->id, 'user_id' => $owners[0] ?? null, 'title' => mb_substr($memory['summary'], 0, 250), 'status' => $memory['suggestions'] ? 'suggested' : 'ready', 'data' => json_encode($memory), 'updated_at' => now()];
        $old ? DB::table('workspace_records')->where('id', $old->id)->update($values) : DB::table('workspace_records')->insert($values + ['external_key' => $key, 'created_at' => now()]);
        $profile = ['channel' => $channel, 'channel_reason' => $reason ? mb_substr($reason, 0, 255) : null, 'insights_at' => now()];
        DB::table('workspace_lead_profiles')->where('organization_id', $organization->id)->exists()
            ? DB::table('workspace_lead_profiles')->where('organization_id', $organization->id)->update($profile + ['updated_at' => now()])
            : DB::table('workspace_lead_profiles')->insert($profile + ['organization_id' => $organization->id, 'created_at' => now(), 'updated_at' => now()]);

        return $memory;
    }

    public function suggestions($organization, array $memory): array
    {
        $personIds = $organization->persons->pluck('id')->all();

        return DB::table('leads')->join('lead_pipeline_stages as s', 's.id', '=', 'leads.lead_pipeline_stage_id')
            ->whereIn('leads.person_id', $personIds ?: [0])->whereNotIn('s.code', ['won', 'lost'])
            ->get(['leads.id', 'leads.lead_pipeline_id', 'leads.lead_pipeline_stage_id'])
            ->map(fn ($deal) => $this->advisor->suggest($deal, $memory))->filter()->values()->all();
    }

    /**
     * Inbound when the first touch came from them (a form, a booking, an inbound call, an email to us),
     * outbound when it came from us (an outbound call, our email).
     *
     * @return array{0: string, 1: ?string}
     */
    public function channel($organization, array $memory): array
    {
        $source = DB::table('workspace_lead_profiles as p')->join('workspace_acquisition_sources as s', 's.id', '=', 'p.original_source_id')->where('p.organization_id', $organization->id)->value('s.code');
        if (in_array($source, self::INBOUND, true)) {
            return ['inbound', 'Came in through '.$this->sourceLabel($source)];
        }
        if (in_array($source, self::OUTBOUND, true)) {
            return ['outbound', 'Came from '.$this->sourceLabel($source)];
        }
        $touches = collect();
        DB::table('workspace_attribution_events as e')->join('workspace_acquisition_sources as s', 's.id', '=', 'e.source_id')->where('e.organization_id', $organization->id)
            ->whereIn('s.code', array_merge(self::INBOUND, self::OUTBOUND))->get(['s.code', 'e.occurred_at'])
            ->each(fn ($e) => $touches->push(['at' => Carbon::parse($e->occurred_at), 'channel' => in_array($e->code, self::INBOUND, true) ? 'inbound' : 'outbound', 'why' => $this->sourceLabel($e->code)]));
        $personIds = $organization->persons->pluck('id')->all();
        $call = DB::table('activities')->join('person_activities as pa', 'pa.activity_id', '=', 'activities.id')->whereIn('pa.person_id', $personIds ?: [0])
            ->where('activities.type', 'call')->where(fn ($q) => $q->where('activities.additional', 'like', '%"external_id":"blacksync-call-%')->orWhere('activities.additional', 'like', '%"external_id": "blacksync-call-%')->orWhere('activities.comment', 'like', 'BlackSync AI call:%'))
            ->orderBy('activities.schedule_from')->first(['activities.schedule_from', 'activities.created_at', 'activities.additional']);
        if ($call) {
            $inbound = (json_decode((string) $call->additional, true)['direction'] ?? null) === 'inbound';
            $touches->push(['at' => Carbon::parse($call->schedule_from ?? $call->created_at), 'channel' => $inbound ? 'inbound' : 'outbound', 'why' => $inbound ? 'They called the AI agent first' : 'First touch was a BlackSync AI call']);
        }
        $dial = DB::table('workspace_communications')->whereIn('kind', ['call', 'sms'])->where('organization_id', $organization->id)->orderBy('created_at')->first(['created_at', 'direction']);
        if ($dial) {
            $touches->push(['at' => Carbon::parse($dial->created_at), 'channel' => ($dial->direction ?? 'outbound') === 'inbound' ? 'inbound' : 'outbound', 'why' => ($dial->direction ?? '') === 'inbound' ? 'They called or texted us first' : 'First touch was our call or text']);
        }
        if ($first = $memory['facts']['first'] ?? null) {
            $touches->push(['at' => Carbon::parse($first['at']), 'channel' => $first['direction'] === 'out' ? 'outbound' : 'inbound', 'why' => $first['direction'] === 'out' ? 'We emailed them first' : 'They emailed us first']);
        }
        $earliest = $touches->sortBy('at')->first();

        return $earliest ? [$earliest['channel'], $earliest['why'].' ('.$earliest['at']->format('M j, Y').')'] : ['unknown', null];
    }

    protected function sourceLabel(?string $code): string
    {
        return AttributionService::SOURCES[$code] ?? (string) $code;
    }
}
