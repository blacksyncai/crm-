<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;
use Webkul\Workspace\RealEstate\Providers\Registry;

/**
 * One-glance health of every sync: up, warning (stale or partly failing), down, or off. Read-only: it looks at what the
 * syncs already record (connection status and last sync, intake events, job queues, provider call logs) and calls nothing.
 */
class SyncHealth
{
    public const BEAT = 'workspace:scheduler-beat';

    /** How long each kind may go without a successful sync before it counts as stale (minutes). */
    protected const STALE = ['mailbox' => 30, 'calendar' => 120, 'native' => 240, 'billing' => 240];

    protected const LABELS = [
        'mailbox' => 'Email', 'calendar' => 'Calendar', 'native' => 'BlackSync AI calls', 'billing' => 'Stripe billing', 'ingestion' => 'Form intake',
        'google' => 'Gmail', 'microsoft' => 'Outlook', 'imap' => 'IMAP', 'cal_com' => 'Cal.com', 'calendly' => 'Calendly', 'website' => 'Web3Forms', 'blacksync' => 'BlackSync', 'stripe' => 'Stripe',
    ];

    public function rows(): array
    {
        $rows = [];
        foreach ([fn () => $this->scheduler(), fn () => $this->queue(), fn () => $this->connections(), fn () => $this->websiteForms(), fn () => $this->blacksyncCalls(),
            fn () => $this->integrations(), fn () => $this->providers()] as $check) {
            try {
                array_push($rows, ...$check());
            } catch (Throwable $e) {
                $rows[] = $this->row('System', 'Status check', 'warn', null, 'This check could not run: '.class_basename($e));
            }
        }

        return $rows;
    }

    public function summary(array $rows): array
    {
        $counts = collect($rows)->countBy('state');

        return ['up' => $counts['up'] ?? 0, 'warn' => $counts['warn'] ?? 0, 'down' => $counts['down'] ?? 0, 'off' => $counts['off'] ?? 0];
    }

    protected function row(string $group, string $name, string $state, $lastOk, ?string $error = null, string $detail = ''): array
    {
        return ['group' => $group, 'name' => $name, 'state' => $state, 'last_ok' => $lastOk ? Carbon::parse($lastOk) : null, 'error' => $error ? mb_substr($error, 0, 900) : null, 'detail' => $detail];
    }

    protected function scheduler(): array
    {
        $beat = Cache::get(self::BEAT);
        $state = ! $beat ? 'warn' : (Carbon::parse($beat)->lt(now()->subMinutes(5)) ? 'down' : 'up');

        return [$this->row('System', 'Background scheduler', $state, $beat, $state === 'down' ? 'No heartbeat for over 5 minutes: background syncs are not running.' : null,
            $beat ? 'Runs every minute and starts every sync below.' : 'No heartbeat recorded yet (starts after this update deploys).')];
    }

    protected function queue(): array
    {
        $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $oldest = $pending ? DB::table('jobs')->min('created_at') : null;
        $stuckJobs = $oldest ? DB::table('jobs')->where('created_at', '<', now()->subMinutes(15)->timestamp)->get(['queue', 'payload', 'attempts', 'reserved_at']) : collect();
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count() : 0;
        // What is failing: grouped by job, with the first line of its latest error. Never the payload's data.
        $byJob = $failed ? DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->orderByDesc('id')->limit(2000)->get(['payload', 'exception'])
            ->groupBy(fn ($f) => class_basename((string) (json_decode((string) $f->payload, true)['displayName'] ?? 'Unknown job')))
            ->map(fn ($g, $job) => $job.' ×'.$g->count().': '.mb_substr(trim(strtok((string) $g->first()->exception, "\n")), 0, 180))->sortByDesc(fn ($line) => (int) preg_replace('/.*×(\d+).*/s', '$1', $line))->take(4)->values() : collect();
        $state = $stuckJobs->isNotEmpty() ? 'down' : ($failed ? 'warn' : 'up');
        $stuckLine = $stuckJobs->isNotEmpty() ? $stuckJobs->count().' job'.($stuckJobs->count() === 1 ? ' has' : 's have').' waited over 15 minutes ('.$stuckJobs->map(fn ($j) => class_basename((string) (json_decode((string) $j->payload, true)['displayName'] ?? 'job')).' on "'.$j->queue.'"'.($j->reserved_at ? ', running' : ''))->unique()->implode('; ').').' : null;
        $error = collect([$stuckLine, $byJob->isNotEmpty() ? 'Failed in 24h: '.$byJob->implode(' · ') : null])->filter()->implode(' ');

        return [$this->row('System', 'Job queue', $state, $state === 'up' ? now() : null, $error ?: null, $pending.' waiting · '.$failed.' failed in 24h')];
    }

