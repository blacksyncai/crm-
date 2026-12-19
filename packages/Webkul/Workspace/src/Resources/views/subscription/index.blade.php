@extends('workspace::layouts.app')
@section('title', 'Plan & billing')
@section('content')
<div class="ws-page-body is-padded"><section class="ws-section" style="max-width:720px;margin:24px auto">
<header><h1>Plan & billing</h1><p class="ws-muted">{{ $tenant->name }} · ${{ $price }} per user per month</p></header>
<div class="ws-section-body">
    @if($notice)<p class="ws-badge">{{ $notice }}</p>@endif
    @if(session('error'))<p class="ws-badge" style="background:#fde8e4">{{ session('error') }}</p>@endif
    @if($tenant->status === 'trialing' && $usable)
        <h2 style="margin:8px 0">{{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }} left in your free trial</h2>
        <p>Your trial ends {{ \Carbon\Carbon::parse($tenant->trial_ends_at)->toFormattedDateString() }}. Add billing any time; you won't be charged until the trial ends.</p>
    @elseif($tenant->status === 'active')
        <h2 style="margin:8px 0">Subscription active</h2>
        <p>{{ $tenant->seats }} {{ \Illuminate\Support\Str::plural('user', $tenant->seats) }} · ${{ number_format($tenant->seats * $price, 2) }}/month{{ $tenant->subscription_status === 'trialing' ? ' after your trial' : '' }}@if($tenant->current_period_end) · renews {{ \Carbon\Carbon::parse($tenant->current_period_end)->toFormattedDateString() }}@endif</p>
    @elseif($tenant->status === 'past_due')
        <h2 style="margin:8px 0">Payment failed</h2>
        <p>Update your card to keep your workspace running.</p>
    @else
        <h2 style="margin:8px 0">{{ $tenant->status === 'canceled' ? 'Your subscription has ended' : 'Your free trial has ended' }}</h2>
        <p>Your data is safe. Add billing to pick up where you left off.</p>
    @endif
    <p class="ws-muted">You have {{ $seats }} active {{ \Illuminate\Support\Str::plural('user', $seats) }}. Billing follows the number of active users and updates automatically when you add or deactivate teammates.</p>
    @if($canManage)
        <div style="display:flex;gap:10px;margin-top:16px">
            @if(! $configured)<p class="ws-muted">Billing is being set up. Please contact support.</p>
            @elseif(! $tenant->stripe_subscription_id || $tenant->status === 'canceled')
                <form method="POST" action="{{ route('admin.workspace.subscription.checkout') }}">@csrf<button class="ws-btn is-primary" type="submit">{{ $usable ? 'Add billing' : 'Subscribe' }} · ${{ $price }}/user/month</button></form>
            @endif
            @if($tenant->stripe_customer_id && $tenant->stripe_subscription_id)
                <form method="POST" action="{{ route('admin.workspace.subscription.portal') }}">@csrf<button class="ws-btn" type="submit">Manage billing, invoices & cancel</button></form>
            @endif
        </div>
    @elseif(! $usable)
        <p>Ask your workspace administrator to add billing.</p>
    @endif
    @if($usable)<p style="margin-top:20px"><a href="{{ route('admin.dashboard.index') }}">← Back to the CRM</a></p>@endif
</div></section></div>
@endsection
