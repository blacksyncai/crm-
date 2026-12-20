@extends('workspace::settings._layout')

@section('title', 'BlackSync AI')

@section('settings')
    @php
        $owners = \Webkul\User\Models\UserProxy::modelClass()::query()->whereIn('id', $tokens->pluck('user_id')->filter())->pluck('name', 'id');
    @endphp
    <header>
        <div>
            <h1>BlackSync AI</h1>
            <p>Connect the BlackSync AI calling app with one API key. Every AI call then shows up here with its summary and transcript, and leads move through your pipelines on their own.</p>
        </div>
    </header>

    <section class="ws-connect">
        @if (session('blacksync_token'))
            <h2 style="margin: 0; font-size: 18px;">Your new API key</h2>
            <div class="ws-connect-key">
                <code>{{ session('blacksync_token') }}</code>
                <button type="button" class="ws-btn is-primary" data-ws-copy-text="{{ session('blacksync_token') }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 13]) Copy</button>
            </div>
            <p class="ws-muted" style="margin: 0 0 18px;">Paste it into <strong>blacksync.si → Integrations → BlackSync CRM</strong>. It's shown only once.</p>
        @else
            <p style="margin: 0 0 16px;">Create a key, then paste it into <strong>blacksync.si → Integrations → BlackSync CRM</strong>.</p>
        @endif

        <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.store') }}">@csrf<button type="submit" class="ws-btn {{ session('blacksync_token') ? '' : 'is-primary' }}">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) Create API key</button></form>

        <h3 style="margin: 24px 0 6px; font-size: 13px;">API keys</h3>
        @forelse ($tokens as $token)
            <div class="ws-check-row">
                <div style="flex: 1;">
                    <strong>{{ $token->data['name'] ?? 'API key' }}</strong>
                    <span class="ws-connect-status {{ ! empty($token->data['last_used_at']) ? 'is-on' : '' }}" style="margin-left: 6px; padding: 2px 9px;">{{ ! empty($token->data['last_used_at']) ? 'In use' : 'Not used yet' }}</span>
                    <p class="ws-muted">Created {{ $token->created_at?->diffForHumans() }}{{ isset($owners[$token->user_id]) ? ' by '.$owners[$token->user_id] : '' }} · last used {{ ! empty($token->data['last_used_at']) ? \Carbon\Carbon::createFromTimestamp($token->data['last_used_at'])->diffForHumans() : 'never' }}</p>
                </div>
                <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.delete', $token->id) }}" onsubmit="return confirm('Revoke this key? BlackSync AI stops syncing until it gets a new one.')">@csrf @method('DELETE')<button type="submit" class="ws-btn is-sm is-danger">Revoke</button></form>
            </div>
        @empty
            <p class="ws-muted" style="margin: 0;">No keys yet.</p>
        @endforelse
    </section>
@endsection
