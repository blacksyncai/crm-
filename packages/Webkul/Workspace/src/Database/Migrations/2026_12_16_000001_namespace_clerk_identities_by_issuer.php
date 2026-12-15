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
        // Deploy with the old keys first, before switching the environment keys.
        $issuer = DB::table('workspace_clerk_identities')->exists() ? app(ClerkAuth::class)->issuer() : null;
        Schema::table('workspace_clerk_identities', function (Blueprint $table) {
            $table->string('issuer', 191)->nullable();
            $table->index('user_id', 'workspace_clerk_user_lookup');
        });
        DB::table('workspace_clerk_identities')->update(['issuer' => $issuer]);
        Schema::table('workspace_clerk_identities', function (Blueprint $table) {
            $table->dropUnique('workspace_clerk_identities_user_id_unique');
            $table->dropUnique('workspace_clerk_identities_clerk_user_id_unique');
            $table->unique(['issuer', 'clerk_user_id'], 'workspace_clerk_issuer_subject_unique');
            $table->unique(['issuer', 'user_id'], 'workspace_clerk_issuer_user_unique');
        });
    }

    public function down(): void
    {
        // Refuse a destructive rollback once multiple applications are linked.
        if (DB::table('workspace_clerk_identities')->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1')->exists()
            || DB::table('workspace_clerk_identities')->select('clerk_user_id')->groupBy('clerk_user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Clerk application links must be reconciled before rolling back. No links were removed.');
        }
        Schema::table('workspace_clerk_identities', function (Blueprint $table) {
            $table->unique('user_id');
            $table->unique('clerk_user_id');
            $table->dropUnique('workspace_clerk_issuer_subject_unique');
            $table->dropUnique('workspace_clerk_issuer_user_unique');
            $table->dropIndex('workspace_clerk_user_lookup');
            $table->dropColumn('issuer');
        });
    }
};
