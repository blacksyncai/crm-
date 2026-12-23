@extends('workspace::settings._layout')
@section('title', 'Property data')

@section('settings')
<header>
    <div>
        <h1>Property data</h1>
        <p>Where Real Estate gets property values, owners, sales and rents. Only admins see this page; your team just sees the data.</p>
    </div>
</header>

<div style="display:grid;gap:16px;max-width:980px">
    <p class="ws-muted" style="margin:0">Connect licensed data sources. Server keys are stored encrypted and never shown again. Map keys are sent to the browser by design, so restrict them to this domain at the provider. Nothing is bought or turned on here: paid lookups only run when someone clicks them, within the monthly limit you set.</p>

    @foreach($providers as $key => $p)
        <section class="re-card">
            <div style="display:flex;align-items:flex-start;gap:12px;justify-content:space-between;flex-wrap:wrap">
                <div style="max-width:620px">
                    <h2 style="margin:0 0 4px">{{ $p['name'] }}
                        @if(! empty($p['keyless']))<em class="re-badge is-crm">Built in · free</em>
                        @elseif(! empty($p['planned']))<em class="re-badge">Not built yet</em>
                        @elseif($p['configured'])<em class="re-badge is-crm">Connected{{ $p['key_source'] === 'environment' ? ' (environment)' : '' }}</em>
                        @else<em class="re-badge">Not connected</em>@endif
                    </h2>
                    <p style="margin:0 0 6px;font-size:13px">{{ $p['about'] }}</p>
                    <p class="ws-muted" style="margin:0;font-size:12px">Supplies: {{ implode(', ', str_replace('_', ' ', $p['capabilities'])) }} · <a href="{{ $p['docs'] }}" target="_blank" rel="noopener noreferrer">Docs ↗</a> · @if($p['signup'])<a href="{{ $p['signup'] }}" target="_blank" rel="noopener noreferrer">Get a key ↗</a> · @endif @if($p['env'])Environment variable: <code>{{ $p['env'] }}</code>@else No key needed @endif</p>
                    @if($p['monthly_limit'] !== null)<p style="margin:6px 0 0;font-size:12.5px">This month: <strong>{{ $p['used_this_month'] }}</strong> of {{ $p['monthly_limit'] }} requests</p>@endif
                </div>
                @if(empty($p['planned']) && empty($p['keyless']))
                    <div style="display:grid;gap:6px;min-width:260px">
                        <form method="POST" action="{{ route('admin.workspace.real_estate.providers.save', $key) }}" style="display:grid;gap:6px">
                            @csrf
                            <input class="ws-input" type="password" name="api_key" autocomplete="off" placeholder="{{ $p['configured'] ? 'Replace key' : 'Paste key' }}" aria-label="{{ $p['name'] }} key">
                            @if($p['monthly_limit'] !== null)<label style="font-size:12px">Monthly request limit <input class="ws-input" type="number" name="monthly_limit" min="0" value="{{ $p['monthly_limit'] }}"></label>@endif
                            <button class="ws-btn is-primary is-sm">Save</button>
                        </form>
                        @if($p['key_source'] === 'settings')<form method="POST" action="{{ route('admin.workspace.real_estate.providers.delete', $key) }}" onsubmit="return confirm('Remove this key?')">@csrf @method('DELETE')<button class="ws-btn is-ghost is-sm">Remove key</button></form>@endif
                    </div>
                @endif
            </div>
        </section>
    @endforeach

    <section class="re-card">
        <div style="display:flex;align-items:center;gap:12px;justify-content:space-between;flex-wrap:wrap">
            <div style="max-width:640px">
                <h2 style="margin:0 0 4px">Wholesaling tools @if($wholesaling)<em class="re-badge is-crm">On</em>@else<em class="re-badge">Off</em>@endif</h2>
                <p class="ws-muted" style="margin:0;font-size:13px">Seller motivation (distress markers and list stacking), a cash buyer list matched to deals in Dispositions, and contract terms with a due-diligence countdown. On by default for workspaces set up as Real Estate.</p>
            </div>
            <form method="POST" action="{{ route('admin.workspace.real_estate.wholesale.switch') }}">@csrf<input type="hidden" name="on" value="{{ $wholesaling ? 0 : 1 }}"><button class="ws-btn is-sm {{ $wholesaling ? '' : 'is-primary' }}">{{ $wholesaling ? 'Turn off' : 'Turn on' }}</button></form>
        </div>
        @if($wholesaling)
            <form method="POST" action="{{ route('admin.workspace.real_estate.wholesale.rotation') }}" style="margin-top:14px;border-top:1px solid var(--cb-line);padding-top:12px">@csrf
                <h3 style="margin:0 0 4px;font-size:14px">Seller lead rotation</h3>
                <p class="ws-muted" style="margin:0 0 8px;font-size:12.5px">New seller leads (saved from the map or sent in from Field Scout) go to these teammates in turn. Tick none to turn rotation off.</p>
                <div style="display:flex;flex-wrap:wrap;gap:6px 16px;margin-bottom:10px">@foreach($teammates as $t)<label style="display:flex;gap:6px;align-items:center;font-size:13px"><input type="checkbox" name="user_ids[]" value="{{ $t->id }}" @checked(in_array($t->id, $rotation, true))>{{ $t->name }}</label>@endforeach</div>
                <button class="ws-btn is-sm">Save rotation</button>
            </form>
        @endif
    </section>

    <section class="re-card">
        <h2>Pipeline presets</h2>
        <p class="ws-muted" style="margin-top:-4px;font-size:13px">Adds a pipeline to your CRM. Follow-ups stay as tasks rather than extra stages.</p>
        @foreach($presets as $key => $preset)
            <div style="display:flex;align-items:center;gap:12px;padding:8px 0;border-top:1px solid var(--cb-line);font-size:13px">
                <strong>{{ $preset['name'] }}</strong><span class="ws-muted">{{ implode(' → ', $preset['stages']) }} → Closed / Lost</span>
                <span style="margin-left:auto">@if(in_array(mb_strtolower($preset['name']), $installed, true))<em class="re-badge is-crm">Installed</em>@else<form method="POST" action="{{ route('admin.workspace.real_estate.pipelines.install', $key) }}">@csrf<button class="ws-btn is-sm">Install</button></form>@endif</span>
            </div>
        @endforeach
    </section>

    <section class="re-card">
        <h2>Sample data</h2>
        <p style="font-size:13px;margin-top:-4px">{{ $sample ? $sample.' clearly labelled sample properties are loaded. They are hidden from normal searches, left out of exports and can never be called.' : 'No sample data loaded.' }}</p>
        @if($sample)<form method="POST" action="{{ route('admin.workspace.real_estate.sample.remove') }}" onsubmit="return confirm('Remove all sample properties and their lists entries?')">@csrf @method('DELETE')<button class="ws-btn is-sm">Remove sample data</button></form>
        @else<form method="POST" action="{{ route('admin.workspace.real_estate.sample.load') }}">@csrf<button class="ws-btn is-sm">Load sample data</button></form>@endif
    </section>

    @if($usage->isNotEmpty())
        <section class="re-card"><h2>Usage this month</h2>
            <table class="re-tbl"><thead><tr><th>Provider</th><th>Result</th><th>Requests</th></tr></thead><tbody>@foreach($usage as $u)<tr><td>{{ $u->provider }}</td><td>{{ $u->status }}</td><td>{{ $u->units }}</td></tr>@endforeach</tbody></table>
        </section>
    @endif
</div>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
@endpush
