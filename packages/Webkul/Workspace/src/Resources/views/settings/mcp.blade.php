@extends('workspace::settings._layout')
@section('title', 'Connect ChatGPT & Claude')
@section('settings')
@php
    $mcpUrl = url('/mcp');
    $definitions = app(\Webkul\Workspace\Http\Controllers\McpController::class)->definitions();
@endphp
<header><h1>Connect ChatGPT & Claude</h1><p class="ws-muted">Give ChatGPT or Claude scoped access to this CRM over MCP. They can look up companies, deals and tasks, find the best BlackSync opportunities, and (with write access) log notes, calls and tasks for you.</p></header>

<section class="ws-section">
    <header><h2>Your MCP server URL</h2></header>
    <div class="ws-section-body">
        <div style="display: flex; gap: 8px; align-items: center;">
            <code class="ws-help" style="flex: 1; word-break: break-all;">{{ $mcpUrl }}</code>
            <button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ $mcpUrl }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 12]) Copy</button>
        </div>
        <p class="ws-muted" style="margin-top: 10px;">Sign-in uses OAuth: when the AI app opens this CRM's approval page, sign in and choose read-only or read & write. Your role and record access still apply, and you can revoke access below at any time.</p>
    </div>
</section>

<section class="ws-section">
    <header><h2>Claude</h2></header>
    <div class="ws-section-body">
        <ol class="ws-steps">
            <li>In Claude (web or desktop), open <strong>Settings → Connectors</strong> and choose <strong>Add custom connector</strong>.</li>
            <li>Name it <em>BlackSync CRM</em> and paste the URL above. Leave the OAuth client fields empty.</li>
            <li>Click <strong>Connect</strong>, approve access on the CRM page that opens, then enable the connector in a chat from the tools menu.</li>
        </ol>
    </div>
</section>

<section class="ws-section">
    <header><h2>ChatGPT</h2></header>
    <div class="ws-section-body">
        <ol class="ws-steps">
            <li>In ChatGPT, open <strong>Settings → Apps & Connectors → Advanced settings</strong> and turn on <strong>Developer mode</strong> (an admin may need to allow it on Business/Enterprise plans).</li>
            <li>Back in <strong>Apps & Connectors</strong>, choose <strong>Create</strong>. Name it <em>BlackSync CRM</em>, paste the URL above and pick <strong>OAuth</strong> for authentication.</li>
            <li>Approve access on the CRM page that opens. In a chat, pick the connector from the <strong>+</strong> menu. The <code>search</code> and <code>fetch</code> tools also work for deep research.</li>
        </ol>
    </div>
</section>

@if(session('mcp_new_key'))<section class="ws-section"><header><h2>Copy your new key now</h2></header><div class="ws-section-body"><div style="display: flex; gap: 8px; align-items: center;"><code class="ws-help" style="flex: 1; word-break: break-all;">{{ session('mcp_new_key') }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ session('mcp_new_key') }}">Copy</button></div><p class="ws-muted">This key is shown once. Send it as an <code>Authorization: Bearer</code> header from MCP clients that use API keys instead of OAuth (for example Claude Code: <code>claude mcp add --transport http blacksync-crm {{ $mcpUrl }} --header "Authorization: Bearer KEY"</code>).</p></div></section>@endif

<section class="ws-section"><header><h2>API keys for other MCP clients</h2></header><div class="ws-section-body"><form method="POST" action="{{ route('admin.workspace.mcp.create') }}" data-ws-ajax>@csrf<label class="ws-field">Name<input class="ws-input" name="name" required maxlength="100" placeholder="Claude Code on my laptop"></label>@if(bouncer()->hasPermission('workspace.edit'))<label><input type="checkbox" name="write" value="1"> Allow write tools (notes, calls, tasks, tickets, new leads, stage changes)</label>@endif<div style="margin-top:12px"><button class="ws-btn" type="submit">Create key</button></div></form><p class="ws-muted" style="margin-top:12px">Personal keys expire after 90 days. OAuth access refreshes automatically until revoked.</p></div></section>

<section class="ws-section"><header><h2>Active access</h2></header><div class="ws-section-body">@forelse($tokens as $token)<div class="ws-check-row"><div style="flex:1"><strong>{{ $token->data['name'] ?? 'AI connector' }}</strong><p class="ws-muted">{{ implode(', ',$token->data['scopes']??[]) }} · created {{ $token->created_at->diffForHumans() }}</p></div><form method="POST" action="{{ route('admin.workspace.mcp.revoke',$token->id) }}" data-ws-ajax>@csrf @method('DELETE')<button class="ws-btn is-danger" type="submit">Revoke</button></form></div>@empty<p class="ws-muted">No connected AI clients.</p>@endforelse</div></section>

<section class="ws-section">
    <header><h2>What the AI can do</h2></header>
    <div class="ws-section-body">
        <table class="ws-table">
            <tbody>
                @foreach ($definitions as $name => [$description, , , $scope])
                    <tr>
                        <td style="white-space: nowrap;"><code>{{ $name }}</code></td>
                        <td>{{ $description }}</td>
                        <td><span class="ws-badge">{{ $scope === 'write' ? 'Write access' : 'Read' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="ws-muted" style="margin-top: 10px;">Nothing here can call, text or email anyone, or read connected-account secrets.</p>
    </div>
</section>
@endsection
