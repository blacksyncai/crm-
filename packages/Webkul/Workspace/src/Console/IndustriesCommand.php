<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Services\IndustryClassifier;

class IndustriesCommand extends Command
{
    protected $signature = 'workspace:industries';

    protected $description = 'Classify CRM industries from local evidence, preserving manual assignments';

    public function handle(IndustryClassifier $classifier): int
    {
        $this->info('Reviewed '.$classifier->run().' records.');

        return self::SUCCESS;
    }
}
