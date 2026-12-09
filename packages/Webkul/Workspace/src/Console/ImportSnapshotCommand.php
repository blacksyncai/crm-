<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Webkul\Lead\Models\PipelineProxy;
use Webkul\Lead\Models\StageProxy;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\SyncRun;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Sync\Importer;
use Webkul\Workspace\Sync\Providers\SnapshotProvider;

class ImportSnapshotCommand extends Command
{
    protected $signature = 'workspace:import-snapshot {file? : Normalized JSON export, or deployment environment chunks}';

    protected $description = 'Import a normalized connector export with external IDs and explicit pipeline mapping';

    public function handle(): int
    {
        $json = $this->argument('file') ? file_get_contents($this->argument('file')) : $this->environmentPayload();
        if (! $json) {
            $this->error('No snapshot supplied.');

            return self::FAILURE;
        }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        foreach (['companies', 'contacts', 'deals', 'pipelines'] as $key) {
            if (! isset($data[$key]) || ! is_array($data[$key])) {
                throw new RuntimeException('Invalid snapshot section: '.$key);
            }
        }
        $hash = hash('sha256', $json);
        $integration = Integration::query()->where('provider', 'close')->orderBy('id')->first();
        if (($integration?->credentials['snapshot_hash'] ?? null) === $hash) {
            $this->info('Snapshot already imported: '.$hash);

            return self::SUCCESS;
        }

        $report = Notifier::muted(fn () => DB::transaction(function () use ($data, $hash, $integration) {
            $owner = UserProxy::modelClass()::query()->where('status', 1)->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))->orderBy('id')->firstOrFail();
            $integration ??= Integration::query()->create([
                'provider' => 'close', 'name' => 'Close · connector import', 'credentials' => [],
                'auto_sync' => false, 'status' => 'idle', 'user_id' => $owner->id, 'created_by' => $owner->id,
            ]);
            foreach ($data['pipelines'] as $definition) {
                $pipeline = PipelineProxy::modelClass()::query()->firstOrCreate(['name' => $definition['name']], ['is_default' => 0, 'rotten_days' => 30]);
                if ($definition['name'] === 'SMB Sales') {
                    PipelineProxy::modelClass()::query()->where('id', '!=', $pipeline->id)->update(['is_default' => 0]);
                    $pipeline->update(['is_default' => 1]);
                }
                foreach ($definition['stages'] as $index => $stage) {
                    StageProxy::modelClass()::query()->firstOrCreate([
                        'lead_pipeline_id' => $pipeline->id, 'code' => $stage['state'] === 'open' ? Str::slug($stage['name']) : $stage['state'],
                    ], ['name' => $stage['name'], 'probability' => $stage['state'] === 'won' ? 100 : ($stage['state'] === 'lost' ? 0 : 50), 'sort_order' => $index + 1]);
                }
            }
            $run = SyncRun::query()->create(['integration_id' => $integration->id, 'status' => 'running', 'started_at' => now(), 'triggered_by' => $owner->id]);
            $stats = (new Importer($integration, new SnapshotProvider($data), $run))->run();
            if (collect($stats)->sum('failed') > 0) {
                throw new RuntimeException('Snapshot import rolled back: '.json_encode($run->fresh()->stats));
            }
            foreach (['companies' => 'company', 'contacts' => 'contact', 'deals' => 'deal'] as $kind => $type) {
                $expected = array_column($data[$kind], 'id');
                $found = DB::table('workspace_sync_links')->where('integration_id', $integration->id)->where('external_type', $type)->whereIn('external_id', $expected)->count();
                if ($found !== count(array_unique($expected))) {
                    throw new RuntimeException('Incomplete external ID coverage: '.$kind);
                }
            }
            $writtenDeals = DB::table('workspace_sync_links as links')
                ->join('leads', 'leads.id', '=', 'links.entity_id')
                ->join('lead_pipelines as pipelines', 'pipelines.id', '=', 'leads.lead_pipeline_id')
                ->join('lead_pipeline_stages as stages', 'stages.id', '=', 'leads.lead_pipeline_stage_id')
                ->where('links.integration_id', $integration->id)->where('links.external_type', 'deal')
                ->select('links.external_id', 'pipelines.name as pipeline', 'stages.name as stage', 'stages.code', 'leads.lead_value')
                ->get()->keyBy('external_id');
            foreach ($data['deals'] as $expected) {
                $written = $writtenDeals->get($expected['id']);
                $state = $expected['state'] ?? 'open';
                if (! $written || $written->pipeline !== $expected['pipeline']
                    || ($state === 'open' ? $written->stage !== $expected['stage'] : $written->code !== $state)
                    || round((float) $written->lead_value, 2) !== round((float) ($expected['value'] ?? 0), 2)) {
                    throw new RuntimeException('Pipeline, stage or value verification failed: '.$expected['id']);
                }
            }
            $run->update(['status' => 'completed', 'finished_at' => now()]);
            $integration->update(['credentials' => array_merge($integration->credentials ?? [], ['snapshot_hash' => $hash]), 'last_synced_at' => now(), 'status' => 'idle', 'last_error' => null]);

            return ['integration_id' => $integration->id, 'stats' => $stats, 'pipelines' => collect($data['deals'])->countBy('pipeline')->all(), 'pipeline_ids' => PipelineProxy::modelClass()::query()->whereIn('name', array_column($data['pipelines'], 'name'))->pluck('id', 'name')->all(), 'snapshot_hash' => $hash];
        }));
        $this->info('SNAPSHOT_IMPORT_COMPLETE '.json_encode($report));

        return self::SUCCESS;
    }

    protected function environmentPayload(): string|false
    {
        $count = (int) getenv('WORKSPACE_IMPORT_CHUNKS');
        if ($count < 1 || $count > 100) {
            return false;
        }
        $encoded = '';
        for ($i = 0; $i < $count; $i++) {
            $encoded .= getenv('WORKSPACE_IMPORT_DATA_'.$i);
        }
        $compressed = base64_decode($encoded, true);

        return $compressed === false ? false : gzdecode($compressed, 20 * 1024 * 1024);
    }
}
