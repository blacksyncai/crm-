<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Runs work across self-serve workspaces:
 *   workspace:tenants migrate            bring every workspace database up to date
 *   workspace:tenants billing            refresh trials and subscriptions from Stripe
 *   workspace:tenants run "workspace:remind"   run any command in every workspace
 */
class TenantsCommand extends Command
{
    protected $signature = 'workspace:tenants {action : migrate, billing or run} {target? : The command for run}';

    protected $description = 'Run maintenance across self-serve workspaces.';

    public function handle(Tenancy $tenancy, Provisioner $provisioner, SaasBilling $billing): int
    {
        $tenancy->activateMain();
        if (! Schema::connection(Tenancy::CENTRAL)->hasTable('workspace_tenants')) {
            return self::SUCCESS;
        }
        match ($this->argument('action')) {
            'migrate' => $provisioner->migrateAll(fn ($line) => $this->line($line)),
            'billing' => $tenancy->all()->each(function ($tenant) use ($billing) {
                rescue(fn () => $billing->sync($tenant), report: true);
            }),
            'run' => $tenancy->all()->filter(fn ($tenant) => $tenancy->usable($tenant))->each(function ($tenant) use ($tenancy) {
                try {
                    $tenancy->run($tenant, fn () => Artisan::call((string) $this->argument('target')));
                } catch (Throwable $exception) {
                    report($exception);
                    $this->warn($tenant->slug.': '.$exception->getMessage());
                }
            }),
            default => $this->error('Unknown action.'),
        };

        return self::SUCCESS;
    }
}
