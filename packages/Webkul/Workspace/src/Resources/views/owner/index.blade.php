@extends('workspace::layouts.app')
@section('title', 'Admin')
@section('content')
<div class="ws-page-head"><div class="ws-page-title-row"><h1 class="ws-page-title">Admin</h1></div>
<p class="ws-muted">Every BlackSync account. Click one to see its team, contacts, companies and deals, or Open it to set it up. Only you can see this page. Nothing here sends email.</p></div>
@if(session('success'))<p class="ws-flash" role="status">{{ session('success') }}</p>@endif
@if($invite = session('invite_link'))<div class="ws-flash ws-owner-link" role="status"><span>Join link for {{ $invite['workspace'] }}:</span> <input class="ws-input" readonly value="{{ $invite['url'] }}" onclick="this.select()"> <button type="button" class="ws-btn is-sm" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);this.textContent='Copied'">Copy</button></div>@endif
@if($errors->any())<p class="ws-flash is-error" role="alert">{{ $errors->first() }}</p>@endif

<form method="GET" class="ws-owner-search" style="display:flex;gap:8px;align-items:center;margin:0 0 14px;flex-wrap:wrap">
    <input class="ws-input" type="search" name="q" value="{{ $q }}" placeholder="Find a contact or company in any account: name, email or phone" style="max-width:460px">
    <button class="ws-btn" type="submit">Search all accounts</button>@if($q)<a class="ws-link" href="{{ route('admin.workspace.owner') }}">Clear</a>@endif
</form>
@if($results !== null)
<section class="ws-section" style="margin-bottom:16px">
    <header>Matches for "{{ $q }}"</header>
    @forelse($results as $g)
        <div class="ws-section-body">
            <strong>@if($g['id'])<a class="ws-link" href="{{ route('admin.workspace.owner.show', $g['id']) }}">{{ $g['name'] }}</a>@else{{ $g['name'] }}@endif</strong>
            <ul style="margin:6px 0 0;padding-left:18px">
                @foreach($g['people'] as $r)<li>{{ $r->name }}@if($r->company) · {{ $r->company }}@endif @if($r->email) · {{ $r->email }}@endif @if($r->phone) · {{ $r->phone }}@endif</li>@endforeach
                @foreach($g['companies'] as $c)<li>Company: {{ $c->name }}</li>@endforeach
            </ul>
            @if($g['id'])<a class="ws-link" style="font-size:12.5px" href="{{ route('admin.workspace.owner.show', ['id' => $g['id'], 'tab' => 'contacts', 'q' => $q]) }}">See all in {{ $g['name'] }} →</a>@endif
        </div>
    @empty
        <p class="ws-muted ws-section-body">No contact or company matches that in any account.</p>
    @endforelse
</section>
@endif

<section class="ws-section ws-owner-list">
    <header>Accounts ({{ $tenants->count() }})</header>
    @if($tenants->isEmpty())<p class="ws-muted" style="padding:16px">No workspaces yet.</p>@else
    <div class="ws-table-wrap"><table class="ws-table">
        <thead><tr><th>Account</th><th>Type</th><th>Owner</th><th>Status</th><th>In it</th><th>Pipelines</th><th>Created</th><th></th></tr></thead>
        <tbody>
        @foreach($tenants as $t)
            <tr>
                <td><a class="ws-link" href="{{ route('admin.workspace.owner.show', $t->id) }}"><strong>{{ $t->name }}</strong></a><br><small class="ws-muted">{{ $t->slug }}</small></td>
                <td>{{ $t->industry ?? '—' }}</td>
                <td>{{ $t->owner_name ?: '—' }}<br><small class="ws-muted">{{ $t->owner_email }}</small>@if($t->created_by_owner)<br><small class="ws-muted">Made here, not invited yet unless you did</small>@endif</td>
                <td>@if(! $t->ready_at && $t->status === 'provisioning')<span class="ws-pill">Setting up…</span>@elseif($t->status === 'failed')<span class="ws-pill is-danger" title="{{ $t->error }}">Setup failed</span>@else<span class="ws-pill">{{ ucfirst(str_replace('_', ' ', $t->status)) }}</span>@if($t->trial_ends_at && $t->status === 'trialing')<br><small class="ws-muted">Trial to {{ \Illuminate\Support\Carbon::parse($t->trial_ends_at)->format('M j') }}</small>@endif @endif</td>
                <td>@if($t->stats){{ $t->stats['users'] }} {{ $t->stats['users'] === 1 ? 'user' : 'users' }} · {{ number_format($t->stats['companies']) }} companies · {{ number_format($t->stats['deals']) }} deals @if($t->stats['last_activity'])<br><small class="ws-muted">Last activity {{ \Illuminate\Support\Carbon::parse($t->stats['last_activity'])->diffForHumans() }}</small>@endif @else — @endif</td>
                <td><small>{{ $t->stats ? implode(', ', array_slice($t->stats['pipelines'], 0, 3)) : '—' }}</small></td>
                <td><small>{{ \Illuminate\Support\Carbon::parse($t->created_at)->format('M j, Y') }}</small></td>
                <td>@if($t->ready_at && ! in_array($t->status, ['failed', 'deleted'], true))<form method="POST" action="{{ route('admin.workspace.owner.enter', $t->id) }}" onsubmit="return confirm('Open {{ addslashes($t->name) }} as its owner? You can come back with the banner at the top.')">@csrf<button type="submit" class="ws-btn is-sm is-primary">Open</button></form>
                    <details class="ws-owner-invite"><summary class="ws-btn is-sm">Invite</summary>
                        <form method="POST" action="{{ route('admin.workspace.owner.invite', $t->id) }}">@csrf
                            <input class="ws-input" type="email" name="email" required placeholder="client@email.com" value="{{ $t->created_by_owner ? $t->owner_email : '' }}">
                            <select class="ws-select" name="role"><option value="admin">Admin (full access)</option><option value="member">Team member</option></select>
                            <label class="ws-check"><input type="checkbox" name="send" value="1"> Email the invite</label>
                            <button type="submit" class="ws-btn is-sm is-primary">Make invite link</button>
                        </form>
                    </details>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>

<section class="ws-section" style="margin-top:16px">
    <header>Create an account for a client</header>
    <form method="POST" action="{{ route('admin.workspace.owner.store') }}" class="ws-section-body ws-owner-form">@csrf
        <label class="ws-field">Business name<input class="ws-input" name="business_name" required maxlength="150" value="{{ old('business_name') }}"></label>
        <label class="ws-field">Type<select class="ws-select" name="industry" required>@foreach($industries as $key => $industry)<option value="{{ $key }}" @selected(old('industry') === $key)>{{ $industry['name'] }}</option>@endforeach</select></label>
        <label class="ws-field">Owner email (the client's)<input class="ws-input" type="email" name="owner_email" required value="{{ old('owner_email') }}"></label>
        <label class="ws-field">Owner name<input class="ws-input" name="owner_name" maxlength="150" value="{{ old('owner_name') }}"></label>
        <label class="ws-field">Custom type (only for "Other")<input class="ws-input" name="custom_industry" maxlength="100" value="{{ old('custom_industry') }}"></label>
        <p class="ws-muted">It gets its own pipeline for that type (none of BlackSync's) and a free trial. No email goes to the client; they can sign in with that email once you invite them.</p>
        <button type="submit" class="ws-btn is-primary">Create workspace</button>
    </form>
</section>
<style>.ws-panel>*{flex-shrink:0}/* sections keep their full height; the panel scrolls */
</style>
@endsection
