<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_records', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kind', 32)->index();
            $table->unsignedInteger('organization_id')->nullable();
            $table->foreign('organization_id')->references('id')->on('organizations')->onDelete('cascade');
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            $table->string('title');
            $table->string('status', 32)->default('open');
            $table->timestamp('due_at')->nullable()->index();
            $table->json('data')->nullable();
            $table->string('external_key', 191)->nullable()->unique();
            $table->timestamps();
            $table->index(['organization_id', 'kind']);
        });
        Schema::create('workspace_lead_labels', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->onDelete('cascade');
            $table->string('label', 80);
            $table->unique(['organization_id', 'label']);
        });
        Schema::create('workspace_connections', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kind', 32)->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->string('provider', 32);
            $table->string('address')->default('');
            $table->text('credentials');
            $table->json('data')->nullable();
            $table->string('status', 32)->default('connected');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'user_id', 'provider', 'address'], 'workspace_connection_identity');
        });
        Schema::create('workspace_communications', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('organization_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->onDelete('cascade');
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            $table->unsignedInteger('connection_id')->nullable();
            $table->foreign('connection_id')->references('id')->on('workspace_connections')->onDelete('set null');
            $table->string('kind', 16);
            $table->string('direction', 16)->default('outgoing');
            $table->string('status', 32)->default('queued');
            $table->string('remote_id')->nullable()->index();
            $table->string('request_key', 191)->nullable()->unique();
            $table->string('from_number', 64)->nullable();
            $table->string('to_number', 64)->nullable();
            $table->longText('body')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });
        Schema::create('workspace_mail_links', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('connection_id');
            $table->foreign('connection_id')->references('id')->on('workspace_connections')->onDelete('cascade');
            $table->unsignedInteger('email_id')->unique();
            $table->foreign('email_id')->references('id')->on('emails')->onDelete('cascade');
            $table->string('remote_id', 512);
            $table->unique(['connection_id', 'remote_id'], 'workspace_mail_remote_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['workspace_mail_links', 'workspace_communications', 'workspace_connections', 'workspace_lead_labels', 'workspace_records'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
