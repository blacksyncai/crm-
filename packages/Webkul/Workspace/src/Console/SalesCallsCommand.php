<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Platform\SalesCalls;

class SalesCallsCommand extends Command
{
    protected $signature = 'workspace:sales-calls {--days=30 : How far back to look in the inbox}';

    protected $description = 'Log meeting recaps from note-takers (Fathom, Fireflies, Otter…) in the inbox as sales calls on their leads';

    public function handle(SalesCalls $calls): int
    {
        $this->info('Logged '.$calls->importRecaps(max(1, (int) $this->option('days'))).' sales calls from meeting recaps.');

        return self::SUCCESS;
    }
}