    protected function connections(): array
    {
        $rows = [];
        $list = DB::table('workspace_connections')->whereIn('kind', ['mailbox', 'calendar', 'native', 'billing'])->orderBy('kind')->orderBy('id')->get(['id', 'kind', 'provider', 'address', 'status', 'synced_at', 'data']);
        foreach ($list as $c) {
            $data = json_decode((string) $c->data, true) ?: [];
            $label = (self::LABELS[$c->provider] ?? ucfirst((string) $c->provider)).' · '.($data['label'] ?? $data['email'] ?? $data['name'] ?? ($c->kind === 'mailbox' ? $c->address : self::LABELS[$c->kind]));
            $stale = $c->synced_at && Carbon::parse($c->synced_at)->lt(now()->subMinutes(self::STALE[$c->kind]));
            $error = $data['last_error'] ?? $data['error'] ?? null;
            $state = match (true) {
                $c->status === 'disconnected' || ($data['enabled'] ?? true) === false => 'off',
                in_array($c->status, ['error', 'auth_expired', 'revoked'], true) => 'down',
                ! $c->synced_at || $stale || $c->status === 'queued' => 'warn',
                default => 'up',
            };
            $why = match (true) {
                $c->status === 'auth_expired' => 'Sign-in expired: reconnect it in Settings.',
                $state === 'down' => is_string($error) ? $error : 'Last sync failed.',
                $state === 'warn' && ! $c->synced_at => 'Has not finished a sync yet.',
                $state === 'warn' && $stale => 'No successful sync in over '.(self::STALE[$c->kind] >= 60 ? (self::STALE[$c->kind] / 60).' hours' : self::STALE[$c->kind].' minutes').'.',
                default => null,
            };
            $rows[] = $this->row(self::LABELS[$c->kind], $label, $state, $c->synced_at, $why, 'Status: '.str_replace('_', ' ', (string) $c->status));
        }

        return $rows;
    }

    protected function websiteForms(): array
    {
        $ids = DB::table('workspace_connections')->where('kind', 'ingestion')->pluck('id', 'provider');
        $rows = [];
        foreach (DB::table('workspace_connections')->where('kind', 'ingestion')->orderBy('provider')->get(['id', 'provider', 'status', 'data']) as $c) {
            $data = json_decode((string) $c->data, true) ?: [];
            $events = DB::table('workspace_external_events')->where('connection_id', $c->id);
            $lastOk = (clone $events)->where('status', 'processed')->max('received_at');
            $held = (clone $events)->whereIn('status', ['retry', 'failed'])->where('received_at', '>=', now()->subDays(7))->count();
            $lastHeld = $held ? (clone $events)->whereIn('status', ['retry', 'failed'])->orderByDesc('id')->value('error') : null;
            $state = ($data['enabled'] ?? true) === false ? 'off' : ($held ? 'warn' : 'up');
            $rows[] = $this->row('Form intake', (self::LABELS[$c->provider] ?? $c->provider).' · '.($data['label'] ?? 'connection #'.$c->id), $state, $lastOk,
                $held ? $held.' submission'.($held === 1 ? '' : 's').' held in the last 7 days. Last reason: '.$lastHeld : null,
                'Last lead added '.($lastOk ? Carbon::parse($lastOk)->diffForHumans() : 'never').'. Submissions arrive when someone fills the form, so a quiet week is normal.');
        }

        return $rows;
    }

