@extends('workspace::layouts.app')

@section('title', 'BlackSync voice agents')

@php
    $typeNames = ['internal' => 'BlackSync sales', 'self_serve' => 'Self-serve customer', 'managed' => 'Managed customer', 'enterprise' => 'Enterprise customer'];
    $statusNames = ['connected' => 'Connected', 'syncing' => 'Syncing', 'queued' => 'Sync queued', 'auth_expired' => 'Sign-in expired', 'disconnected' => 'Disconnected', 'error' => 'Needs attention'];
@endphp

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">BlackSync voice agents</h1>
            <div class="ws-page-actions">
                @if ($accounts->isNotEmpty())<button type="button" class="ws-btn" data-ws-open="ws-native-connect">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 13]) Connect another account</button>@endif
                <a class="ws-btn is-primary" href="https://blacksync.si/dashboard" target="_blank" rel="noopener noreferrer">Open BlackSync @include('workspace::partials.icon', ['name' => 'external', 'size' => 13])</a>
            </div>
        </div>
        <p class="ws-muted">Agents, campaigns, calls and usage from your BlackSync accounts, kept in sync with the CRM.</p>
    </div>

    <div class="ws-page-body is-padded">
        @if (session('success'))<div class="ws-callout" role="status">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="ws-callout is-danger" role="alert">{{ $errors->first() }}</div>@endif

        @if ($accounts->isEmpty())
            <div class="ws-empty ws-native-empty">
                <h2>Connect your BlackSync account</h2>
                <p>See your voice agents, campaigns and every call next to your leads. You sign in at BlackSync and pick the account to share.</p>
                <button type="button" class="ws-btn is-primary" data-ws-open="ws-native-connect">Connect BlackSync</button>
            </div>
        @else
            <div class="ws-native-grid">
                @foreach ($accounts as $account)
                    @php
                        $error = $account->data['last_error'] ?? null;
                        $ok = $account->status === 'connected' && ! $error;
                    @endphp
                    <section class="ws-native-card {{ $ok ? '' : 'is-error' }}">
                        <header>
                            <span class="ws-native-icon">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 16])</span>
                            <div>
                                <h2>{{ $account->data['account_name'] ?? 'BlackSync account' }}</h2>
                                <span class="ws-faint">{{ $typeNames[$account->data['account_type'] ?? ''] ?? 'BlackSync account' }}</span>
                            </div>
                            <span class="ws-native-status"><span class="ws-cal-dot"></span>{{ $ok ? 'Connected' : ($statusNames[$account->status] ?? 'Needs attention') }}</span>
                        </header>
                        <p class="ws-faint ws-native-sync">{{ $account->synced_at ? 'Synced '.\Illuminate\Support\Carbon::parse($account->synced_at)->diffForHumans() : 'First sync running' }}</p>
                        @if ($error)<p class="ws-native-error">{{ $error }}</p>@endif
                        <div class="ws-native-actions">
                            <a class="ws-btn is-sm" href="{{ route('admin.workspace.native.show', $account->id) }}">View agents and calls</a>
                            <form method="POST" action="{{ route('admin.workspace.native.sync', $account->id) }}">@csrf<button class="ws-btn is-sm is-ghost">@include('workspace::partials.icon', ['name' => 'refresh', 'size' => 12]) Sync now</button></form>
                            @unless ($ok)<button type="button" class="ws-btn is-sm is-primary" data-ws-open="ws-native-connect">Reconnect</button>@endunless
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    </div>

    <div class="ws-modal-backdrop" id="ws-native-connect" hidden>
        <form class="ws-modal" style="width: min(500px, 100%);" method="POST" action="{{ route('admin.workspace.native.connect') }}">
            @csrf
            <div class="ws-modal-head"><h2>Connect a BlackSync account</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
            <div class="ws-modal-body">
                <label class="ws-field">Whose account is it?<select class="ws-select" name="account_type">@foreach ($typeNames as $value => $name)<option value="{{ $value }}">{{ $name }}</option>@endforeach</select></label>
                <label class="ws-field">Account ID <span class="ws-faint">(optional, to double-check you pick the right one)</span><input class="ws-input" name="expected_account_id" placeholder="Found in BlackSync under Settings" autocomplete="off"></label>
                <label class="ws-cal-check"><input type="checkbox" name="allow_write" value="1"> <span>Let the CRM change campaigns. Every change still asks you to confirm.</span></label>
                <p class="ws-faint" style="margin: 0;">You'll sign in at BlackSync and choose the account. Reconnecting keeps everything already synced.</p>
            </div>
            <div class="ws-modal-foot"><button type="button" class="ws-btn" data-ws-close>Cancel</button><button class="ws-btn is-primary">Continue to BlackSync</button></div>
        </form>
    </div>
@endsection

@push('styles')
    <style>
        .ws-native-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }
        .ws-native-card { background: var(--cb-glass, #fff); border: 1px solid var(--cb-rim, #e5e7eb); border-radius: 18px; padding: 16px 18px; box-shadow: var(--cb-shadow); display: flex; flex-direction: column; gap: 10px; }
        .ws-native-card header { display: flex; align-items: center; gap: 12px; }
        .ws-native-card h2 { font-size: 15px; margin: 0; }
        .ws-native-icon { width: 36px; height: 36px; border-radius: 11px; background: #1e1b4b; color: #fff; display: grid; place-items: center; flex: none; }
        .ws-native-status { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: var(--ws-success, #15803d); white-space: nowrap; }
        .ws-native-card .ws-cal-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
        .ws-native-card.is-error .ws-native-status { color: var(--ws-danger, #dc2626); }
        .ws-native-sync { margin: 0; font-size: 12.5px; }
        .ws-native-error { margin: 0; font-size: 13px; color: var(--ws-danger, #dc2626); }
        .ws-native-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .ws-native-actions form { margin: 0; }
        .ws-native-empty { text-align: center; padding: 48px 16px; }
        .ws-cal-check { display: flex; align-items: flex-start; gap: 10px; font-size: 14px; }
        .ws-cal-check input { margin-top: 3px; width: 18px; height: 18px; flex: none; }
    </style>
@endpush
