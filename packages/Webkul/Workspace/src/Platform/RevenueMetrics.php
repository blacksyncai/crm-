<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;

class RevenueMetrics
{
    public function data(?array $ownerIds, $from = null, $to = null, string $currency = 'USD'): array
    {
        $from ??= now()->startOfMonth();
        $to ??= now();
        $currency = strtoupper($currency);
        $empty = ['available' => false, 'reason' => 'Connect and complete a Stripe synchronization to calculate actual revenue.', 'currency' => $currency, 'mrr' => null, 'arr' => null, 'collected' => null, 'refunds' => null, 'active_customers' => null, 'active_trials' => null, 'net_new_mrr' => null, 'churned_mrr' => null];
        if (! bouncer()->hasPermission('workspace.finance')) {
            $empty['reason'] = 'Finance permission is required to view billing metrics.';

            return $empty;
        }
        $connections = DB::table('workspace_connections')->where('kind', 'billing')->where('provider', 'stripe')->where('status', 'connected')->where('synced_at', '>=', now()->subHours(2))->get()->filter(function ($row) {
            $data = json_decode($row->data ?? '{}', true);

            return ($data['enabled'] ?? false) && ($data['initial_sync_complete'] ?? false);
        });
        $manualCustomers = DB::table('workspace_customers as c')->join('organizations as o', 'o.id', '=', 'c.organization_id')->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))
            ->whereNotNull('c.mrr_minor')->where('c.currency', $currency)->whereNotIn('c.lifecycle', CustomerLedger::INACTIVE)->get(['c.id', 'c.mrr_minor', 'c.lifecycle']);
        $overridden = DB::table('workspace_customers')->whereNotNull('mrr_minor')->pluck('id');
        $payments = DB::table('workspace_customer_payments as p')->join('workspace_customers as c', 'c.id', '=', 'p.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))
            ->where('p.currency', $currency)->whereBetween('p.paid_at', [$from->toDateString(), $to->toDateString()])->get(['p.amount_minor', 'p.customer_id']);
        $hasManual = $manualCustomers->isNotEmpty() || DB::table('workspace_customer_payments')->exists();
        if ($connections->isEmpty() && ! $hasManual) {
            return $empty;
        }
        $divisor = in_array($currency, ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF']) ? 1 : 100;
        $manualMrr = $manualCustomers->sum('mrr_minor') / $divisor;
        $manualCollected = $payments->sum('amount_minor') / $divisor;
        if ($connections->isEmpty()) {
            return ['available' => true, 'reason' => 'Figures come from MRR and payments your team entered on Customers. Connect Stripe to add verified billing.', 'currency' => $currency, 'mrr' => $manualMrr, 'arr' => $manualMrr * 12, 'collected' => $manualCollected, 'refunds' => 0, 'active_customers' => $manualCustomers->where('mrr_minor', '>', 0)->count(), 'active_trials' => DB::table('workspace_customers as c')->join('organizations as o', 'o.id', '=', 'c.organization_id')->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->where('c.lifecycle', 'trial')->count(), 'net_new_mrr' => null, 'churned_mrr' => null, 'unlinked' => 0, 'manual_mrr' => $manualMrr, 'manual_collected' => $manualCollected, 'stripe_mrr' => null, 'definition' => 'MRR is the monthly figure your team entered for each live customer (churned and archived excluded). Collected is payments logged on Customers, by payment date.'];
        }
        $subs = DB::table('workspace_subscriptions as s')->join('workspace_customers as c', 'c.id', '=', 's.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')->whereIn('s.connection_id', $connections->pluck('id'))->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->where('s.currency', $currency)->select('s.*')->get();
        $receipts = DB::table('workspace_receipts as r')->join('workspace_customers as c', 'c.id', '=', 'r.customer_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')->whereIn('r.connection_id', $connections->pluck('id'))->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))->where('r.currency', $currency)->where('r.status', 'collected')->whereBetween('r.paid_at', [$from, $to])->get(['r.*']);
        $active = $subs->whereIn('status', ['active', 'past_due']);
        $stripeActive = $active->reject(fn ($s) => $overridden->contains($s->customer_id));
        $stripeMrr = $stripeActive->contains(fn ($s) => $s->mrr_minor === null) ? null : $stripeActive->sum('mrr_minor') / $divisor;
        $mrr = $stripeMrr === null ? null : $stripeMrr + $manualMrr;
        $unlinked = DB::table('workspace_subscriptions')->whereIn('connection_id', $connections->pluck('id'))->whereNull('customer_id')->count();
        $customers = $active->pluck('customer_id')->merge($manualCustomers->where('mrr_minor', '>', 0)->pluck('id'))->unique();

        return ['available' => true, 'reason' => $unlinked ? 'Unlinked billing records are excluded; review them in Customers.' : ($mrr === null ? 'Some subscriptions use metered, tiered or discounted pricing; fixed MRR is unavailable.' : null), 'currency' => $currency, 'mrr' => $mrr, 'arr' => $mrr !== null ? $mrr * 12 : null, 'collected' => $receipts->sum('amount_minor') / $divisor + $manualCollected, 'refunds' => $receipts->sum('refunded_minor') / $divisor, 'active_customers' => $customers->count(), 'active_trials' => $subs->where('status', 'trialing')->pluck('customer_id')->unique()->count(), 'net_new_mrr' => null, 'churned_mrr' => null, 'unlinked' => $unlinked, 'manual_mrr' => $manualMrr, 'manual_collected' => $manualCollected, 'stripe_mrr' => $stripeMrr, 'definition' => 'MRR is verified fixed recurring Stripe subscription value before tax, plus the MRR your team entered on Customers (a team figure replaces Stripe\'s for that customer). Past-due subscriptions remain in contracted MRR; collected revenue is captured Stripe charges plus payments logged on Customers, by payment date. Refund totals are cumulative against those charges. Net-new and churned MRR require period snapshots and are unavailable until captured.'];
    }
}
