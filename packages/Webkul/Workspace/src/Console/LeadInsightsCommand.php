<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Platform\WebsiteForms;
use Webkul\Workspace\Services\LeadInsights;

class LeadInsightsCommand extends Command
{
    protected $signature = 'workspace:lead-insights {--limit=40}';

    protected $description = 'Add new website-form leads from synced mail, then refresh email memory, inbound/outbound and stage suggestions for the leads that waited longest';

    public function handle(WebsiteForms $forms, LeadInsights $insights): int
    {
        $added = $forms->import();
        $done = $insights->refreshBatch((int) $this->option('limit'));
        $this->line("Website leads: {$added['added']} added, {$added['skipped']} skipped, {$added['failed']} failed. Insights refreshed for {$done} leads.");

        return self::SUCCESS;
    }
}
