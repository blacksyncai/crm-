@extends('workspace::settings._layout')

@section('title', 'Platform admin')

@section('settings')
    <header>
        <div>
            <h1>Platform admin</h1>
            <p>BlackSync staff settings for running the CRM itself. Customer workspaces never see these.</p>
        </div>
    </header>

    <section class="ws-connect" style="display: grid; gap: 4px;">
        <a class="ws-check-row" href="{{ route('admin.workspace.tenants.index') }}"><div style="flex: 1;"><strong>Workspaces & trials</strong><p class="ws-muted">Customer workspaces, trials, and the Stripe key for $14/seat subscriptions.</p></div>@include('workspace::partials.icon', ['name' => 'chevron-right', 'size' => 14])</a>
        <a class="ws-check-row" href="{{ route('admin.workspace.billing.index') }}"><div style="flex: 1;"><strong>Stripe revenue sync</strong><p class="ws-muted">Pull customers' Stripe revenue into the CRM.</p></div>@include('workspace::partials.icon', ['name' => 'chevron-right', 'size' => 14])</a>
        <a class="ws-check-row" href="{{ route('admin.workspace.clerk.settings') }}"><div style="flex: 1;"><strong>Sign-in (Clerk)</strong><p class="ws-muted">The sign-in provider's keys for crm.blacksync.ai.</p></div>@include('workspace::partials.icon', ['name' => 'chevron-right', 'size' => 14])</a>
    </section>
@endsection
