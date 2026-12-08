<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\SyncRunProxy;
use Webkul\Workspace\Sync\SyncManager;

class SyncCommand extends Command
{
    protected $signature = 'workspace:sync
        {integration? : Integration id to sync now, in this process}
        {--due : Queue syncs for every integration that is due}
        {--full : Import everything instead of only what changed}';

    protected $description = 'Sync records from connected CRMs (Close, HubSpot, Pipedrive)';

    public function handle(SyncManager $manager): int
    {
        if ($this->option('due')) {
            $this->info($manager->dispatchDue().' sync(s) queued.');

            return self::SUCCESS;
        }

        $integrations = $this->argument('integration')
            ? Integration::query()->whereKey($this->argument('integration'))->get()
            : Integration::query()->get();

        if ($integrations->isEmpty()) {
            $this->warn('No integrations found.');

            return self::FAILURE;
        }

        foreach ($integrations as $integration) {
            $this->line("Syncing {$integration->name} ({$integration->provider})...");

            $run = SyncRunProxy::modelClass()::query()->create([
                'integration_id' => $integration->id,
                'status' => 'queued',
                'is_incremental' => ! $this->option('full') && $manager->lastSuccess($integration) !== null,
            ]);

            $run = $manager->execute($run);

            if ($run->status === 'completed') {
                $this->info("Done: {$run->total('created')} created, {$run->total('updated')} updated, {$run->total('failed')} failed.");
            } else {
                $this->error("Failed: {$run->error}");
            }
        }

        return self::SUCCESS;
    }
}
