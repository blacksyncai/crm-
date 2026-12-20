@extends('workspace::settings._layout')
@section('title', 'AI Integrations')
@section('settings')
@php($labels = ['read' => 'Read only', 'write' => 'Read & change', 'manage' => 'Full management'])
<header><h1>AI Integrations</h1><p class="ws-muted">Let ChatGPT, Claude and other AI agents work in this CRM over MCP: search, create and update records, move deals, add tasks and follow-ups. Your role and record access always apply, and every change is logged here.</p></header>

<section class="ws-section"><header><h2>Status</h2></header><div class="ws-section-body">
    <p><span class="ws-badge">{{ $tokens->where('active', true)->count() ? 'Connected' : 'Not connected' }}</span>
    {{ $tokens->where('active', true)->count() }} active connection(s) · last call {{ $lastCall ? \Carbon\Carbon::parse($lastCall)->diffForHumans() : 'never' }} · last 7 days: {{ $stats['ok'] }} successful ({{ $stats['changes'] }} changes), {{ $stats['failed'] }} failed</p>
    <div style="display:flex;gap:8px;align-items:center;margin-top:10px"><code class="ws-help" style="flex:1;word-break:break-all">{{ $mcpUrl }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ $mcpUrl }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 12]) Copy</button></div>
</div></section>

<section class="ws-section"><header><h2>Connect ChatGPT</h2></header><div class="ws-section-body"><ol class="ws-steps">
    <li>In ChatGPT open <strong>Settings → Apps & Connectors → Advanced settings</strong> and turn on <strong>Developer mode</strong>.</li>
    <li>Choose <strong>Create</strong>, name it <em>BlackSync CRM</em>, paste the URL above and pick <strong>OAuth</strong>.</li>
    <li>On the CRM page that opens, tick <strong>Make changes</strong> (and <strong>Full management</strong> if you want deletes, merges and imports), then Allow.</li>
    <li>Already connected read-only? Change its access below, then in ChatGPT open the connector and click <strong>Refresh</strong> (or reconnect) so the new tools show up.</li>
</ol></div></section>

<section class="ws-section"><header><h2>Connect Claude</h2></header><div class="ws-section-body"><ol class="ws-steps">
    <li>In Claude open <strong>Settings → Connectors → Add custom connector</strong>, name it <em>BlackSync CRM</em> and paste the URL above.</li>
    <li>Click <strong>Connect</strong> and approve on the CRM page that opens.</li>
</ol></div></section>

@php($apiBase = app(\Webkul\Workspace\Tenancy\Tenancy::class)->base().'/api/v1')
<section class="ws-section" id="blacksync-app"><header><h2>Connect the BlackSync calling app</h2></header><div class="ws-section-body">
    <p class="ws-muted">The BlackSync AI calling app pushes every call (transcript, recording, summary, outcome) into this CRM, matches or creates the contact, and moves them into the pipeline stage you pick. Radar uses the same connection to find who to call next.</p>
    <div style="display:flex;gap:8px;align-items:center;margin-top:10px"><code class="ws-help" style="flex:1;word-break:break-all">{{ $apiBase }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ $apiBase }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 12]) Copy</button></div>
    <ol class="ws-steps">
        <li>In the BlackSync app open <strong>Integrations → BlackSync CRM</strong> and click <strong>Connect</strong>. Approve on the CRM page that opens (allow changes so calls can be saved).</li>
        <li>Or create an API key below with <em>changes</em> allowed and paste it with the API URL above into the app.</li>
        <li>Calls the app saves show on each company's <strong>Calls &amp; texts</strong> tab.</li>
    </ol>
</div></section>

@if(session('mcp_new_key'))<section class="ws-section"><header><h2>Copy your new key now</h2></header><div class="ws-section-body"><div style="display:flex;gap:8px;align-items:center"><code class="ws-help" style="flex:1;word-break:break-all">{{ session('mcp_new_key') }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ session('mcp_new_key') }}">Copy</button></div><p class="ws-muted">Shown once. Send it as <code>Authorization: Bearer</code> from MCP clients that use keys instead of OAuth.</p></div></section>@endif

