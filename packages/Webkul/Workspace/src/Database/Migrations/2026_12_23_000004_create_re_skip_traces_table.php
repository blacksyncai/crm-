<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('re_skip_traces')) {
            return;
        }
        Schema::create('re_skip_traces', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('property_id')->index();
            $table->string('source', 24);                     // dataskip
            $table->boolean('found')->default(false);
            $table->string('owner_name', 191)->nullable();
            $table->json('phones')->nullable();               // [{number, type, dnc}]
            $table->json('emails')->nullable();
            $table->json('mailing')->nullable();
            $table->unsignedSmallInteger('charged_cents')->default(0);
            $table->unsignedInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('re_skip_traces');
    }
};
