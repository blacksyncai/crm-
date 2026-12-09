<?php

namespace Webkul\Workspace\Ai;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Workspace\Models\BlacksyncFit;
use Webkul\Workspace\Models\BlacksyncFitProxy;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Services\WebsiteScanner;

/**
 * Works out where BlackSync fits a company: a 0-100 score, the use cases that apply,
 * where BlackSync plugs into the tools they already run, and the pitch to open with.
 *
 * Signals come from the company's CRM history and its public website. With Mistral
 * configured the agent reasons over them; without it, a transparent rule-based score
 * is used so every company still gets ranked.
 */
class OpportunityAgent
{
    public function __construct(
        protected Mistral $mistral,
        protected Assistant $assistant,
        protected WebsiteScanner $scanner,
        protected Notifier $notifier
    ) {}

    /**
     * Analyze one company and store the result.
     */
    public function analyze($organization, ?int $userId = null, ?string $website = null): BlacksyncFit
    {
        $organization->loadMissing('persons');

        $fit = BlacksyncFitProxy::modelClass()::query()->firstOrNew(['organization_id' => $organization->id]);

        $previous = $fit->exists ? $fit->fit : null;

        if ($website !== null) {
            $fit->website = $this->scanner->host($website) ?: null;
        }

        $emails = $organization->persons->flatMap(fn ($person) => collect($person->emails ?? [])->pluck('value'));

        $domain = $this->scanner->domainFor($fit->website, $emails, $organization->name);

        $site = config('workspace.blacksync.scan_websites', true)
            ? $this->scanner->scan($domain)
            : ['ok' => false, 'error' => null, 'tools' => [], 'industries' => [], 'phone_links' => 0, 'forms' => 0, 'mentions_24_7' => false, 'text' => '', 'title' => null, 'description' => null, 'url' => null];

        $stats = $this->stats($organization);

        $nameSignals = $this->scanner->read(e($organization->name).' '.$organization->persons->pluck('job_title')->filter()->implode(' '), 1);

        $site['industries'] = $site['industries'] ?: $nameSignals['industries'];

        $heuristic = $this->heuristic($site, $stats);

        $analysis = $heuristic;
        $source = 'rules';
        $error = $site['ok'] ? null : $site['error'];

        if ($this->mistral->configured()) {
            try {
                $analysis = $this->reason($organization, $domain, $site, $stats, $heuristic);
                $source = 'ai';
            } catch (Throwable $exception) {
                $error = trim(($error ? $error.' ' : '').'AI: '.Str::limit($exception->getMessage(), 200));
            }
        }

        $fit->fill([
            'website' => $fit->website ?: $domain,
            'score' => $analysis['score'],
            'fit' => BlacksyncFit::band($analysis['score']),
            'analysis' => array_diff_key($analysis, ['score' => true]),
            'signals' => [
                'website_ok' => $site['ok'],
                'title' => $site['title'],
                'tools' => $site['tools'],
                'industries' => $site['industries'],
                'phone_links' => $site['phone_links'],
                'forms' => $site['forms'],
                'mentions_24_7' => $site['mentions_24_7'],
                'crm' => $stats,
                'rule_score' => $heuristic['score'],
            ],
            'source' => $source,
            'error' => $error,
            'analyzed_at' => now(),
            'analyzed_by' => $userId,
        ])->save();

        if ($fit->fit === 'hot' && $previous !== 'hot' && $organization->user_id) {
            $this->notifier->send($organization->user_id, 'blacksync_hot', [
                'name' => $organization->name,
                'score' => $fit->score,
            ], route('admin.workspace.leads.view', $organization->id), $userId ?? 0);
        }

        return $fit;
    }

    /**
     * What the CRM knows about the relationship, as numbers.
     */
    protected function stats($organization): array
    {
        $personIds = $organization->persons->pluck('id');

        $deals = DB::table('leads')
            ->leftJoin('lead_pipeline_stages', 'lead_pipeline_stages.id', '=', 'leads.lead_pipeline_stage_id')
            ->whereIn('leads.person_id', $personIds)
            ->selectRaw("count(*) as total, sum(case when lead_pipeline_stages.code not in ('won','lost') or lead_pipeline_stages.code is null then 1 else 0 end) as open, sum(case when lead_pipeline_stages.code not in ('won','lost') or lead_pipeline_stages.code is null then coalesce(leads.lead_value,0) else 0 end) as open_value, sum(case when lead_pipeline_stages.code = 'won' then 1 else 0 end) as won")
            ->first();

        $activityIds = DB::table('person_activities')->whereIn('person_id', $personIds)->pluck('activity_id')
            ->merge(DB::table('workspace_organization_activities')->where('organization_id', $organization->id)->pluck('activity_id'))
            ->unique();

        $activities = DB::table('activities')->whereIn('id', $activityIds)
            ->selectRaw("count(*) as total, sum(case when type = 'call' then 1 else 0 end) as calls, max(created_at) as last_at")
            ->first();

        return [
            'contacts' => $personIds->count(),
            'contacts_with_phone' => $organization->persons->filter(fn ($person) => ! empty($person->contact_numbers))->count(),
            'deals' => (int) ($deals->total ?? 0),
            'open_deals' => (int) ($deals->open ?? 0),
            'open_value' => (float) ($deals->open_value ?? 0),
            'won_deals' => (int) ($deals->won ?? 0),
            'activities' => (int) ($activities->total ?? 0),
            'calls' => (int) ($activities->calls ?? 0),
            'last_activity_at' => $activities->last_at ?? null,
            'inbound_emails' => DB::table('emails')->whereIn('person_id', $personIds)->where('folders', 'like', '%inbox%')->count(),
        ];
    }

