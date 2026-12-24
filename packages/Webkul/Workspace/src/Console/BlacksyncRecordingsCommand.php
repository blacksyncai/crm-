<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Platform\BlacksyncCallHistory;
use Webkul\Workspace\Platform\CallRecordings;

class BlacksyncRecordingsCommand extends Command
{
    protected $signature = 'workspace:blacksync-recordings {--limit=100 : Calls to check in this run}';

    protected $description = 'Fill in recording links on BlackSync AI calls stored before blacksync.si sent them';

    public function handle(CallRecordings $recordings, BlacksyncCallHistory $history): int
    {
        if (! $history->connection()) {
            $this->line('No BlackSync account is connected. Nothing to do.');

            return self::SUCCESS;
        }
        $result = $recordings->backfill((int) $this->option('limit'));
        $this->info("Checked {$result['checked']} calls, added {$result['added']} recordings.");

        return self::SUCCESS;
    }
}
