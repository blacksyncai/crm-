<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Throwable;
use Webkul\Workspace\Platform\Timezones;

/**
 * Moves this database's stored times to UTC. See docs/timezone-runbook.md.
 *
 *   workspace:timezone plan       what would change; changes nothing
 *   workspace:timezone backup     full copy into {database}_tzbak on the same server
 *   workspace:timezone zones      load named time zones into MySQL (daylight saving)
 *   workspace:timezone migrate    shift every time to UTC (needs the backup, APP_TIMEZONE=UTC)
 *   workspace:timezone go         backup + zones + migrate, skipped if already done
 *   workspace:timezone rollback   swap the backup's tables back in
 */
class TimezoneCommand extends Command
{
    protected $signature = 'workspace:timezone {action : plan, backup, zones, migrate, go or rollback} {--from=Asia/Kolkata : The zone times were written in} {--backup= : Backup database name} {--replace-backup : Replace an existing backup}';

    protected $description = 'Move stored times to UTC so each person sees their own time zone.';

    public function handle(Timezones $zones): int
    {
        $from = (string) $this->option('from');
        $backup = $zones->backupName($this->option('backup') ?: null);
        try {
            switch ($this->argument('action')) {
                case 'plan':
                    $this->line(json_encode($zones->plan($from), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    break;
                case 'backup':
                    $counts = $zones->backup($backup, (bool) $this->option('replace-backup'));
                    $this->info('Backed up '.count($counts).' tables ('.array_sum($counts)." rows) to {$backup}.");
                    break;
                case 'zones':
                    $this->info('Loaded '.$zones->loadZones().' time zones. Named zones work: '.($zones->zonesLoaded() ? 'yes' : 'no').'.');
                    break;
                case 'migrate':
                    $this->report($zones->migrate($from, $backup), $zones);
                    break;
                case 'go':
                    if ($zones->migrated()) {
                        $this->info($zones->database().' is already on UTC. Nothing to do.');
                        break;
                    }
                    $counts = $zones->backup($backup, (bool) $this->option('replace-backup'));
                    $this->info('Backed up '.count($counts).' tables ('.array_sum($counts)." rows) to {$backup}.");
                    $this->info('Loaded '.$zones->loadZones().' time zones.');
                    $this->report($zones->migrate($from, $backup), $zones);
                    break;
                case 'rollback':
                    $tables = $zones->rollback($backup);
                    $this->info('Restored '.count($tables)." tables from {$backup}. The converted tables are in ".substr($zones->database(), 0, 50).'_tzrolled.');
                    break;
                default:
                    $this->error('Unknown action. Use plan, backup, zones, migrate, go or rollback.');

                    return self::FAILURE;
            }
        } catch (Throwable $e) {
            $this->error($zones->database().': '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    protected function report(array $updated, Timezones $zones): void
    {
        $this->info($zones->database().': moved '.array_sum($updated).' rows in '.count($updated).' tables to UTC.');
    }
}
