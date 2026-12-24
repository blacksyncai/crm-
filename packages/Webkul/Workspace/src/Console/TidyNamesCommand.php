<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Platform\NameTidier;

/**
 * Renames contacts named only by a phone number and companies with import placeholder names.
 *
 *   workspace:tidy-names preview         list what would change; changes nothing
 *   workspace:tidy-names apply           rename, keeping every old name
 *   workspace:tidy-names undo --batch=X  put a batch's old names back
 *   workspace:tidy-names deals --batch=X [--apply]  match deal titles to a batch's renamed companies
 */
class TidyNamesCommand extends Command
{
    protected $signature = 'workspace:tidy-names {action=preview : preview, apply, undo or deals} {--batch= : Batch to undo or to follow for deals} {--apply : With deals, make the change}';

    protected $description = 'Give phone-number contacts and placeholder companies real names, with undo.';

    public function handle(NameTidier $tidier): int
    {
        $action = (string) $this->argument('action');
        if ($action === 'undo') {
            $batch = (string) $this->option('batch');
            if ($batch === '') {
                $this->error('Pass --batch.');

                return self::FAILURE;
            }
            $this->info('Restored '.$tidier->undo($batch).' names from batch '.$batch.'.');

            return self::SUCCESS;
        }

        if ($action === 'deals') {
            $batch = (string) $this->option('batch');
            if ($batch === '') {
                $this->error('Pass --batch.');

                return self::FAILURE;
            }
            $plan = $tidier->dealPlan($batch);
            foreach ($plan as $c) {
                $this->line(sprintf('tidy-names deal #%d: "%s" -> "%s"', $c['id'], $c['old'], $c['new']));
            }
            $this->info(sprintf('tidy-names: %d deal titles %s.', count($plan), $this->option('apply') ? 'to rename' : 'would be renamed'));
            if ($this->option('apply') && $plan) {
                $deals = $tidier->apply($plan);
                $this->info('tidy-names: applied as batch '.$deals.'. Undo: php artisan workspace:tidy-names undo --batch='.$deals);
            }

            return self::SUCCESS;
        }

        $plan = $tidier->plan();
        foreach ($plan as $c) {
            $this->line(sprintf('tidy-names %s #%d: "%s" -> "%s" (%s)', $c['type'], $c['id'], $c['old'], $c['new'], $c['reason']));
        }
        $people = count(array_filter($plan, fn ($c) => $c['type'] === 'person'));
        $this->info(sprintf('tidy-names: %d contacts and %d companies %s.', $people, count($plan) - $people, $action === 'apply' ? 'to rename' : 'would be renamed'));
        if ($action !== 'apply') {
            return self::SUCCESS;
        }
        $batch = $tidier->apply($plan);
        $this->info('tidy-names: applied as batch '.$batch.'. Undo: php artisan workspace:tidy-names undo --batch='.$batch);

        return self::SUCCESS;
    }
}
