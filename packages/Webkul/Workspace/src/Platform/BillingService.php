<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Stripe\StripeClient;
use Webkul\Workspace\Repositories\CustomerRepository;
use Webkul\Workspace\Repositories\ReceiptRepository;
use Webkul\Workspace\Repositories\SubscriptionRepository;

class BillingService
{
    public function client($connection): StripeClient
    {
        return new StripeClient(['api_key' => $connection->credentials['api_key'] ?? '', 'stripe_version' => '2026-11-18.endive', 'max_network_retries' => 2]);
    }

    public function customer($connection, array $stripe): ?int
    {
        $external = $stripe['id'];
        $existing = DB::table('workspace_billing_links')->where('connection_id', $connection->id)->where('external_customer_id', $external)->first();
        if ($existing?->customer_id) {
            return $existing->customer_id;
        }
        $email = ContactIdentity::email($stripe['email'] ?? null);
        $matches = app(ContactIdentity::class)->matches($email, null, [$connection->user_id]);
        $customer = null;
        if ($matches->count() === 1 && $matches->first()->organization_id) {
            $org = DB::table('organizations')->where('id', $matches->first()->organization_id)->where('user_id', $connection->user_id)->first();
            if ($org) {
                $customer = app(CustomerRepository::class)->getModel()->newQuery()->firstOrCreate(['organization_id' => $org->id], ['customer_type' => 'self_serve', 'lifecycle' => 'onboarding', 'data' => ['origin' => 'stripe', 'billing_verified' => true]]);
            }
        }
        DB::table('workspace_billing_links')->updateOrInsert(['connection_id' => $connection->id, 'external_customer_id' => $external], ['customer_id' => $customer?->id, 'email' => $email, 'name' => mb_substr($stripe['name'] ?? '', 0, 255), 'status' => $customer ? 'linked' : 'needs_review', 'created_at' => now(), 'updated_at' => now()]);

        return $customer?->id;
    }

    public function subscription($connection, array $subscription): void
    {
        $externalCustomer = is_array($subscription['customer']) ? $subscription['customer']['id'] : $subscription['customer'];
        $customerId = DB::table('workspace_billing_links')->where('connection_id', $connection->id)->where('external_customer_id', $externalCustomer)->value('customer_id');
        $items = $subscription['items']['data'] ?? [];
        $mrr = 0;
        $known = empty($subscription['discounts']);
        $currency = strtoupper($subscription['currency'] ?? $items[0]['price']['currency'] ?? '');
        foreach ($items as $item) {
            $price = $item['price'] ?? [];
            $recurring = $price['recurring'] ?? [];
            if (($recurring['usage_type'] ?? 'licensed') === 'metered' || ! isset($price['unit_amount'])) {
                $known = false;

                continue;
            }$amount = $price['unit_amount'] * ($item['quantity'] ?? 1);
            $count = max(1, (int) ($recurring['interval_count'] ?? 1));
            $mrr += match ($recurring['interval'] ?? '') {
                'year' => $amount / (12 * $count),'month' => $amount / $count,'week' => $amount * 52 / (12 * $count),'day' => $amount * 365 / (12 * $count),default => 0
            };
            if (empty($recurring['interval'])) {
                $known = false;
            }
        }
        $profile = app(SubscriptionRepository::class)->getModel()->newQuery()->firstOrNew(['connection_id' => $connection->id, 'external_id' => $subscription['id']]);
        $periodEnd = $subscription['current_period_end'] ?? $items[0]['current_period_end'] ?? null;
        $profile->fill(['external_customer_id' => $externalCustomer, 'customer_id' => $customerId, 'status' => $subscription['status'], 'mrr_minor' => $known ? $mrr : null, 'currency' => $currency, 'period_end' => $periodEnd ? Carbon::createFromTimestampUTC($periodEnd) : null, 'cancel_at_period_end' => (bool) ($subscription['cancel_at_period_end'] ?? false), 'provider_updated_at' => now(), 'data' => ['collection_method' => $subscription['collection_method'] ?? null, 'items' => array_map(fn ($i) => ['price_id' => $i['price']['id'] ?? null, 'product_id' => $i['price']['product'] ?? null, 'quantity' => $i['quantity'] ?? 1, 'interval' => $i['price']['recurring']['interval'] ?? null, 'interval_count' => $i['price']['recurring']['interval_count'] ?? null], $items), 'discounts' => $subscription['discounts'] ?? [], 'mrr_definition' => 'Fixed recurring list price normalized monthly before discounts and tax; metered/tiered amounts are unavailable.']]);
        $profile->save();
    }

    public function charge($connection, array $charge): void
    {
        $externalCustomer = is_array($charge['customer'] ?? null) ? $charge['customer']['id'] : ($charge['customer'] ?? null);
        $customerId = DB::table('workspace_billing_links')->where('connection_id', $connection->id)->where('external_customer_id', $externalCustomer)->value('customer_id');
        $receipt = app(ReceiptRepository::class)->getModel()->newQuery()->firstOrNew(['connection_id' => $connection->id, 'external_id' => $charge['id']]);
        $receipt->fill(['external_customer_id' => $externalCustomer, 'customer_id' => $customerId, 'amount_minor' => $charge['amount_captured'] ?? $charge['amount'] ?? 0, 'refunded_minor' => $charge['amount_refunded'] ?? 0, 'currency' => strtoupper($charge['currency']), 'status' => ($charge['paid'] ?? false) && ($charge['captured'] ?? false) ? 'collected' : ($charge['status'] ?? 'unknown'), 'paid_at' => ($charge['paid'] ?? false) && ! empty($charge['created']) ? Carbon::createFromTimestampUTC($charge['created']) : null, 'data' => ['receipt_url' => $charge['receipt_url'] ?? null, 'failure_message' => $charge['failure_message'] ?? null, 'invoice_id' => $charge['invoice'] ?? null, 'payment_intent_id' => $charge['payment_intent'] ?? null]]);
        $receipt->save();
    }

    public function process($connection, $event): ?int
    {
        $object = $event->payload['data']['object'] ?? [];
        $client = $this->client($connection);
        $type = $event->event_type;
        // Re-fetch canonical state: a late webhook cannot revert newer subscription/payment state.
        if (str_starts_with($type, 'customer.subscription.')) {
            $subscription = $client->subscriptions->retrieve($object['id'], [])->toArray();
            $customer = $client->customers->retrieve(is_array($subscription['customer']) ? $subscription['customer']['id'] : $subscription['customer'], [])->toArray();
            $this->customer($connection, $customer);
            $this->subscription($connection, $subscription);
        } elseif (str_starts_with($type, 'charge.')) {
            $charge = $client->charges->retrieve($object['id'], [])->toArray();
            if (! empty($charge['customer'])) {
                $customer = $client->customers->retrieve(is_array($charge['customer']) ? $charge['customer']['id'] : $charge['customer'], [])->toArray();
                $this->customer($connection, $customer);
            }$this->charge($connection, $charge);
        } elseif ($type === 'customer.created' || $type === 'customer.updated') {
            $this->customer($connection, $client->customers->retrieve($object['id'], [])->toArray());
        }

        return null;
    }
}
