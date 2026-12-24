<?php

namespace Webkul\Workspace\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Repositories\ConnectionRepository;

/**
 * Plivo account access for picking the workspace caller ID: list owned numbers,
 * search purchasable numbers by area code and rent one.
 */
class Plivo
{
    public const APP_NAME = 'blacksync_crm';

    public const BROWSER_APP_NAME = 'blacksync_crm_browser';

    public function __construct(protected Connections $settings) {}

    public function credentials(): array
    {
        return $this->settings->settings('plivo');
    }

    public function configured(): bool
    {
        $credentials = $this->credentials();

        return ! empty($credentials['auth_id']) && ! empty($credentials['auth_token']);
    }

    public function client(): PendingRequest
    {
        abort_unless($this->configured(), 422, 'Add the Plivo Auth ID and Auth token first.');
        $credentials = $this->credentials();

        return Http::baseUrl('https://api.plivo.com/v1/Account/'.rawurlencode($credentials['auth_id']).'/')
            ->withBasicAuth($credentials['auth_id'], $credentials['auth_token'])
            ->acceptJson()
            ->timeout(25);
    }

    /** Numbers already rented on the account, as +E.164. */
    public function ownedNumbers(int $max = 500): array
    {
        $numbers = [];
        for ($offset = 0; $offset < $max; $offset += 20) {
            $response = $this->client()->get('Number/', ['limit' => 20, 'offset' => $offset]);
            if (! $response->successful()) {
                throw ValidationException::withMessages(['number' => 'Plivo did not return your numbers. Check the Auth ID and token.']);
            }
            foreach ($response->json('objects', []) as $number) {
                $numbers[] = [
                    'number' => '+'.ltrim((string) $number['number'], '+'),
                    'region' => $number['region'] ?? '',
                    'voice' => (bool) ($number['voice_enabled'] ?? false),
                    'sms' => (bool) ($number['sms_enabled'] ?? false),
                    'alias' => $number['alias'] ?? '',
                    'app' => trim(basename(rtrim((string) ($number['application'] ?? ''), '/'))),
                ];
            }
            if (! $response->json('meta.next')) {
                break;
            }
        }

        return $numbers;
    }

    public function owns(string $number): bool
    {
        return in_array($number, array_column($this->ownedNumbers(), 'number'), true);
    }

    /** Purchasable local numbers for a US/CA area code (or another country's prefix). */
    public function search(?string $areaCode, string $country = 'US', ?string $region = null, string $type = 'local'): array
    {
        $response = $this->client()->get('PhoneNumber/', array_filter(['country_iso' => $country, 'type' => $type, 'pattern' => $areaCode, 'region' => $region, 'services' => 'voice', 'limit' => 20]));
        if (! $response->successful()) {
            throw ValidationException::withMessages(['area_code' => 'Plivo could not search numbers right now. Try again.']);
        }

        return collect($response->json('objects', []))->map(fn ($number) => [
            'number' => '+'.ltrim((string) $number['number'], '+'),
            'city' => $number['city'] ?? '',
            'region' => $number['region'] ?? '',
            'monthly' => (float) ($number['monthly_rental_rate'] ?? 0),
            'setup' => (float) ($number['setup_rate'] ?? 0),
            'voice' => (bool) ($number['voice_enabled'] ?? false),
            'sms' => (bool) ($number['sms_enabled'] ?? false),
            'restriction' => $number['restriction'] ?? '',
        ])->values()->all();
    }

    /** Rent a number and route its inbound calls and texts to the CRM. */
    public function buy(string $number): void
    {
        $response = $this->client()->post('PhoneNumber/'.ltrim($number, '+').'/', array_filter(['app_id' => $this->applicationId()]));
        if (! $response->successful() || ! in_array($response->json('status'), ['fulfilled', 'pending', null], true)) {
            throw ValidationException::withMessages(['number' => $response->json('error') ?: 'Plivo could not rent this number. It may have just been taken, or the account needs more credit.']);
        }
    }

