<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Database-per-workspace isolation.
 *
 * The main database holds BlackSync's own CRM (the "main" workspace) plus the
 * registry of self-serve workspaces. Activating a workspace points the default
 * database connection, cache folder and file storage at that workspace, so every
 * query, Eloquent or raw, only ever sees that workspace's data.
 */
class Tenancy
{
    public const MAIN = '__main';

    public const CENTRAL = 'central';

    /** Paths reached without a browser session; their URLs carry /t/{slug}. */
    public const STATELESS = ['mcp', 'workspace-mcp/oauth/register', 'workspace-mcp/oauth/token', 'workspace-mcp/oauth/revoke', '.well-known/', 'workspace-telephony/', 'workspace-twilio/', 'workspace-ingest/'];

    protected ?object $tenant = null;

    protected ?array $main = null;

    /** Sets up the fixed connection to the main database. Call once at boot, before any switch. */
    public function boot(): void
    {
        $default = config('database.default');
        $base = config("database.connections.{$default}");
        $this->main = [
            'connection' => $default,
            'database' => $base['database'] ?? null,
            'cache' => config('cache.stores.file.path'),
            'local' => config('filesystems.disks.local.root'),
            'public' => config('filesystems.disks.public.root'),
            'public_url' => config('filesystems.disks.public.url'),
            'plivo' => config('workspace.mailboxes.plivo') ?? null,
        ];
        config(['database.connections.'.self::CENTRAL => $base]);
        if (config('session.driver') === 'database') {
            config(['session.connection' => self::CENTRAL]);
        }
        config(['queue.connections.database.connection' => self::CENTRAL, 'queue.failed.database' => self::CENTRAL, 'queue.batching.database' => self::CENTRAL]);
        URL::formatPathUsing(fn (string $path) => $this->formatPath($path));
    }

    public function central()
    {
        return DB::connection(self::CENTRAL);
    }

    public function current(): ?object
    {
        return $this->tenant;
    }

    public function key(): string
    {
        return $this->tenant->slug ?? self::MAIN;
    }

    public function isMain(): bool
    {
        return $this->tenant === null;
    }

    public function find(string $slug): ?object
    {
        return $slug === self::MAIN ? null : $this->central()->table('workspace_tenants')->where('slug', $slug)->first();
    }

    /** The ready workspace an email belongs to, if any. */
    public function forEmail(string $email): ?object
    {
        return $this->central()->table('workspace_tenants as t')->join('workspace_tenant_members as m', 'm.tenant_id', '=', 't.id')
            ->whereRaw('LOWER(m.email) = ?', [mb_strtolower(trim($email))])->select('t.*')->first();
    }

    /** Switches every database query, cache and file to a workspace (null = main). */
    public function activate(?object $tenant): void
    {
        if (($tenant->id ?? null) === ($this->tenant->id ?? null)) {
            return;
        }
        abort_if($tenant && ! in_array($tenant->status, ['trialing', 'active', 'past_due', 'expired', 'canceled', 'suspended', 'provisioning']), 503, 'This workspace is not available.');
        $connection = $this->main['connection'];
        $slug = $tenant->slug ?? null;
        DB::purge($connection);
        config([
            "database.connections.{$connection}.database" => $tenant->database ?? $this->main['database'],
            'cache.stores.file.path' => $slug ? $this->main['cache'].'/tenants/'.$slug : $this->main['cache'],
            'filesystems.disks.local.root' => $slug ? $this->main['local'].'/tenants/'.$slug : $this->main['local'],
            'filesystems.disks.public.root' => $slug ? $this->main['public'].'/tenants/'.$slug : $this->main['public'],
            'filesystems.disks.public.url' => $slug ? rtrim((string) $this->main['public_url'], '/').'/tenants/'.$slug : $this->main['public_url'],
            // Shared phone credentials belong to BlackSync; a workspace brings its own.
            'workspace.mailboxes.plivo' => $slug ? ['auth_id' => null, 'auth_token' => null] : $this->main['plivo'],
        ]);
        DB::reconnect($connection);
        app('cache')->forgetDriver('file');
        Cache::clearResolvedInstances();
        Storage::forgetDisk(['local', 'public']);
        foreach (['workspace.asset_records'] as $scoped) {
            app()->forgetInstance($scoped);
        }
        $this->tenant = $tenant;
    }

    public function activateMain(): void
    {
        $this->activate(null);
    }

    /** Runs a callback inside a workspace and switches back afterwards. */
    public function run(?object $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->activate($tenant);
        try {
            return $callback();
        } finally {
            $this->activate($previous);
        }
    }

    /** Stateless URLs generated inside a workspace carry its /t/{slug} prefix. */
    public function formatPath(string $path): string
    {
        if (! $this->tenant || str_starts_with($path, '/t/')) {
            return $path;
        }
        $trimmed = ltrim($path, '/');
        foreach (self::STATELESS as $prefix) {
            if ($trimmed === rtrim($prefix, '/') || str_starts_with($trimmed, $prefix) || ($prefix === 'mcp' && str_starts_with($trimmed, 'mcp/'))) {
                return '/t/'.$this->tenant->slug.$path;
            }
        }

        return $path;
    }

    /** Query parameters that carry the workspace on browser links opened signed out (invitations). */
    public function query(): array
    {
        return $this->tenant ? ['ws' => $this->tenant->slug] : [];
    }

    /** The public base URL of the current workspace's stateless endpoints. */
    public function base(): string
    {
        return rtrim(url('/'), '/').($this->tenant ? '/t/'.$this->tenant->slug : '');
    }

    /** Ready workspaces, for scheduled work. */
    public function all()
    {
        return $this->central()->table('workspace_tenants')->whereNotIn('status', ['provisioning', 'failed', 'deleted'])->whereNotNull('ready_at')->orderBy('id')->get();
    }

    /** Whether the workspace may use the CRM, or only its billing page. */
    public function usable(?object $tenant): bool
    {
        if (! $tenant) {
            return true;
        }

        return match ($tenant->status) {
            'active', 'past_due' => true,
            'trialing' => $tenant->trial_ends_at && now()->lt($tenant->trial_ends_at),
            default => false,
        };
    }

    public function trialDaysLeft(?object $tenant): ?int
    {
        if (! $tenant || $tenant->status !== 'trialing' || ! $tenant->trial_ends_at) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInHours($tenant->trial_ends_at, false) / 24));
    }

    public function refresh(): void
    {
        if ($this->tenant) {
            $this->tenant = $this->central()->table('workspace_tenants')->find($this->tenant->id) ?? $this->tenant;
        }
    }
}
