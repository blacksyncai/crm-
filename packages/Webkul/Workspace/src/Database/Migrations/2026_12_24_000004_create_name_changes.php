<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every automatic rename of a contact or company, so `workspace:tidy-names undo` can put the old name back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workspace_name_changes')) {
            return;
        }
        Schema::create('workspace_name_changes', function (Blueprint $table) {
            $table->id();
            $table->string('batch', 40)->index();
            $table->string('record_type', 20);
            $table->unsignedInteger('record_id');
            $table->string('old_name');
            $table->string('new_name');
            $table->string('reason', 120);
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_name_changes');
    }
};
