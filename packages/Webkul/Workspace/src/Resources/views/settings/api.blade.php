@extends('workspace::settings._layout')

@section('title', 'API')

@section('settings')
    <header>
        <div>
            <h1>API</h1>
            <p>Connect other apps to this CRM: the BlackSync AI app (blacksync.si), your own scripts, Zapier-style tools, or ChatGPT and Claude. Every request uses a key from this page, and the key decides which workspace it reaches.</p>
        </div>
    </header>

    @if (session('success'))<p class="ws-flash" role="status">{{ session('success') }}</p>@endif
    @if ($new = session('api_new_key'))
        <section class="ws-connect">
            <h2 style="margin:0;font-size:18px">Your new {{ $new['type'] === 'blacksync' ? 'BlackSync app token' : 'API key' }}</h2>
            <div class="ws-connect-key"><code>{{ $new['key'] }}</code><button type="button" class="ws-btn is-primary" data-ws-copy-text="{{ $new['key'] }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 13]) Copy</button></div>
            <p class="ws-muted" style="margin:0">It's shown only once. Copy it now and keep it somewhere safe.
                @if ($new['type'] === 'blacksync') Paste it into <strong>blacksync.si → Integrations → BlackSync CRM</strong>. @endif</p>
        </section>
    @endif

    <section class="ws-section">
        <header>Base URLs</header>
        <div class="ws-section-body ws-api-urls">
            <div><span>REST API</span><code>{{ $restBase }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ $restBase }}">Copy</button></div>
            <div><span>BlackSync app (blacksync.si)</span><code>{{ $blacksyncBase }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ $blacksyncBase }}">Copy</button></div>
            <div><span>MCP (ChatGPT, Claude)</span><code>{{ $mcpUrl }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ $mcpUrl }}">Copy</button></div>
            <p class="ws-muted">Send the key as a header on every request: <code>Authorization: Bearer YOUR_KEY</code></p>
        </div>
    </section>

    <section class="ws-section" id="blacksync">
        <header>Connect blacksync.si</header>
        <div class="ws-section-body">
            <ol class="ws-api-steps">
                <li>Create a BlackSync app token below (give it a name like "BlackSync AI").</li>
                <li>Copy it. It's shown only once.</li>
                <li>On blacksync.si, open <strong>Integrations → BlackSync CRM</strong> and paste the token. If it asks for the CRM address, use <code>{{ url('/') }}</code>.</li>
                <li>Done: AI calls, summaries and transcripts land on the right lead here, and leads sync both ways.</li>
            </ol>
            @if ($canWrite)
                <form method="POST" action="{{ route('admin.workspace.api.store') }}" class="ws-api-form">@csrf<input type="hidden" name="type" value="blacksync">
                    <input class="ws-input" name="name" required maxlength="100" value="BlackSync AI" aria-label="Token name"><button type="submit" class="ws-btn is-primary">Create BlackSync app token</button></form>
            @else <p class="ws-muted">Ask an admin to create the BlackSync app token.</p> @endif
            @if ($blacksync->isNotEmpty())
                <table class="ws-table ws-api-keys"><thead><tr><th>Name</th><th>Created by</th><th>Created</th><th>Last used</th><th></th></tr></thead><tbody>
                @foreach ($blacksync as $k)
                    <tr><td>{{ $k->name }}</td><td>{{ $owners[$k->user_id] ?? '—' }}</td><td>{{ $k->created_at->format('M j, Y') }}</td><td>{{ $k->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                        <td>@if ($canWrite)<form method="POST" action="{{ route('admin.workspace.api.delete', ['blacksync', $k->id]) }}" onsubmit="return confirm('Revoke {{ addslashes($k->name) }}? blacksync.si stops syncing until you paste a new token.')">@csrf @method('DELETE')<button class="ws-btn is-sm is-danger" type="submit">Revoke</button></form>@endif</td></tr>
                @endforeach
                </tbody></table>
            @endif
        </div>
    </section>

    <section class="ws-section">
        <header>REST API keys</header>
        <div class="ws-section-body">
            <form method="POST" action="{{ route('admin.workspace.api.store') }}" class="ws-api-form">@csrf<input type="hidden" name="type" value="rest">
                <input class="ws-input" name="name" required maxlength="100" placeholder="What it's for, e.g. Zapier" aria-label="Key name">
                <select class="ws-select" name="access" aria-label="Access"><option value="read">Read only</option>@if ($canWrite)<option value="write">Read and write</option>@endif</select>
                <button type="submit" class="ws-btn is-primary">Create API key</button></form>
            <p class="ws-muted">A key acts as you, with your permissions, and lasts a year. The same keys work for MCP.</p>
            @if ($rest->isNotEmpty())
                <table class="ws-table ws-api-keys"><thead><tr><th>Name</th><th>Access</th><th>Created</th><th>Last used</th><th>Expires</th><th></th></tr></thead><tbody>
                @foreach ($rest as $k)
                    <tr><td>{{ $k->name }}</td><td>{{ $k->access }}</td><td>{{ $k->created_at->format('M j, Y') }}</td><td>{{ $k->last_used_at?->diffForHumans() ?? 'Never' }}</td><td>{{ $k->expires_at?->format('M j, Y') ?? '—' }}</td>
                        <td><form method="POST" action="{{ route('admin.workspace.api.delete', ['rest', $k->id]) }}" onsubmit="return confirm('Revoke {{ addslashes($k->name) }}?')">@csrf @method('DELETE')<button class="ws-btn is-sm is-danger" type="submit">Revoke</button></form></td></tr>
                @endforeach
                </tbody></table>
            @endif
        </div>
    </section>

    <section class="ws-section ws-api-docs">
        <header>REST API reference ({{ $restBase }})</header>
        <div class="ws-section-body">
            <p>JSON in, JSON out. Errors come back as <code>{"error": "...", "message": "..."}</code> with a 4xx status; a missing or revoked key gets <code>401</code>. Changes are checked against the key owner's permissions, detect duplicates, and are logged.</p>
            <table class="ws-table"><thead><tr><th>Method</th><th>Path</th><th>What it does</th></tr></thead><tbody>
                @foreach ([
                    ['GET', '/me', 'The workspace, user and access of this key'],
                    ['GET', '/pipelines', 'Pipelines with their stages'],
                    ['GET', '/schema', 'Fields, sources, statuses and tags'],
                    ['GET', '/team', 'Users, for assigning records'],
                    ['GET', '/contacts?query=', 'Search contacts'], ['POST', '/contacts', 'Create a contact (finds an existing match first)'], ['GET', '/contacts/{id}', 'One contact'], ['PATCH', '/contacts/{id}', 'Update a contact'],
                    ['GET', '/companies?query=', 'Search companies (leads)'], ['POST', '/companies', 'Create a company'], ['GET', '/companies/{id}', 'One company with its people and deals'], ['PATCH', '/companies/{id}', 'Update a company'],
                    ['GET', '/opportunities?query=', 'Search deals'], ['POST', '/opportunities', 'Create a deal in a pipeline stage'], ['GET', '/opportunities/{id}', 'One deal'], ['PATCH', '/opportunities/{id}', 'Update a deal: stage, value, close date'],
                    ['GET', '/calls', 'Recent calls'], ['POST', '/calls', 'Record a call (upsert by external_id: recording, transcript, summary)'], ['GET', '/calls/{external_id}', 'One call'],
                    ['POST', '/notes', 'Add a note to a company or contact'], ['POST', '/tasks', 'Create a task or follow-up'],
                    ['GET', '/radar', 'Who to call next'],
                ] as [$method, $path, $what])
                    <tr><td><code>{{ $method }}</code></td><td><code>{{ $path }}</code></td><td>{{ $what }}</td></tr>
                @endforeach
            </tbody></table>
            <p><strong>Example:</strong> create a contact</p>
            <pre class="ws-api-pre">curl -X POST {{ $restBase }}/contacts \
  -H "Authorization: Bearer YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"name": "Jane Smith", "email": "jane@example.com", "phone": "+15551234567", "company_name": "Acme Inc"}'</pre>
            <p><strong>Example:</strong> check a key</p>
            <pre class="ws-api-pre">curl {{ $restBase }}/me -H "Authorization: Bearer YOUR_KEY"</pre>
            <p class="ws-muted">To see every field each endpoint takes, call <code>GET /schema</code>, or connect the MCP URL in ChatGPT or Claude and ask.</p>
        </div>
    </section>

    <section class="ws-section ws-api-docs">
        <header>BlackSync app API ({{ $blacksyncBase }})</header>
        <div class="ws-section-body">
            <p>This is what blacksync.si uses with a <code>bsc_…</code> token. You don't need to call it yourself.</p>
            <table class="ws-table"><tbody>
                @foreach ([['GET', '/me'], ['GET / POST', '/persons'], ['PATCH', '/persons/{id}'], ['GET', '/tags'], ['GET', '/pipelines'], ['PUT', '/pipelines/by-name (create or update with stages)'], ['GET / POST', '/leads'], ['GET / PATCH', '/leads/{id}'], ['GET / POST', '/activities (calls and notes)']] as [$method, $path])
                    <tr><td><code>{{ $method }}</code></td><td><code>{{ $path }}</code></td></tr>
                @endforeach
            </tbody></table>
        </div>
    </section>
@endsection
