@extends('workspace::settings._layout')

@section('title', 'BlackSync AI')

@section('settings')
    @php
        $lastUsed = $tokens->map(fn ($t) => $t->data['last_used_at'] ?? null)->filter()->max();
        $connected = $lastUsed !== null;
    @endphp
    <header>
        <div>
            <h1>BlackSync AI</h1>
            <p>Connect the BlackSync AI calling app. Every AI call then shows up here with its summary and transcript, and your leads move through your pipelines on their own.</p>
        </div>
    </header>

    <section class="ws-connect">
        @if (session('blacksync_token'))
            <span class="ws-connect-status is-on">● Key ready</span>
            <h2 style="margin: 14px 0 0; font-size: 18px;">Copy your key</h2>
            <div class="ws-connect-key">
                <code>{{ session('blacksync_token') }}</code>
                <button type="button" class="ws-btn is-primary" data-ws-copy-text="{{ session('blacksync_token') }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 13]) Copy</button>
            </div>
            <p class="ws-muted" style="margin: 0;">It's shown only once. If you lose it, just make a new one.</p>
            <ol class="ws-connect-steps">
                <li>Open <strong>BlackSync AI → Integrations → BlackSync CRM</strong>.</li>
                <li>Paste the key and click <strong>Connect</strong>. That's it.</li>
            </ol>
        @elseif ($tokens->isNotEmpty())
            <span class="ws-connect-status {{ $connected ? 'is-on' : '' }}">● {{ $connected ? 'Connected' : 'Key made, waiting for the app' }}</span>
            <p class="ws-muted" style="margin: 12px 0 0;">
                @if ($connected)
                    The app last synced {{ \Carbon\Carbon::createFromTimestamp($lastUsed)->diffForHumans() }}.
                @else
                    Paste the key into <strong>BlackSync AI → Integrations → BlackSync CRM</strong>. If you no longer have it, make a new one.
                @endif
            </p>
            <div style="display: flex; gap: 8px; margin-top: 18px; flex-wrap: wrap;">
                <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.store') }}" onsubmit="return confirm('Make a new key? The current key stops working, so paste the new one into the app.')">@csrf<button type="submit" class="ws-btn">Make a new key</button></form>
                <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.disconnect') }}" onsubmit="return confirm('Disconnect BlackSync AI? Calls stop syncing until you connect again.')">@csrf @method('DELETE')<button type="submit" class="ws-btn is-danger">Disconnect</button></form>
            </div>
        @else
            <span class="ws-connect-status">● Not connected</span>
            <ol class="ws-connect-steps">
                <li>Click <strong>Get my key</strong>.</li>
                <li>Paste it into <strong>BlackSync AI → Integrations → BlackSync CRM</strong>.</li>
            </ol>
            <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.store') }}" style="margin-top: 18px;">@csrf<button type="submit" class="ws-btn is-primary">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) Get my key</button></form>
        @endif
    </section>
@endsection
