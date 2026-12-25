<?php

namespace Webkul\Workspace\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * The workspace's own Twilio account ("bring your own Twilio"). The client pastes their Account SID
 * and Auth Token; texts go out on their account and Twilio bills them directly. Reading the account
 * and its numbers is free; nothing here buys a number or sends a text unless a person asks for it.
 */
class Twilio
{
    public function __construct(protected Connections $connections) {}

    /** @return array{account_sid?: string, auth_token?: string, from_number?: string, messaging_service_sid?: string, friendly_name?: string} */
    public function settings(): array
    {
        return $this->connections->settings('twilio');
    }

    public function configured(): bool
    {
        $s = $this->settings();

        return ! empty($s['account_sid']) && ! empty($s['auth_token']);
    }

    /** Twilio is the texting provider once it is connected and a sender number is chosen. */
    public function sends(): bool
    {
        return $this->configured() && ! empty($this->settings()['from_number']);
    }

    public function http(string $base = 'https://api.twilio.com/2010-04-01/', ?array $credentials = null): PendingRequest
    {
        $s = $credentials ?? $this->settings();
        throw_unless(! empty($s['account_sid']) && ! empty($s['auth_token']), ValidationException::withMessages(['twilio' => 'Connect your Twilio account first.']));

        return Http::baseUrl($base)->withBasicAuth($s['account_sid'], $s['auth_token'])->asForm()->acceptJson()->timeout(25);
    }

    /**
     * Check a pair of keys before saving them. Free: one read of the account.
     *
     * @return array{name: string, status: string, type: string}
     */
    public function verify(string $sid, string $token): array
    {
        if (! preg_match('/^AC[a-f0-9]{32}$/', $sid)) {
            throw ValidationException::withMessages(['account_sid' => 'The Account SID starts with AC and has 34 characters. Copy it from the Twilio Console home page.']);
        }
        try {
            $r = $this->http(credentials: ['account_sid' => $sid, 'auth_token' => $token])->get("Accounts/{$sid}.json");
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['account_sid' => 'Twilio did not answer. Try again in a minute.']);
        }
        if (in_array($r->status(), [401, 403, 404], true)) {
            throw ValidationException::withMessages(['auth_token' => 'Twilio did not accept that Account SID and Auth Token. Check both in the Twilio Console.']);
        }
        throw_unless($r->successful(), ValidationException::withMessages(['account_sid' => 'Twilio answered with an error ('.$r->status().'). Try again.']));
        if ($r->json('status') !== 'active') {
            throw ValidationException::withMessages(['account_sid' => 'This Twilio account is '.$r->json('status').'. Reactivate it in Twilio first.']);
        }

        return ['name' => (string) $r->json('friendly_name'), 'status' => (string) $r->json('status'), 'type' => (string) $r->json('type')];
    }

    /** @return array<int, array{sid: string, number: string, name: string, sms: bool, voice: bool, sms_url: ?string}> */
    public function numbers(): array
    {
        $s = $this->settings();
        $r = $this->http()->get("Accounts/{$s['account_sid']}/IncomingPhoneNumbers.json", ['PageSize' => 100]);
        $this->guard($r);

        return collect($r->json('incoming_phone_numbers') ?? [])->map(fn ($n) => ['sid' => (string) $n['sid'], 'number' => (string) $n['phone_number'], 'name' => (string) ($n['friendly_name'] ?? ''),
            'sms' => (bool) ($n['capabilities']['sms'] ?? false), 'voice' => (bool) ($n['capabilities']['voice'] ?? false), 'sms_url' => $n['sms_url'] ?? null])->values()->all();
    }

    public function owns(string $number): ?array
    {
        return collect($this->numbers())->firstWhere('number', $number);
    }

    /**
     * Point a number's incoming texts at this workspace (signed, so only Twilio-signed requests to this
     * exact URL are accepted). A setting on the client's own number: free, and reversible in Twilio.
     */
    public function routeInbound(string $numberSid): void
    {
        $s = $this->settings();
        $this->guard($this->http()->post("Accounts/{$s['account_sid']}/IncomingPhoneNumbers/{$numberSid}.json", ['SmsUrl' => $this->inboundUrl(), 'SmsMethod' => 'POST']));
    }

    public function inboundUrl(): string
    {
        return URL::signedRoute('workspace.twilio.inbound');
    }

    public function statusUrl(int $messageId): string
    {
        return URL::signedRoute('workspace.twilio.status', ['id' => $messageId]);
    }

    /** Send one text. Only ever called from a person's own Send click (or an automation they switched on). */
    public function send(string $to, string $body, ?string $statusCallback = null): Response
    {
        $s = $this->settings();
        $payload = ['To' => $to, 'Body' => $body] + ($statusCallback ? ['StatusCallback' => $statusCallback] : []);
        // Once A2P is approved the messaging service carries the registration; until then send from the number.
        $payload += ! empty($s['messaging_service_sid']) ? ['MessagingServiceSid' => $s['messaging_service_sid']] : ['From' => $s['from_number'] ?? ''];

        return $this->http()->post("Accounts/{$s['account_sid']}/Messages.json", $payload);
    }

    /**
     * Twilio signs every webhook: HMAC-SHA1 of the full URL plus the POST fields sorted by name, keyed
     * with the Auth Token. A request that does not match did not come from this client's account.
     */
    public function validSignature(string $url, array $params, ?string $signature): bool
    {
        $token = $this->settings()['auth_token'] ?? null;
        if (! $token || ! $signature) {
            return false;
        }
        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.(is_array($value) ? implode('', $value) : $value);
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $data, $token, true)), $signature);
    }

    public function guard(Response $r): Response
    {
        if ($r->successful()) {
            return $r;
        }
        $message = (string) ($r->json('message') ?? 'Twilio answered with an error ('.$r->status().').');
        throw ValidationException::withMessages(['twilio' => mb_substr($message, 0, 300)]);
    }
}
