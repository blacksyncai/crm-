<?php

namespace Webkul\Workspace\Sync\Providers;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Sync\Provider;

/** A normalized, authenticated connector export; never makes outbound requests. */
class SnapshotProvider extends Provider
{
    public static function key(): string
    {
        return 'close';
    }

    public static function label(): string
    {
        return 'Close';
    }

    public static function fields(): array
    {
        return [];
    }

    public function test(): string
    {
        return 'Close connector export';
    }

    protected function http(): PendingRequest
    {
        return Http::withOptions(['timeout' => 1]);
    }

    public function matchContactsByEmail(): bool
    {
        // Connector IDs are authoritative, including distinct contacts sharing an email.
        return false;
    }

    public function users(): iterable
    {
        return $this->credentials['users'] ?? [];
    }

    public function companies(?CarbonInterface $since = null): iterable
    {
        return $this->credentials['companies'] ?? [];
    }

    public function contacts(?CarbonInterface $since = null): iterable
    {
        return $this->credentials['contacts'] ?? [];
    }

    public function deals(?CarbonInterface $since = null): iterable
    {
        return $this->credentials['deals'] ?? [];
    }

    public function activities(?CarbonInterface $since = null): iterable
    {
        return $this->credentials['activities'] ?? [];
    }
}
