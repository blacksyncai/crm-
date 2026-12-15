<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\Workspace\Services\ClerkAuth;

it('preserves existing identity rows during the schema upgrade and refuses destructive rollback', function () {
    $original = DB::getDefaultConnection();
    $hub = DB::connection($original);
    $database = 'clerk_upgrade_'.bin2hex(random_bytes(8));
    $connection = $hub->getConfig();
    $connection['database'] = $database;
    $connection['url'] = null;
    $connection['name'] = 'clerk_upgrade';
    config(['database.connections.clerk_upgrade' => $connection]);
    $hub->statement('CREATE DATABASE `'.$database.'`');
    try {
        DB::setDefaultConnection('clerk_upgrade');
        Schema::clearResolvedInstance('db.schema');
        Schema::create('users', fn (Blueprint $table) => $table->increments('id'));
        DB::table('users')->insert(['id' => 1]);
        $old = require base_path('packages/Webkul/Workspace/src/Database/Migrations/2026_12_09_000003_create_workspace_clerk_identities.php');
        $old->up();
        DB::table('workspace_clerk_identities')->insert(['user_id' => 1, 'clerk_user_id' => 'user_Original', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
        $before = DB::table('workspace_clerk_identities')->first();
        $clerk = Mockery::mock(ClerkAuth::class);
        $clerk->shouldReceive('configured')->andReturn(true);
        $clerk->shouldReceive('issuer')->twice()->andReturn('https://old.clerk.accounts.dev');
        app()->instance(ClerkAuth::class, $clerk);
        $migration = require base_path('packages/Webkul/Workspace/src/Database/Migrations/2026_12_16_000001_namespace_clerk_identities_by_issuer.php');
        $migration->up();
        $compatibility = require base_path('packages/Webkul/Workspace/src/Database/Migrations/2026_12_16_000002_preserve_legacy_clerk_writes_during_cutover.php');
        $compatibility->up();
        DB::table('users')->insert(['id' => 2]);
        DB::table('workspace_clerk_identities')->insert(['user_id' => 2, 'clerk_user_id' => 'user_LegacyReplica']);
        expect(DB::table('workspace_clerk_identities')->where('user_id', 2)->value('issuer'))->toBe('https://old.clerk.accounts.dev');
        DB::table('workspace_clerk_identities')->where('user_id', 2)->delete();
        $after = DB::table('workspace_clerk_identities')->first();
        expect($after->issuer)->toBe('https://old.clerk.accounts.dev');
        foreach ((array) $before as $key => $value) {
            expect($after->{$key})->toBe($value);
        }
        DB::table('workspace_clerk_identities')->insert(['issuer' => 'https://new.clerk.accounts.dev', 'user_id' => 1, 'clerk_user_id' => 'user_New']);
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'No links were removed.');
        expect(DB::table('workspace_clerk_identities')->count())->toBe(2);
        // A user ID is unique within each issuer, so parallel exchanges cannot duplicate links.
        expect(fn () => DB::table('workspace_clerk_identities')->insert(['issuer' => 'https://new.clerk.accounts.dev', 'user_id' => 1, 'clerk_user_id' => 'user_Another']))->toThrow(QueryException::class);
    } finally {
        DB::disconnect('clerk_upgrade');
        DB::setDefaultConnection($original);
        Schema::clearResolvedInstance('db.schema');
        $hub->statement('DROP DATABASE `'.$database.'`');
        DB::purge('clerk_upgrade');
        app()->forgetInstance(ClerkAuth::class);
    }
});
