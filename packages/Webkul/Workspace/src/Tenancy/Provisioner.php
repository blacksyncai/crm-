<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Workspace\Repositories\IndustryRepository;

/** Creates a self-serve workspace: its registry row, database, schema and owner. */
class Provisioner
{
    public const TRIAL_DAYS = 30;

    public function __construct(protected Tenancy $tenancy) {}

    /** Registers the workspace and its owner; the database is built by provision(). */
    public function register(string $name, string $email, ?string $ownerName, array $data = []): object
    {
        $central = $this->tenancy->central();
        $email = mb_strtolower(trim($email));
        abort_if($central->table('workspace_tenant_members')->whereRaw('LOWER(email) = ?', [$email])->exists(), 409, 'This email already belongs to a BlackSync workspace. Sign in instead.');
        $base = Str::slug(Str::limit($name, 24, '')) ?: 'workspace';

        return $central->transaction(function () use ($central, $name, $email, $ownerName, $data, $base) {
            do {
                $slug = $base.'-'.Str::lower(Str::random(5));
            } while ($central->table('workspace_tenants')->where('slug', $slug)->exists());
            $id = $central->table('workspace_tenants')->insertGetId([
                'slug' => $slug, 'name' => mb_substr($name, 0, 150), 'database' => 'ws_'.str_replace('-', '_', $slug),
                'owner_email' => $email, 'owner_name' => $ownerName, 'status' => 'provisioning', 'data' => json_encode($data),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $central->table('workspace_tenant_members')->insert(['tenant_id' => $id, 'email' => $email, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);

            return $central->table('workspace_tenants')->find($id);
        });
    }

    /** Builds the database. Safe to retry: every step is idempotent. */
    public function provision(object $tenant): object
    {
        $central = $this->tenancy->central();
        abort_unless(preg_match('/^ws_[a-z0-9_]{3,60}$/', $tenant->database), 500, 'Invalid workspace database name.');
        try {
            $central->statement('CREATE DATABASE IF NOT EXISTS `'.$tenant->database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $this->tenancy->run($tenant, function () use ($tenant) {
                Artisan::call('migrate', ['--force' => true]);
                $fresh = ! DB::table('users')->exists();
                if ($fresh) {
                    Artisan::call('db:seed', ['--force' => true]);
                }
                $data = json_decode($tenant->data ?? '[]', true) ?: [];
                $owner = DB::table('users')->orderBy('id')->first();
                $adminRole = DB::table('roles')->where('permission_type', 'all')->orderBy('id')->value('id') ?? $owner->role_id;
                DB::table('users')->where('id', $owner->id)->update([
                    'name' => $tenant->owner_name ?: Str::before($tenant->owner_email, '@'), 'email' => $tenant->owner_email,
                    'password' => Hash::make(Str::random(64)), 'status' => 1, 'role_id' => $adminRole, 'view_permission' => 'global', 'updated_at' => now(),
                ]);
                app(DatabaseManager::class)->markInstallationCompleted();
                $pipelineId = self::industryPipeline($data['onboarding']['industry'] ?? null, $data['onboarding']['custom_industry'] ?? null);
                if ($fresh) {
                    self::ownIndustries($data['onboarding']['industry'] ?? null, $data['onboarding']['custom_industry'] ?? null);
                    if ($pipelineId) {
                        self::dropStockPipeline($pipelineId);
                    }
                }
                if (! empty($data['onboarding']) && ! DB::table('workspace_records')->where('kind', 'onboarding')->exists()) {
                    DB::table('workspace_records')->insert(['kind' => 'onboarding', 'user_id' => $owner->id, 'title' => $tenant->name, 'status' => 'complete',
                        'data' => json_encode($data['onboarding'] + ['completed_at' => now()->toIso8601String()]), 'created_at' => now(), 'updated_at' => now()]);
                }
            });
            $central->table('workspace_tenants')->where('id', $tenant->id)->update([
                'status' => $tenant->status === 'provisioning' ? 'trialing' : $tenant->status,
                'trial_ends_at' => $tenant->trial_ends_at ?? now()->addDays(self::TRIAL_DAYS), 'ready_at' => $tenant->ready_at ?? now(), 'error' => null, 'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $central->table('workspace_tenants')->where('id', $tenant->id)->update(['status' => 'failed', 'error' => Str::limit($exception->getMessage(), 1000), 'updated_at' => now()]);
            throw $exception;
        }

        return $central->table('workspace_tenants')->find($tenant->id);
    }

    /** Brings every workspace database up to the current schema (run after deploys). */
    public function migrateAll(?callable $report = null): void
    {
        foreach ($this->tenancy->central()->table('workspace_tenants')->whereNotNull('ready_at')->whereNotIn('status', ['failed', 'deleted'])->get() as $tenant) {
            try {
                $this->tenancy->run($tenant, fn () => Artisan::call('migrate', ['--force' => true]));
                $report && $report($tenant->slug.': migrated');
            } catch (Throwable $exception) {
                report($exception);
                $report && $report($tenant->slug.': '.$exception->getMessage());
            }
        }
    }

    /**
     * A new workspace's own sales pipeline, from the industry it chose: made the default so the board, Home and
     * imports use it. Only in a workspace with no deals yet, and never twice. Krayin's stock pipeline is left alone.
     */
    /**
     * A new workspace starts with only its own industry. The migration seeds BlackSync's prospecting
     * verticals (Business Brokers, Funeral Homes...), which mean nothing to a client's book of business.
     */
    public static function ownIndustries(?string $industry, ?string $custom = null): void
    {
        DB::table('workspace_industries')->whereNotIn('id', DB::table('workspace_industry_assignments')->whereNotNull('industry_id')->select('industry_id'))->delete();
        $templates = require __DIR__.'/../Config/onboarding.php';
        $name = $industry === 'other' ? trim((string) $custom) : (string) ($templates[$industry]['name'] ?? '');
        if ($name !== '') {
            app(IndustryRepository::class)->named(mb_substr($name, 0, 120));
        }
    }

    /** A new workspace with its own industry pipeline doesn't also need the stock "Default Pipeline". */
    public static function dropStockPipeline(int $keepId): void
    {
        $stock = DB::table('lead_pipelines')->where('id', '!=', $keepId)->where('name', 'Default Pipeline')->pluck('id');
        $unused = $stock->reject(fn ($id) => DB::table('leads')->where('lead_pipeline_id', $id)->exists());
        if ($unused->isNotEmpty()) {
            DB::transaction(function () use ($unused, $keepId) {
                if (Schema::hasTable('web_forms')) {
                    DB::table('web_forms')->whereIn('lead_pipeline_id', $unused)->update(['lead_pipeline_id' => $keepId]);
                }
                DB::table('lead_pipeline_stages')->whereIn('lead_pipeline_id', $unused)->delete();
                DB::table('lead_pipelines')->whereIn('id', $unused)->delete();
            });
        }
    }

    public static function industryPipeline(?string $industry, ?string $custom = null): ?int
    {
        $templates = require __DIR__.'/../Config/onboarding.php';
        $template = $templates[$industry] ?? null;
        if (! $template || DB::table('leads')->exists()) {
            return null;
        }
        $name = $industry === 'other' && $custom ? mb_substr($custom, 0, 80).' Sales' : $template['name'].' Pipeline';
        if ($existing = DB::table('lead_pipelines')->where('name', $name)->value('id')) {
            return (int) $existing;
        }

        return DB::transaction(function () use ($template, $name) {
            $id = DB::table('lead_pipelines')->insertGetId(['name' => $name, 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
            $order = 1;
            foreach ($template['stages'] as $stage) {
                DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $stage, 'code' => Str::slug($stage), 'sort_order' => $order, 'probability' => min(90, $order * 15)]);
                $order++;
            }
            DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $template['won'], 'code' => 'won', 'sort_order' => $order++, 'probability' => 100]);
            DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $template['lost'], 'code' => 'lost', 'sort_order' => $order, 'probability' => 0]);
            DB::table('lead_pipelines')->where('id', '!=', $id)->update(['is_default' => 0]);
            DB::table('lead_pipelines')->where('id', $id)->update(['is_default' => 1]);

            return $id;
        });
    }
}
