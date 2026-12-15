<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\Workspace\Services\ClerkAuth;

return new class extends Migration
{
    public function up(): void
    {
        $clerk = app(ClerkAuth::class);
        $issuer = config('workspace.clerk.migration_from') ?: ($clerk->configured() ? $clerk->issuer() : null);
        if (! $issuer) {
            return;
        }
        // Old replicas omit issuer when writing: keep those writes attached to the source.
        Schema::table('workspace_clerk_identities', fn (Blueprint $table) => $table->string('issuer', 191)->nullable()->default($issuer)->change());
        DB::table('workspace_clerk_identities')->whereNull('issuer')->update(['issuer' => $issuer]);
        logger()->info('Clerk cutover compatibility ready', ['source_issuer' => $issuer, 'identity_count' => DB::table('workspace_clerk_identities')->count(), 'unclassified_identity_count' => DB::table('workspace_clerk_identities')->whereNull('issuer')->count()]);
    }

    public function down(): void
    {
        Schema::table('workspace_clerk_identities', fn (Blueprint $table) => $table->string('issuer', 191)->nullable()->default(null)->change());
    }
};
