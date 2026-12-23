<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Workspace\Platform\InboundBoard;

/**
 * The Inbound board for website form leads: its own pipeline, and website form connections now land new submissions in
 * "New inbound lead". Each connection keeps its earlier pipeline under data.previous_pipeline. No existing deal moves.
 */
return new class extends Migration
{
    public function up(): void
    {
        InboundBoard::install();
        InboundBoard::route();
    }

    public function down(): void {}
};
