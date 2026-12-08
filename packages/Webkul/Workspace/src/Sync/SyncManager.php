<?php

namespace Webkul\Workspace\Sync;

use Throwable;
use Webkul\Workspace\Jobs\RunSync;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\SyncRun;
use Webkul\Workspace\Models\SyncRunProxy;
use Webkul\Workspace\Notifications\Notifier;

/**
 * Starts sync runs and carries them out.
 */
class SyncManager
{
    /**
     * Runs still marked running after this many minutes are treated as dead.
     */
    public const STALE_AFTER_MINUTES = 180;

    public function __construct(protected Notifier $notifier) {}

    /**
     * Queue a sync for an integration, or return the one already in progress.
     */
    public function start(Integration $integration, ?int $userId = null, bool $full = false): SyncRun
    {
        if ($integration->isBusy() && ($current = $integration->runs()->whereIn('status', ['queued', 'running'])->first())) {
            return $current;
        }

        $run = SyncRunProxy::modelClass()::query()->create([
            'integration_id' => $integration->id,
            'status' => 'queued',
            'is_incremental' => ! $full && $this->lastSuccess($integration) !== null,
            'triggered_by' => $userId,
        ]);

        $integration->forceFill(['status' => 'queued'])->save();

        RunSync::dispatch($run->id);

        return $run;
    }

    /**
     * Carry out a queued run.
     */
    public function execute(SyncRun $run): SyncRun
    {
        $integration = $run->integration;

        $since = $run->is_incremental ? $this->lastSuccess($integration)?->started_at?->copy()->subMinutes(10) : null;

        $run->forceFill(['status' => 'running', 'started_at' => now()])->save();

        $integration->forceFill(['status' => 'running', 'last_error' => null])->save();

        try {
            $stats = Notifier::muted(fn () => (new Importer($integration, Providers::for($integration), $run))->run($since));

            $run->refresh()->forceFill([
                'status' => 'completed',
                'stats' => ($run->stats ?? []) + $stats,
                'finished_at' => now(),
            ])->save();

            $integration->forceFill(['status' => 'ok', 'last_synced_at' => $run->started_at])->save();

            if ($run->triggered_by) {
                $this->notifier->send($run->triggered_by, 'sync_completed', [
                    'provider' => $integration->name,
                    'created' => $run->total('created'),
                    'updated' => $run->total('updated'),
                ], route('admin.workspace.settings.integrations.index'));
            }
        } catch (Throwable $exception) {
            $this->fail($run, $exception);
        }

        return $run;
    }

    /**
     * Mark a run and its integration failed and tell whoever owns it.
     */
    public function fail(SyncRun $run, Throwable|string $error): void
    {
        $message = $error instanceof Throwable ? $error->getMessage() : $error;

        if ($error instanceof Throwable && ! $error instanceof SyncException) {
            report($error);
        }

        $run->forceFill(['status' => 'failed', 'error' => mb_substr($message, 0, 2000), 'finished_at' => now()])->save();

        $integration = $run->integration;

        $integration->forceFill(['status' => 'failed', 'last_error' => mb_substr($message, 0, 2000)])->save();

        if ($userId = $run->triggered_by ?? $integration->created_by) {
            $this->notifier->send($userId, 'sync_failed', [
                'provider' => $integration->name,
                'error' => mb_substr($message, 0, 300),
            ], route('admin.workspace.settings.integrations.index'));
        }
    }

    /**
     * Queue syncs for integrations that are due, and clear runs whose worker died.
     */
    public function dispatchDue(): int
    {
        $interval = max(5, (int) config('workspace.sync.interval', 60));

        $count = 0;

        SyncRunProxy::modelClass()::query()
            ->whereIn('status', ['queued', 'running'])
            ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->get()
            ->each(fn ($run) => $this->fail($run, trans('workspace::app.integrations.errors.stale')));

        foreach (Integration::query()->where('auto_sync', true)->get() as $integration) {
            if ($integration->isBusy() || ($integration->status === 'failed' && $integration->updated_at->gt(now()->subMinutes($interval)))) {
                continue;
            }

            if (! $integration->last_synced_at || $integration->last_synced_at->lte(now()->subMinutes($interval))) {
                $this->start($integration);

                $count++;
            }
        }

        return $count;
    }

    /**
     * The integration's last completed run.
     */
    public function lastSuccess(Integration $integration): ?SyncRun
    {
        return $integration->runs()->where('status', 'completed')->first();
    }
}