    /**
     * A rule-based fit, used alone without AI and as a reference for the AI.
     */
    public function heuristic(array $site, array $stats): array
    {
        $kinds = collect($site['tools'])->groupBy('kind', true);

        $industry = collect($site['industries'])->first();

        $score = 10;
        $why = [];

        if ($industry) {
            $score += 35;
            $why[] = $industry['label'].' is a core BlackSync market.';
        }

        if ($kinds->has('ads') || $site['forms'] > 0) {
            $score += 12;
            $why[] = 'They generate inbound leads ('.($kinds->has('ads') ? 'paid ads' : 'web forms').'), so speed to lead matters.';
        }

        if ($site['phone_links'] > 0) {
            $score += 8;
            $why[] = 'Their site pushes visitors to call.';
        }

        if ($kinds->has('crm')) {
            $score += 10;
            $why[] = 'They already run '.$kinds->get('crm')->pluck('label')->implode(', ').', which BlackSync connects to.';
        }

        if (! $kinds->has('chat')) {
            $score += 5;
            $why[] = 'No live chat or answering widget, so after-hours inquiries likely wait.';
        }

        if ($kinds->has('booking') || $kinds->has('calls')) {
            $score += 4;
        }

        if ($stats['open_deals'] > 0) {
            $score += 6;
        }

        if ($stats['contacts_with_phone'] > 0) {
            $score += 4;
        }

        if ($stats['inbound_emails'] > 0) {
            $score += 3;
        }

        if (! $site['ok'] && ! $industry) {
            $score = min($score, 40);
        }

        $score = max(0, min(100, $score));

        $useCases = [];

        if ($kinds->has('ads') || $site['forms'] > 0 || $industry) {
            $useCases[] = ['title' => 'Speed to lead', 'why' => 'An AI agent calls every new form or ad lead within seconds, before a competitor does.'];
        }

        if ($site['phone_links'] > 0 || ! $kinds->has('chat') || $site['mentions_24_7']) {
            $useCases[] = ['title' => '24/7 inbound answering', 'why' => 'Missed and after-hours calls are answered, qualified and booked instead of going to voicemail.'];
        }

        $useCases[] = ['title' => 'Database reactivation', 'why' => 'Outbound campaigns call old and cold leads to surface the ones ready to talk again.'];

        if ($kinds->has('booking') || in_array(collect($site['industries'])->keys()->first(), ['health', 'home_services', 'legal'])) {
            $useCases[] = ['title' => 'Appointment setting', 'why' => 'The agent books qualified callers straight onto the calendar.'];
        }

        if (collect($site['industries'])->has('real_estate')) {
            $useCases[] = ['title' => 'Lead Finder for listings', 'why' => 'Find owner phone numbers for target properties and call them with an agent.'];
        }

        return [
            'score' => $score,
            'summary' => $why ? implode(' ', $why) : 'Not enough information yet. Add their website or more CRM history and re-run.',
            'use_cases' => array_slice($useCases, 0, 4),
            'integration_points' => $this->integrationPoints($site['tools']),
            'pitch' => $industry
                ? 'Most '.Str::lower($industry['label']).' teams lose deals to slow follow-up and missed calls. BlackSync puts an AI agent on every lead the second it comes in and on every call you miss, and logs it all to your CRM.'
                : 'BlackSync puts an AI phone agent on every new lead and every missed call, then logs the outcome to your CRM.',
            'first_step' => 'Offer a live demo: have a BlackSync agent call a test lead from their own web form.',
            'objections' => [],
            'confidence' => $site['ok'] ? 'medium' : 'low',
        ];
    }

