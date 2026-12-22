<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What Jarvis remembers for each person: their stated preferences, in their words. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workspace_agent_memories')) {
            return;
        }
        Schema::create('workspace_agent_memories', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->string('note', 300);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_agent_memories');
    }
};
