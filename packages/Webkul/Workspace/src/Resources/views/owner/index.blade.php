@extends('workspace::layouts.app')
@section('title', 'Owner console')
@section('content')
<div class="ws-page-head"><div class="ws-page-title-row"><h1 class="ws-page-title">Owner console</h1></div>
<p class="ws-muted">Every BlackSync workspace. Each one has its own private database. Create one for a client, open it to set it up, and invite them when it's ready. Nothing here sends email.</p></div>
@if(session('success'))<p class="ws-flash" role="status">{{ session('success') }}</p>@endif
@if($invite = session('invite_link'))<div class="ws-flash ws-owner-link" role="status"><span>Join link for {{ $invite['workspace'] }}:</span> <input class="ws-input" readonly value="{{ $invite['url'] }}" onclick="this.select()"> <button type="button" class="ws-btn is-sm" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);this.textContent='Copied'">Copy</button></div>@endif
@if($errors->any())<p class="ws-flash is-error" role="alert">{{ $errors->first() }}</p>@endif

<section class="ws-section ws-owner-list">
    <header>Workspaces ({{ $tenants->count() }})</header>
    @if($tenants->isEmpty())<p class="ws-muted" style="padding:16px">No workspaces yet.</p>@else
    <div class="ws-table-wrap"><table class="ws-table">
        <thead><tr><th>Workspace</th><th>Type</th><th>Owner</th><th>Status</th><th>In it</th><th>Pipelines</th><th>Created</th><th></th></tr></thead>
        <tbody>
        @foreach($tenants as $t)
            <tr>
                <td><strong>{{ $t->name }}</strong><br><small class="ws-muted">{{ $t->slug }}</small></td>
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
    <header>Create a workspace for a client</header>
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
@endsection
