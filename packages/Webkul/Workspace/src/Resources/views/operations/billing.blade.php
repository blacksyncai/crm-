@extends('workspace::settings._layout')
@section('title', 'Payments')
@section('settings')
@php
    $byProvider = $connections->groupBy('provider');
    $money = fn ($minor) => '$'.number_format(($minor ?? 0) / 100, 2);
    $providers = [
        'stripe' => ['Stripe', 'Cards, subscriptions and invoices.'],
        'square' => ['Square', 'In-person and online payments, invoices.'],
    ];
@endphp
<header class="pay-head"><h1>Payments</h1>
    <p class="ws-muted">Connect how you get paid. Payments and customers sync into the CRM, so each customer shows what they've paid and Revenue adds it up. This is read-only: nothing here can charge, refund or change anything in your payment account.</p></header>
@if ($errors->any())<div class="pay-error" role="alert">{{ $errors->first() }}</div>@endif

<div class="pay-grid">
@foreach ($providers as $key => [$name, $blurb])
    @php $accounts = $byProvider->get($key, collect()); @endphp
    <section class="pay-card {{ $accounts->isNotEmpty() ? 'is-on' : '' }}">
        <header><strong>{{ $name }}</strong><span class="ws-badge {{ $accounts->isNotEmpty() ? 'is-ok' : '' }}">{{ $accounts->isNotEmpty() ? 'Connected' : 'Not connected' }}</span></header>
        <p class="ws-muted">{{ $blurb }}</p>
        @foreach ($accounts as $c)
            @php $sum = $collected->get($c->id); @endphp
            <div class="pay-account">
                <div><strong>{{ $c->data['name'] ?? $c->address }}</strong>@if (($c->data['environment'] ?? null) === 'sandbox') <span class="ws-badge">Sandbox</span>@endif
                    <small>{{ $c->status === 'error' ? 'Needs attention' : ($c->status === 'connected' ? 'Synced '.($c->synced_at ? $c->synced_at->diffForHumans() : '') : 'Syncing…') }} · last 30 days {{ $money($sum->net ?? 0) }} from {{ (int) ($sum->n ?? 0) }} payments</small>
                    @if (! empty($c->data['last_error']))<small class="pay-bad">{{ $c->data['last_error'] }}</small>@endif
                    @if ($key === 'stripe')<small>Webhook URL for instant updates: <code>{{ route('workspace.stripe.ingest', $c->address) }}</code></small>@endif
                </div>
                <div class="pay-actions">
                    <form method="POST" action="{{ route('admin.workspace.billing.sync', $c->id) }}">@csrf<button class="ws-btn is-sm">Sync now</button></form>
                    <form method="POST" action="{{ route('admin.workspace.billing.disconnect', $c->id) }}" data-ws-confirm="Disconnect {{ $name }}? Payments already synced stay on your customers.">@csrf @method('DELETE')<button class="ws-btn is-sm is-ghost">Disconnect</button></form>
                </div>
            </div>
        @endforeach
        <details class="pay-connect" @if ($accounts->isEmpty() && old('_provider') === $key) open @endif>
            <summary>{{ $accounts->isEmpty() ? 'Connect '.$name : 'Connect another '.$name.' account' }}</summary>
            @if ($key === 'stripe')
                <ol class="pay-steps"><li>In Stripe, open Developers, then API keys, then <b>Create restricted key</b>. Give it <b>Read</b> access to Customers, Charges, Subscriptions, Invoices, Products and Prices.</li>
                    <li>In Developers, then Webhooks, add an endpoint (we show its URL once connected) and copy its <b>Signing secret</b>.</li><li>Paste both here. We check the key with Stripe before saving and store it encrypted.</li></ol>
                <form method="POST" action="{{ route('admin.workspace.billing.connect') }}">@csrf<input type="hidden" name="_provider" value="stripe">
                    <label class="ws-field">Restricted key (rk_live_… or rk_test_…)<input class="ws-input" type="password" name="api_key" autocomplete="new-password" required></label>
                    <label class="ws-field">Webhook signing secret (whsec_…)<input class="ws-input" type="password" name="webhook_secret" autocomplete="new-password" required></label>
                    <button class="ws-btn is-primary">Check and connect</button></form>
            @else
                <ol class="pay-steps"><li>Go to developer.squareup.com, sign in with your Square account and open (or create) an app.</li>
                    <li>Under Credentials, copy the <b>Production access token</b>.</li><li>Paste it here. We check it with Square before saving and store it encrypted. We sync your customers and the last 90 days of payments, then every hour.</li></ol>
                <form method="POST" action="{{ route('admin.workspace.billing.square') }}">@csrf<input type="hidden" name="_provider" value="square">
                    <label class="ws-field">Access token<input class="ws-input" type="password" name="access_token" autocomplete="new-password" required minlength="20"></label>
                    <label class="ws-field">Account<select class="ws-select" name="environment"><option value="production">Live (production)</option><option value="sandbox">Sandbox (testing)</option></select></label>
                    <button class="ws-btn is-primary">Check and connect</button></form>
            @endif
        </details>
    </section>