    /**
     * Where BlackSync connects to the tools a company runs.
     */
    protected function integrationPoints(array $tools): array
    {
        $points = [];

        foreach ($tools as $tool) {
            $points[] = match ($tool['kind']) {
                'crm' => ['system' => $tool['label'], 'how' => 'Connect '.$tool['label'].' so BlackSync calls new leads instantly and writes calls, transcripts and outcomes back.'],
                'chat' => ['system' => $tool['label'], 'how' => 'Hand chat leads to a BlackSync agent for an immediate phone follow-up.'],
                'booking' => ['system' => $tool['label'], 'how' => 'Agents book qualified callers into '.$tool['label'].'.'],
                'calls' => ['system' => $tool['label'], 'how' => 'Route tracked numbers to a BlackSync inbound agent after hours or on overflow.'],
                'ads' => ['system' => $tool['label'], 'how' => 'Trigger a BlackSync call the moment an ad lead submits.'],
                default => ['system' => $tool['label'], 'how' => 'Connect to BlackSync.'],
            };
        }

        return array_slice($points, 0, 5);
    }

    /**
     * Let the model weigh the evidence.
     */
    protected function reason($organization, ?string $domain, array $site, array $stats, array $heuristic): array
    {
        $tools = collect($site['tools'])->map(fn ($tool) => $tool['label'].' ('.$tool['kind'].')')->implode(', ') ?: 'none detected';

        $evidence = implode("\n", array_filter([
            'Company: '.$organization->name,
            'Website: '.($domain ?: 'unknown').($site['ok'] ? '' : ' (could not be read'.($site['error'] ? ': '.$site['error'] : '').')'),
            $site['title'] ? 'Site title: '.$site['title'] : null,
            $site['description'] ? 'Site description: '.$site['description'] : null,
            'Tools on their site: '.$tools,
            'Industries detected: '.(collect($site['industries'])->pluck('label')->implode(', ') ?: 'unclear'),
            'Phone links on homepage: '.$site['phone_links'].'; forms: '.$site['forms'].'; mentions 24/7 or after-hours: '.($site['mentions_24_7'] ? 'yes' : 'no'),
            'CRM numbers: '.json_encode($stats),
            'Rule-based score for reference: '.$heuristic['score'],
            $site['text'] !== '' ? "Homepage text (truncated):\n".Str::limit($site['text'], 3500) : null,
        ]));

        $data = $this->mistral->json([
            ['role' => 'system', 'content' => 'You are BlackSync\'s opportunity analyst. Today is '.now()->format('F j, Y').'. What BlackSync sells: '.config('workspace.blacksync.profile')
                .' Judge how likely this company is to buy and integrate BlackSync, using only the evidence given; never invent facts, names, tools or numbers. '
                .'Answer with a JSON object only: {"score": integer 0-100, "summary": string (2-3 sentences: why or why not), '
                .'"use_cases": array of up to 4 {"title": string, "why": string specific to them}, '
                .'"integration_points": array of up to 4 {"system": string (a tool they use, from the evidence), "how": string (how BlackSync plugs in)}, '
                .'"pitch": string (2-3 sentence opening tailored to them), "first_step": string (the next concrete sales action), '
                .'"objections": array of up to 3 short likely objections, "decision_maker": string or null (a contact name from the record, if any looks like the buyer), '
                .'"confidence": "low"|"medium"|"high"}.'],
            ['role' => 'user', 'content' => "Evidence:\n".$evidence."\n\nCRM record:\n".Str::limit($this->assistant->context($organization), 6000)],
        ], ['temperature' => 0.2]);

        $list = fn ($value, int $max, array $keys) => collect(is_array($value) ? $value : [])
            ->filter(fn ($item) => is_array($item) && collect($keys)->every(fn ($key) => is_string($item[$key] ?? null) && trim($item[$key]) !== ''))
            ->map(fn ($item) => collect($keys)->mapWithKeys(fn ($key) => [$key => Str::limit(trim($item[$key]), 300)])->all())
            ->take($max)->values()->all();

        $score = is_numeric($data['score'] ?? null) ? (int) round($data['score']) : $heuristic['score'];

        return [
            'score' => max(0, min(100, $score)),
            'summary' => Str::limit(trim((string) ($data['summary'] ?? '')), 800) ?: $heuristic['summary'],
            'use_cases' => $list($data['use_cases'] ?? [], 4, ['title', 'why']) ?: $heuristic['use_cases'],
            'integration_points' => $list($data['integration_points'] ?? [], 4, ['system', 'how']) ?: $heuristic['integration_points'],
            'pitch' => Str::limit(trim((string) ($data['pitch'] ?? '')), 800) ?: $heuristic['pitch'],
            'first_step' => Str::limit(trim((string) ($data['first_step'] ?? '')), 300) ?: $heuristic['first_step'],
            'objections' => collect(is_array($data['objections'] ?? null) ? $data['objections'] : [])->filter(fn ($item) => is_string($item) && trim($item) !== '')->map(fn ($item) => Str::limit(trim($item), 200))->take(3)->values()->all(),
            'decision_maker' => is_string($data['decision_maker'] ?? null) && $organization->persons->contains('name', trim($data['decision_maker'])) ? trim($data['decision_maker']) : null,
            'confidence' => in_array($data['confidence'] ?? null, ['low', 'medium', 'high']) ? $data['confidence'] : $heuristic['confidence'],
        ];
    }
}
