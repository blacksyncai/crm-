<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Stripe\StripeClient;
use Throwable;

/**
 * Subscriptions for self-serve workspaces: $14 per active user per month, after a
 * 30-day free trial, charged through the Stripe account connected to the main CRM.
 */
class SaasBilling
{
    public const PRICE_CENTS = 1400;

    public const LOOKUP_KEY = 'blacksync_crm_seat_monthly';

    public function __construct(protected Tenancy $tenancy) {}

    /** Where the key saved under Settings → Workspaces & trials is kept (encrypted) in core_config. */
    public const KEY_CONFIG = 'workspace.saas.stripe_secret';

    /**
     * The Stripe secret key: STRIPE_SECRET, else the key saved in Settings, else the
     * main CRM's connected Stripe account.
     */
    public function key(): ?string
    {
        if ($key = config('workspace.saas.stripe_secret')) {
            return $key;
        }
        if ($key = $this->savedKey()) {
            return $key;
        }
        $row = $this->tenancy->central()->table('workspace_connections')->where('kind', 'billing')->where('provider', 'stripe')->where('status', 'connected')->orderBy('id')->first();
        if (! $row) {
            return null;
        }
        try {
            return json_decode(Crypt::decryptString($row->credentials), true)['api_key'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Where the key in use comes from: env, settings, connection or null. */
    public function keySource(): ?string
    {
        return match (true) {
            (bool) config('workspace.saas.stripe_secret') => 'env',
            (bool) $this->savedKey() => 'settings',
            (bool) $this->key() => 'connection',
            default => null,
        };
    }

    public function savedKey(): ?string
    {
        $value = $this->tenancy->central()->table('core_config')->where('code', self::KEY_CONFIG)->value('value');
        if (! $value) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** Saves (or with null, removes) the Stripe secret key, encrypted. */
    public function saveKey(?string $key): void
    {
        $table = $this->tenancy->central()->table('core_config');
        $table->where('code', self::KEY_CONFIG)->delete();
        if ($key) {
            $table->insert(['code' => self::KEY_CONFIG, 'value' => Crypt::encryptString($key), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function configured(): bool
    {
        return (bool) $this->key();
    }

    public function client(): StripeClient
    {
        $key = $this->key();
        abort_unless($key, 503, 'Billing is not set up yet. Please contact BlackSync support.');

        return new StripeClient(['api_key' => $key, 'max_network_retries' => 2]);
    }

    /** The $14/seat monthly price, created in Stripe on first use. */
    public function price(): string
    {
        $stripe = $this->client();
        $found = $stripe->prices->all(['lookup_keys' => [self::LOOKUP_KEY], 'active' => true, 'limit' => 1])->data[0] ?? null;
        if ($found) {
            return $found->id;
        }
        $product = $stripe->products->create(['name' => 'BlackSync CRM', 'description' => 'BlackSync CRM, per user per month', 'metadata' => ['source' => 'blacksync-crm']]);

        return $stripe->prices->create(['product' => $product->id, 'unit_amount' => self::PRICE_CENTS, 'currency' => 'usd', 'recurring' => ['interval' => 'month'], 'lookup_key' => self::LOOKUP_KEY, 'nickname' => 'Per seat, monthly'])->id;
    }

    /** Active users in a workspace: what it is billed for (at least one). */
    public function seats(object $tenant): int
    {
        return max(1, (int) $this->tenancy->run($tenant, fn () => DB::table('users')->where('status', 1)->count()));
    }

    protected function customer(object $tenant): string
    {
        if ($tenant->stripe_customer_id) {
            return $tenant->stripe_customer_id;
        }
        $customer = $this->client()->customers->create(['email' => $tenant->owner_email, 'name' => $tenant->name, 'metadata' => ['workspace' => $tenant->slug, 'workspace_id' => $tenant->id]]);
        $this->tenancy->central()->table('workspace_tenants')->where('id', $tenant->id)->update(['stripe_customer_id' => $customer->id, 'updated_at' => now()]);

        return $customer->id;
    }

    /** A Stripe Checkout page that starts the subscription; billing begins when the trial ends. */
    public function checkout(object $tenant, string $returnUrl): string
    {
        $subscription = ['metadata' => ['workspace' => $tenant->slug, 'workspace_id' => $tenant->id]];
        if ($tenant->trial_ends_at && Carbon::parse($tenant->trial_ends_at)->gt(now()->addDays(2))) {
            $subscription['trial_end'] = Carbon::parse($tenant->trial_ends_at)->timestamp;
        }
        $session = $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->customer($tenant),
            'client_reference_id' => (string) $tenant->id,
            'line_items' => [['price' => $this->price(), 'quantity' => $this->seats($tenant)]],
            'subscription_data' => $subscription,
            'allow_promotion_codes' => true,
            'success_url' => $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'checkout={CHECKOUT_SESSION_ID}',
            'cancel_url' => $returnUrl,
        ]);

        return $session->url;
    }

    /** Records the subscription a finished Checkout created. */
    public function completeCheckout(object $tenant, string $sessionId): void
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId);
        abort_unless((string) $session->client_reference_id === (string) $tenant->id, 403);
        if ($session->subscription) {
            $this->tenancy->central()->table('workspace_tenants')->where('id', $tenant->id)->update(['stripe_subscription_id' => $session->subscription, 'updated_at' => now()]);
            $this->sync($this->tenancy->central()->table('workspace_tenants')->find($tenant->id));
        }
    }

    public function portal(object $tenant, string $returnUrl): string
    {
        return $this->client()->billingPortal->sessions->create(['customer' => $this->customer($tenant), 'return_url' => $returnUrl])->url;
    }

    /** Pulls the subscription state from Stripe, keeps the seat count current and sets access. */
    public function sync(object $tenant): object
    {
        $central = $this->tenancy->central();
        $values = ['billing_synced_at' => now(), 'updated_at' => now()];
        if ($tenant->stripe_subscription_id && $this->configured()) {
            $stripe = $this->client();
            $subscription = $stripe->subscriptions->retrieve($tenant->stripe_subscription_id);
            $seats = $this->seats($tenant);
            $item = $subscription->items->data[0] ?? null;
            if ($item && (int) $item->quantity !== $seats && in_array($subscription->status, ['trialing', 'active', 'past_due'])) {
                $stripe->subscriptionItems->update($item->id, ['quantity' => $seats, 'proration_behavior' => 'create_prorations']);
            }
            $periodEnd = $item->current_period_end ?? $subscription->current_period_end ?? null;
            $values += [
                'subscription_status' => $subscription->status, 'seats' => $seats,
                'current_period_end' => $periodEnd ? Carbon::createFromTimestamp($periodEnd) : null,
                'status' => match ($subscription->status) {
                    'active', 'trialing' => 'active',
                    'past_due' => 'past_due',
                    'canceled', 'unpaid', 'incomplete_expired' => 'canceled',
                    default => $tenant->status,
                },
            ];
        } else {
            $values['seats'] = $this->seats($tenant);
            if ($tenant->status === 'trialing' && $tenant->trial_ends_at && now()->gte($tenant->trial_ends_at)) {
                $values['status'] = 'expired';
            }
        }
        $central->table('workspace_tenants')->where('id', $tenant->id)->update($values);

        return $central->table('workspace_tenants')->find($tenant->id);
    }
}
