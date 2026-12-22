<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Jobs\ImportBlacksyncCalls;
use Webkul\Workspace\Platform\BlacksyncCallHistory;

class BlacksyncCallsCommand extends Command
{
    protected $signature = 'workspace:blacksync-calls {--limit=150 : Leads to look up in this run} {--organization= : Look up one lead now}';

    protected $description = 'Bring BlackSync AI call history (summaries, transcripts, outcomes) into lead files, newest leads first';

    public function handle(BlacksyncCallHistory $history): int
    {
        if (! $history->connection()) {
            $this->line('No BlackSync account is connected (Settings → BlackSync voice platform). Nothing to do.');

            return self::SUCCESS;
        }
        if ($id = (int) $this->option('organization')) {
            $result = $history->import($id);
            $this->info("Found {$result['found']} BlackSync calls, added {$result['added']}.");

            return self::SUCCESS;
        }
        $queued = 0;
        $ids = DB::table('persons')->whereNotNull('organization_id')->where('contact_numbers', 'like', '%[0-9]%')
            ->orderByDesc('updated_at')->distinct()->limit(5000)->pluck('organization_id');
        foreach ($ids as $id) {
            if ($queued >= (int) $this->option('limit')) {
                break;
            }
            if (! $history->fresh($id)) {
                ImportBlacksyncCalls::dispatch($id);
                $queued++;
            }
        }
        $this->info("Queued {$queued} leads for BlackSync call history.");

        return self::SUCCESS;
    }
}
