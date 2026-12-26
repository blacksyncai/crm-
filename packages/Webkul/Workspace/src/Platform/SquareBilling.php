<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Repositories\CustomerRepository;
use Webkul\Workspace\Repositories\ReceiptRepository;

/**
 * Read-only Square connection: customers and payments flow into the same customer ledger Stripe uses,
 * so Revenue and each customer's page show them. Nothing here can charge, refund or change Square.
 */
class SquareBilling
{
    public const VERSION = '2025-10-16';

    public function base(string $environment): string
    {
        return $environment === 'sandbox' ? 'https://connect.squareupsandbox.com/v2/' : 'https://connect.squareup.com/v2/';
    }

    public function http(string $token, string $environment): PendingRequest
    {
        return Http::baseUrl($this->base($environment))->withToken($token)->withHeaders(['Square-Version' => self::VERSION])->acceptJson()->timeout(25)->retry(2, 500, fn ($e) => ! $e instanceof RequestException || $e->response->serverError(), throw: false);
    }

    /** @return array{id: string, name: string} */
    public function verify(string $token, string $environment): array
    {
        $response = $this->http($token, $environment)->get('merchants/me');
        if ($response->status() === 401 || $response->status() === 403) {
            throw ValidationException::withMessages(['access_token' => 'Square did not accept this token. Copy the Production access token from your Square Developer app (or the Sandbox one with Sandbox picked).']);
        }
        if (! $response->successful() || ! $response->json('merchant.id')) {
            throw ValidationException::withMessages(['access_token' => 'Square could not be reached just now. Try again in a minute.']);
        }

        return ['id' => (string) $response->json('merchant.id'), 'name' => (string) ($response->json('merchant.business_name') ?: $response->json('merchant.id'))];
    }

    /** Pull customers, then payments since the last sync (90 days the first time). Returns [customers, payments]. */
    public function sync($connection): array
    {
        $token = (string) ($connection->credentials['access_token'] ?? '');
        $env = (string) ($connection->data['environment'] ?? 'production');
        $http = fn () => $this->http($token, $env);
        $customers = 0;
        $cursor = null;
        do {
            $page = $http()->get('customers', array_filter(['limit' => 100, 'cursor' => $cursor]));
            $this->guard($page);
            foreach ($page->json('customers') ?? [] as $c) {
                $this->link($connection, $c);
                $customers++;
            }
            $cursor = $page->json('cursor');
        } while ($cursor && $customers < 5000);

        $since = $connection->synced_at ? Carbon::parse($connection->synced_at)->subDay() : now()->subDays(90);
        $payments = 0;
        $cursor = null;
        do {
            $page = $http()->get('payments', array_filter(['begin_time' => $since->toIso8601ZuluString(), 'sort_order' => 'ASC', 'limit' => 100, 'cursor' => $cursor]));
            $this->guard($page);
            foreach ($page->json('payments') ?? [] as $p) {
                $this->payment($connection, $p);
                $payments++;
            }
            $cursor = $page->json('cursor');
        } while ($cursor && $payments < 20000);

        $data = $connection->data ?? [];
        $data['last_error'] = null;
        $data['initial_sync_complete'] = true;
        $data['counts'] = ['customers' => DB::table('workspace_billing_links')->where('connection_id', $connection->id)->count(), 'payments' => DB::table('workspace_receipts')->where('connection_id', $connection->id)->count()];
        $connection->data = $data;
        $connection->status = 'connected';
        $connection->synced_at = now();
        $connection->save();

        return [$customers, $payments];
    }

    protected function guard($response): void
    {
        if (! $response->successful()) {
            throw new \RuntimeException($response->status() === 401 ? 'Square token expired or was revoked. Reconnect Square.' : 'Square returned '.$response->status().'.');
        }
    }

    /** Match a Square customer to a CRM company by email, the same way Stripe customers are matched. */
    public function link($connection, array $c): ?int
    {
        $existing = DB::table('workspace_billing_links')->where('connection_id', $connection->id)->where('external_customer_id', $c['id'])->first();
        if ($existing?->customer_id) {
            return $existing->customer_id;
        }
        $email = ContactIdentity::email($c['email_address'] ?? null);
        $name = trim(($c['company_name'] ?? '') ?: trim(($c['given_name'] ?? '').' '.($c['family_name'] ?? '')));
        $customer = null;
        $matches = $email ? app(ContactIdentity::class)->matches($email, null, null) : collect();
        if ($matches->count() === 1 && $matches->first()->organization_id) {
            $customer = app(CustomerRepository::class)->getModel()->newQuery()->firstOrCreate(['organization_id' => $matches->first()->organization_id], ['customer_type' => 'self_serve', 'lifecycle' => 'onboarding', 'data' => ['origin' => 'square', 'billing_verified' => true]]);
        }
        DB::table('workspace_billing_links')->updateOrInsert(['connection_id' => $connection->id, 'external_customer_id' => $c['id']],
            ['customer_id' => $customer?->id, 'email' => $email, 'name' => mb_substr($name, 0, 255), 'status' => $customer ? 'matched' : 'unmatched', 'updated_at' => now(), 'created_at' => $existing->created_at ?? now()]);

        return $customer?->id;
    }

    public function payment($connection, array $p): void
    {
        $external = $p['customer_id'] ?? null;
        $customerId = $external ? DB::table('workspace_billing_links')->where('connection_id', $connection->id)->where('external_customer_id', $external)->value('customer_id') : null;
        $receipt = app(ReceiptRepository::class)->getModel()->newQuery()->firstOrNew(['connection_id' => $connection->id, 'external_id' => $p['id']]);
        $completed = ($p['status'] ?? '') === 'COMPLETED';
        $receipt->fill(['external_customer_id' => $external, 'customer_id' => $customerId, 'amount_minor' => (int) ($p['amount_money']['amount'] ?? 0), 'refunded_minor' => (int) ($p['refunded_money']['amount'] ?? 0),
            'currency' => strtoupper((string) ($p['amount_money']['currency'] ?? 'USD')), 'status' => $completed ? 'collected' : strtolower((string) ($p['status'] ?? 'unknown')),
            'paid_at' => $completed && ! empty($p['created_at']) ? Carbon::parse($p['created_at']) : null, 'data' => ['receipt_url' => $p['receipt_url'] ?? null, 'source' => $p['source_type'] ?? null, 'note' => $p['note'] ?? null]]);
        $receipt->save();
    }
}
