<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_assets', function (Blueprint $t) {
            $t->id();
            $t->string('entity_type', 20);
            $t->unsignedInteger('entity_id');
            $t->string('path')->nullable();
            $t->longText('content')->nullable();
            $t->string('mime', 80)->nullable();
            $t->string('source', 20)->default('initials');
            $t->string('status', 20)->default('unavailable');
            $t->string('source_url', 2000)->nullable();
            $t->string('error', 255)->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->unique(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_assets');
    }
};