    protected function blacksyncCalls(): array
    {
        $calls = DB::table('activities')->where('type', 'call')->where('additional', 'like', '%blacksync-call-%');
        $last = (clone $calls)->max('created_at');
        if (! $last && ! DB::table('workspace_connections')->where('kind', 'native')->exists()) {
            return [];
        }
        $recent = (clone $calls)->orderByDesc('id')->limit(20)->pluck('additional')->map(fn ($a) => json_decode((string) $a, true) ?: []);
        $withAudio = $recent->filter(fn ($a) => ! empty($a['recording_url']))->count();
        $rows = [$this->row('BlackSync AI calls', 'Calls logged into lead files', $last && Carbon::parse($last)->gt(now()->subDays(3)) ? 'up' : 'warn', $last,
            $last ? null : 'No BlackSync calls have been logged yet.', 'Newest call logged '.($last ? Carbon::parse($last)->diffForHumans() : 'never').'.')];
        $rows[] = $this->row('BlackSync AI calls', 'Call recordings', $recent->isEmpty() ? 'warn' : ($withAudio ? 'up' : 'warn'), null,
            $recent->isNotEmpty() && ! $withAudio ? 'BlackSync is not sending audio links with its calls, so recordings can\'t play in the CRM. Summaries and transcripts do come through.' : null,
            $withAudio.' of the last '.$recent->count().' calls have a playable recording.');

        return $rows;
    }

    protected function integrations(): array
    {
        if (! Schema::hasTable('workspace_integrations')) {
            return [];
        }

        return DB::table('workspace_integrations')->orderBy('id')->get(['provider', 'name', 'auto_sync', 'status', 'last_error', 'last_synced_at'])->map(fn ($i) => $this->row('Other CRMs', ($i->name ?: ucfirst($i->provider)),
            ! $i->auto_sync ? 'off' : (in_array($i->status, ['error', 'failed'], true) ? 'down' : ($i->last_synced_at ? 'up' : 'warn')), $i->last_synced_at, $i->last_error,
            'Status: '.$i->status.($i->auto_sync ? '' : ' · automatic sync off')))->all();
    }

    protected function providers(): array
    {
        $rows = [];
        $registry = Registry::class;
        $configured = [
            'rentcast' => ['RentCast (property records)', rescue(fn () => $registry::configured('rentcast'), false, false)],
            'dataskip' => ['DataSkip (skip tracing)', (bool) config('workspace.dataskip.key')],
            'homeharvest' => ['Realtor.com listings', rescue(fn () => $registry::configured('homeharvest'), false, false)],
            'census' => ['Census geocoder', true],
            'hud' => ['HUD rent benchmarks', rescue(fn () => $registry::configured('hud'), false, false)],
        ];
        foreach ($configured as $provider => [$name, $on]) {
            $log = DB::table('re_provider_usage')->where('provider', $provider);
            $lastOk = (clone $log)->where('status', 'ok')->max('created_at');
            $lastBad = (clone $log)->whereNotIn('status', ['ok', 'blocked'])->orderByDesc('id')->first(['status', 'endpoint', 'created_at']);
            $failingNow = $lastBad && (! $lastOk || Carbon::parse($lastBad->created_at)->gt(Carbon::parse($lastOk)));
            if (! $on && ! $lastOk && ! $lastBad) {
                continue;
            }
            $state = ! $on ? 'off' : ($failingNow ? 'down' : 'up');
            $rows[] = $this->row('Real estate data', $name, $state, $lastOk,
                $failingNow ? 'Last request ('.$lastBad->endpoint.') failed: '.$lastBad->status.', '.Carbon::parse($lastBad->created_at)->diffForHumans().'.' : null,
                $lastOk || $lastBad ? 'Used on request, not on a schedule.' : 'Set up; not used yet. Used on request, not on a schedule.');
        }

        return $rows;
    }
}