    /** The Plivo application that sends inbound calls/SMS on CRM-rented numbers to the CRM. */
    public function applicationId(): ?string
    {
        return $this->ensureApplication(self::APP_NAME, URL::signedRoute('workspace.telephony.inbound'), true);
    }

    /** The Plivo application that browser (softphone) calls are answered by. */
    public function browserApplicationId(): ?string
    {
        return $this->ensureApplication(self::BROWSER_APP_NAME, URL::signedRoute('workspace.telephony.browser'), false);
    }

    protected function ensureApplication(string $name, string $url, bool $messages): ?string
    {
        $values = ['answer_url' => $url, 'answer_method' => 'POST'] + ($messages ? ['message_url' => $url, 'message_method' => 'POST'] : []);
        $existing = $this->client()->get('Application/', ['limit' => 20]);
        if ($existing->successful()) {
            foreach ($existing->json('objects', []) as $app) {
                if (($app['app_name'] ?? '') === $name) {
                    if (($app['answer_url'] ?? '') !== $url) {
                        $this->client()->post('Application/'.$app['app_id'].'/', $values);
                    }

                    return (string) $app['app_id'];
                }
            }
        }
        $created = $this->client()->post('Application/', ['app_name' => $name] + $values);
        if (! $created->successful()) {
            Log::warning('Plivo application setup failed', ['app' => $name, 'status' => $created->status(), 'error' => $created->json('error')]);

            return null;
        }

        return (string) $created->json('app_id');
    }

    /**
     * Owned numbers with where their inbound calls go: 'CRM' for numbers the CRM
     * rented, 'Voice agents' for numbers on another app or SIP trunk.
     */
    public function numbersWithRouting(): array
    {
        $apps = $this->applicationNames();

        return array_map(function ($number) use ($apps) {
            $number['routing'] = $number['app'] === '' ? null : (str_starts_with($apps[$number['app']] ?? '', 'blacksync_crm') ? 'CRM' : 'Voice agents');

            return $number;
        }, $this->ownedNumbers());
    }

    /** The rep whose caller ID is this number (who claimed it), if any. */
    public function userForNumber(string $number): ?int
    {
        $records = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'phone')->whereNotNull('user_id')->orderBy('updated_at', 'desc')->get();
        foreach ($records as $record) {
            if (($record->credentials['caller_id'] ?? null) === $number) {
                return (int) $record->user_id;
            }
        }