@endforeach
    <section class="pay-card">
        <header><strong>Something else</strong><span class="ws-badge">Manual</span></header>
        <p class="ws-muted">PayPal, QuickBooks, bank transfer, checks or cash. Record a payment on the customer's page and it counts in Revenue the same way.</p>
        <a class="ws-btn is-sm" href="{{ route('admin.workspace.customers.index') }}">Open customers</a>
    </section>
</div>

@if ($links->isNotEmpty())
<section class="ws-section pay-unmatched"><header>Paying customers we couldn't match <span class="ws-badge">{{ $links->count() }}</span></header><div class="ws-section-body">
    <p class="ws-muted">These customers' emails didn't match exactly one company in the CRM. Pick the right company once and their payments attach to it.</p>
    @foreach ($links as $link)
        <form method="POST" action="{{ route('admin.workspace.billing.link', $link->id) }}" class="pay-link">@csrf
            <span><strong>{{ $link->name ?: 'No name' }}</strong> <small class="ws-muted">{{ $link->email ?: 'no email' }}</small></span>
            <select class="ws-select is-sm" name="organization_id" required><option value="">Choose company</option>@foreach ($organizations as $organization)<option value="{{ $organization->id }}">{{ $organization->name }}</option>@endforeach</select>
            <button class="ws-btn is-sm">Link</button>
        </form>
    @endforeach
</div></section>
@endif

<style>
.pay-head p{max-width:760px}.pay-error{margin:12px 0;padding:10px 14px;border-radius:14px;background:#fee2e2;color:#991b1b;font-size:13px}
.pay-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;margin-top:16px}
.pay-card{padding:18px;border-radius:20px;background:var(--cb-glass,#fff);border:1px solid var(--cb-line,#e5e7eb);display:grid;gap:10px;align-content:start}.pay-card.is-on{border-color:#86efac}
.pay-card>header{display:flex;justify-content:space-between;align-items:center;gap:8px}.pay-card>header strong{font-size:16px}.pay-card p{margin:0;font-size:13px}
.pay-account{display:flex;justify-content:space-between;gap:10px;padding:10px;border-radius:14px;background:var(--cb-well,#f3f4f6);flex-wrap:wrap}.pay-account small{display:block;color:var(--cb-muted,#6b7280);font-size:11.5px;margin-top:2px}.pay-account code{font-size:11px;word-break:break-all}
.pay-bad{color:#b91c1c!important}.pay-actions{display:flex;gap:6px;align-items:flex-start}
.pay-connect summary{cursor:pointer;font-weight:600;font-size:13px;padding:6px 0}.pay-steps{font-size:12.5px;color:var(--cb-muted,#6b7280);padding-left:18px;margin:6px 0 10px}.pay-connect form{display:grid;gap:8px}.pay-connect form .ws-btn{justify-self:start}
.pay-unmatched{margin-top:18px}.pay-link{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:6px 0;border-bottom:1px solid var(--cb-line,#e5e7eb)}.pay-link span{flex:1;min-width:200px}
</style>
@endsection
