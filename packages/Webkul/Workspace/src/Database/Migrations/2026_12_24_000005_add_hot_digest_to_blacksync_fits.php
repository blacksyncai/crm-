<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a company turned into a hot BlackSync fit, and whether the daily digest has told its owner yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_blacksync_fits', function (Blueprint $table) {
            if (! Schema::hasColumn('workspace_blacksync_fits', 'hot_at')) {
                $table->timestamp('hot_at')->nullable()->index();
            }
            if (! Schema::hasColumn('workspace_blacksync_fits', 'hot_digested_at')) {
                $table->timestamp('hot_digested_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('workspace_blacksync_fits', function (Blueprint $table) {
            $table->dropColumn(['hot_at', 'hot_digested_at']);
        });
    }
};
