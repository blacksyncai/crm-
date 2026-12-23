<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Workspace\Platform\InboundBoard;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * The Inbound board for website form leads: its own pipeline, and website form connections now land new submissions in
 * "New inbound lead". Each connection keeps its earlier pipeline under data.previous_pipeline. No existing deal moves.
 */
return new class extends Migration
{
    public function up(): void
    {
        // BlackSync's own board: client workspaces keep their own pipelines.
        if (app(Tenancy::class)->current()) {
            return;
        }
        InboundBoard::install();
        InboundBoard::route();
    }

    public function down(): void {}
};
