<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_user_preferences', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('user_id')->unique();
            $t->string('timezone', 64)->nullable();
            $t->timestamps();
        });
        // One row per run of workspace:timezone migrate on this database; the latest row says where its times stand.
        Schema::create('workspace_timezone_state', function (Blueprint $t) {
            $t->id();
            $t->string('from_zone', 64);
            $t->string('backup_database', 64);
            $t->timestamp('migrated_at')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->json('report')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_timezone_state');
        Schema::dropIfExists('workspace_user_preferences');
    }
};