        return null;
    }

    /**
     * The team's own phone numbers: the CRM's numbers, the forwarding number, and each teammate's caller ID and
     * personal phone. A call or text from one of these is the team itself, never a new lead.
     */
    public function teamNumbers(): array
    {
        $settings = $this->credentials();
        $numbers = [$settings['from_number'] ?? null, $settings['forward_number'] ?? null];
        foreach (app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'phone')->get() as $record) {
            $numbers[] = $record->credentials['caller_id'] ?? null;
            $numbers[] = $record->credentials['my_number'] ?? null;
        }

        return collect($numbers)->filter()->map(fn ($n) => '+'.ltrim(preg_replace('/[^0-9+]/', '', (string) $n), '+'))->unique()->values()->all();
    }

    /** Whether inbound calls and texts to this number belong to the CRM. */
    public function acceptsInbound(string $number): bool
    {
        if ($number === ($this->credentials()['from_number'] ?? null) || $this->userForNumber($number)) {
            return true;
        }
        try {
            $numbers = Cache::remember('workspace-plivo-numbers', 300, fn () => $this->numbersWithRouting());
        } catch (\Throwable $exception) {
            return false;
        }

        return collect($numbers)->contains(fn ($owned) => $owned['number'] === $number && $owned['routing'] === 'CRM');
    }

    /** Browser phone usernames to ring: one rep's, else every active rep's. */
    public function endpointUsernames(?int $userId = null): array
    {
        return app(ConnectionRepository::class)->getModel()->newQuery()
            ->where('kind', 'settings')->where('provider', 'phone_endpoint')
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->whereIn('user_id', DB::table('users')->where('status', 1)->select('id'))
            ->pluck('address')->filter()->values()->all();
    }

    /** Plivo application ids → names, to tell CRM numbers from voice-agent numbers. */
    public function applicationNames(): array
    {
        $response = $this->client()->get('Application/', ['limit' => 20]);

        return $response->successful() ? collect($response->json('objects', []))->mapWithKeys(fn ($app) => [(string) $app['app_id'] => (string) $app['app_name']])->all() : [];
    }

    /** Plivo's own reason for a failed request, in one line. */
    public function errorText(Response $response): string
    {
        $error = $response->json('error');
        if (is_array($error)) {
            $error = collect($error)->flatten()->implode(' ');
        }

        return trim((string) ($error ?: 'HTTP '.$response->status())) ?: 'unknown error';
    }

    /**
     * The rep's Plivo SIP endpoint used by the browser phone, created on first use.
     *
     * @return array{username: string, password: string}
     */
    public function endpointFor(int $userId, string $name): array
    {
        $repository = app(ConnectionRepository::class);
        $record = $repository->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'phone_endpoint')->where('user_id', $userId)->first();
        if ($record && ! empty($record->credentials['username'])) {
            return ['username' => $record->credentials['username'], 'password' => $record->credentials['password']];
        }
        $appId = $this->browserApplicationId();
        abort_unless($appId, 422, 'Plivo could not set up browser calling. Check that the Plivo account is active and has credit.');
        $password = Str::password(24, symbols: false);
        // Plivo only accepts letters, numbers and . + @ - _ in an alias.
        $alias = 'blacksync_crm_'.trim(preg_replace('/[^A-Za-z0-9.+@_-]+/', '_', Str::ascii($name)), '_');
        $response = $this->client()->post('Endpoint/', ['username' => 'bscrm'.$userId, 'password' => $password, 'alias' => mb_substr($alias, 0, 60), 'app_id' => $appId]);
        abort_unless($response->successful() && $response->json('username'), 422, 'Plivo could not create your browser phone: '.$this->errorText($response));
        $record ??= $repository->getModel()->newInstance(['kind' => 'settings', 'provider' => 'phone_endpoint', 'user_id' => $userId]);
        $record->address = (string) $response->json('username');
        $record->credentials = ['username' => (string) $response->json('username'), 'password' => $password, 'endpoint_id' => (string) $response->json('endpoint_id')];
        $record->save();

        return ['username' => $record->credentials['username'], 'password' => $password];
    }

    /** The CRM user behind a Plivo endpoint username (from a SIP address). */
    public function userForEndpoint(string $from): ?int
    {
        if (! preg_match('/^(?:sip:)?([A-Za-z0-9_.-]+)@/', $from, $matches) && ! preg_match('/^([A-Za-z0-9_.-]+)$/', $from, $matches)) {
            return null;
        }

        $id = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'phone_endpoint')->where('address', $matches[1])->value('user_id');

        return $id ? (int) $id : null;
    }

    /** The rep's phone preferences: caller ID, auto-record, how calls are placed, their own phone. */
    public function preferences(int $userId): array
    {
        $stored = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'settings')->where('provider', 'phone')->where('user_id', $userId)->first()?->credentials ?? [];

        return [
            'caller_id' => $stored['caller_id'] ?? ($this->credentials()['from_number'] ?? null),
            'record' => (bool) ($stored['record'] ?? false),
            'mode' => in_array($stored['mode'] ?? null, ['browser', 'bridge'], true) ? $stored['mode'] : 'browser',
            'my_number' => $stored['my_number'] ?? null,
        ];
    }

    public function savePreferences(int $userId, array $values): array
    {
        $record = app(ConnectionRepository::class)->getModel()->newQuery()->firstOrNew(['kind' => 'settings', 'provider' => 'phone', 'user_id' => $userId, 'address' => '']);
        $record->credentials = array_merge($record->credentials ?? [], $values);
        $record->save();

        return $this->preferences($userId);
    }
}
