<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_mail_links', function (Blueprint $t) {
            $t->string('remote_thread_id', 255)->nullable()->index();
            $t->json('metadata')->nullable();
        });
        Schema::create('workspace_mail_people', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('email_id');
            $t->foreign('email_id')->references('id')->on('emails')->cascadeOnDelete();
            $t->unsignedInteger('person_id');
            $t->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $t->unique(['email_id', 'person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_mail_people');
        Schema::table('workspace_mail_links', fn (Blueprint $t) => $t->dropColumn(['remote_thread_id', 'metadata']));
    }
};
