<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Whether a lead came to us (inbound) or we went to them (outbound), worked out from its first touch. */
    public function up(): void
    {
        Schema::table('workspace_lead_profiles', function (Blueprint $table) {
            $table->string('channel', 16)->nullable()->after('lifecycle')->index();
            $table->string('channel_reason', 255)->nullable()->after('channel');
            $table->timestamp('insights_at')->nullable()->after('channel_reason')->index();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_lead_profiles', function (Blueprint $table) {
            $table->dropColumn(['channel', 'channel_reason', 'insights_at']);
        });
    }
};
