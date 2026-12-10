<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Workspace\Services\IndustryClassifier;

return new class extends Migration
{
    public function up(): void
    {
        app(IndustryClassifier::class)->run();
    }

    public function down(): void
    { /* Classification is additive metadata; preserve reviewed decisions. */
    }
};