<section class="ws-section"><header><h2>Connections & permissions</h2></header><div class="ws-section-body">
@forelse($tokens as $token)
    <div class="ws-check-row"><div style="flex:1"><strong>{{ $token->name }}</strong> <span class="ws-badge">{{ $token->kind === 'oauth' ? 'OAuth' : 'API key' }}</span> @unless($token->active)<span class="ws-badge">Expired</span>@endunless
        <p class="ws-muted">{{ $labels[$token->access] }} · created {{ $token->created_at->diffForHumans() }} · last used {{ $token->last_used_at?->diffForHumans() ?? 'never' }}{{ $token->last_client ? ' by '.$token->last_client : '' }}</p></div>
        <form method="POST" action="{{ route('admin.workspace.mcp.access', $token->id) }}" data-ws-ajax style="display:flex;gap:6px">@csrf @method('PUT')<select class="ws-input" name="access">@foreach($labels as $value => $label)@if($value === 'read' || in_array($value, $grantable))<option value="{{ $value }}" @selected($token->access === $value)>{{ $label }}</option>@endif @endforeach</select><button class="ws-btn is-sm" type="submit">Save</button></form>
        <form method="POST" action="{{ route('admin.workspace.mcp.revoke', $token->id) }}" data-ws-ajax>@csrf @method('DELETE')<button class="ws-btn is-danger is-sm" type="submit">Revoke</button></form></div>
@empty<p class="ws-muted">No connected AI clients yet.</p>@endforelse
<form method="POST" action="{{ route('admin.workspace.mcp.create') }}" data-ws-ajax style="display:flex;gap:8px;align-items:flex-end;margin-top:16px">@csrf<label class="ws-field" style="flex:1">New API key<input class="ws-input" name="name" required maxlength="100" placeholder="Claude Code on my laptop"></label><select class="ws-input" name="access">@foreach($labels as $value => $label)@if($value === 'read' || in_array($value, $grantable))<option value="{{ $value }}">{{ $label }}</option>@endif @endforeach</select><button class="ws-btn" type="submit">Create key</button></form>
</div></section>

<section class="ws-section"><header><h2>Recent AI activity</h2></header><div class="ws-section-body">
@if($recent->isEmpty())<p class="ws-muted">No AI activity yet.</p>@else
<table class="ws-table"><thead><tr><th>When</th><th>Client</th><th>Tool</th><th>Result</th></tr></thead><tbody>
@foreach($recent as $call)<tr><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($call->created_at)->diffForHumans() }}</td><td>{{ $call->client_name ?: '—' }}</td><td><code>{{ $call->tool }}</code></td><td><span class="ws-badge">{{ $call->undone_at ? 'undone' : str_replace('_', ' ', $call->status) }}</span> @if($call->error)<span class="ws-muted">{{ \Illuminate\Support\Str::limit($call->error, 120) }}</span>@endif</td></tr>@endforeach
</tbody></table>@endif
</div></section>

<section class="ws-section"><header><h2>Available tools</h2></header><div class="ws-section-body">
@foreach($tools as $group => $groupTools)<h3 style="margin:14px 0 6px">{{ $group }}</h3><table class="ws-table"><tbody>
@foreach($groupTools as $tool)<tr><td style="white-space:nowrap"><code>{{ $tool->name }}</code></td><td>{{ $tool->description }}</td><td><span class="ws-badge">{{ $labels[$tool->access] }}</span>@if($tool->confirm) <span class="ws-badge">Confirms</span>@endif</td></tr>@endforeach
</tbody></table>@endforeach
</div></section>

<section class="ws-section"><header><h2>Diagnostics</h2></header><div class="ws-section-body"><table class="ws-table"><tbody>
@foreach($diagnostics as $label => $value)<tr><td>{{ $label }}</td><td><code>{{ $value }}</code></td></tr>@endforeach
</tbody></table></div></section>
@endsection
