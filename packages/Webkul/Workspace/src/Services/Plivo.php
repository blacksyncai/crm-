<?php

namespace Webkul\Workspace\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Plivo account access for picking the workspace caller ID: list owned numbers,
 * search purchasable numbers by area code and rent one.
 */
class Plivo
{
    public const APP_NAME = 'BlackSync CRM';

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
        for ($offset = 0; $offset < $max; $offset += 100) {
            $response = $this->client()->get('Number/', ['limit' => 100, 'offset' => $offset]);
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
    public function search(string $areaCode, string $country = 'US', string $type = 'local'): array
    {
        $response = $this->client()->get('PhoneNumber/', ['country_iso' => $country, 'type' => $type, 'pattern' => $areaCode, 'services' => 'voice', 'limit' => 20]);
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
        $inbound = URL::signedRoute('workspace.telephony.inbound');
        $existing = $this->client()->get('Application/', ['limit' => 100]);
        if ($existing->successful()) {
            foreach ($existing->json('objects', []) as $app) {
                if (($app['app_name'] ?? '') === self::APP_NAME) {
                    if (($app['answer_url'] ?? '') !== $inbound) {
                        $this->client()->post('Application/'.$app['app_id'].'/', ['answer_url' => $inbound, 'answer_method' => 'POST', 'message_url' => $inbound, 'message_method' => 'POST']);
                    }

                    return (string) $app['app_id'];
                }
            }
        }
        $created = $this->client()->post('Application/', ['app_name' => self::APP_NAME, 'answer_url' => $inbound, 'answer_method' => 'POST', 'message_url' => $inbound, 'message_method' => 'POST']);

        return $created->successful() ? (string) $created->json('app_id') : null;
    }
}
