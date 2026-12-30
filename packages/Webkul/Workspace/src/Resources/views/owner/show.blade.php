@extends('workspace::layouts.app')
@section('title', $tenant->name.' · Admin')
@section('content')
@php
    $ago = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->diffForHumans() : '—';
    $day = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('M j, Y') : '—';
    $money = fn ($v) => '$'.number_format((float) $v);
    $link = fn (array $p = []) => route('admin.workspace.owner.show', array_merge(['id' => $tenant->id, 'tab' => $tab], $p));
@endphp
<div class="ws-page-head">
    <p class="ws-muted" style="margin:0 0 4px"><a class="ws-link" href="{{ route('admin.workspace.owner') }}">← All accounts</a></p>
    <div class="ws-page-title-row">
        <h1 class="ws-page-title">{{ $tenant->name }}</h1>
        <div class="ws-owner-actions">
            @if($open)
                <form method="POST" action="{{ route('admin.workspace.owner.enter', $tenant->id) }}" onsubmit="return confirm('Open {{ addslashes($tenant->name) }} as its owner? Come back with the banner at the top.')">@csrf<button type="submit" class="ws-btn is-primary">Open to set it up</button></form>
            @endif
        </div>
    </div>
    <p class="ws-muted" style="margin:4px 0 0">
        {{ $tenant->industry ?? 'No type' }} · Owner {{ $tenant->owner_name ?: '—' }} ({{ $tenant->owner_email }})
        · <span class="ws-pill">{{ ucfirst(str_replace('_', ' ', $tenant->status)) }}</span>
        @if($tenant->trial_ends_at && $tenant->status === 'trialing') · trial to {{ $day($tenant->trial_ends_at) }} @endif
        · created {{ $day($tenant->created_at) }}
    </p>
</div>

@if($error)<p class="ws-flash is-error" role="alert">{{ $error }}</p>@endif
@if(! $open)<p class="ws-flash" role="status">This workspace isn't ready to read yet{{ $tenant->status === 'failed' ? ': setup failed' : '' }}.</p>@endif

@if($view)
    <div class="ws-owner-stats">
        @foreach(['users' => 'Active users', 'contacts' => 'Contacts', 'companies' => 'Companies', 'deals' => 'Deals', 'open_tasks' => 'Open tasks'] as $k => $label)
            <div><b>{{ number_format($view['counts'][$k]) }}</b><span>{{ $label }}</span></div>
        @endforeach
        <div><b>{{ $ago($view['last_activity']) }}</b><span>Last activity</span></div>
    </div>

    <nav class="ws-owner-tabs" aria-label="Account sections">
        @foreach($tabs as $key => $label)
            <a href="{{ route('admin.workspace.owner.show', ['id' => $tenant->id, 'tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if(in_array($tab, ['contacts', 'companies', 'deals'], true))
        <form method="GET" class="ws-owner-search">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input class="ws-input" type="search" name="q" value="{{ $q }}" placeholder="Search {{ strtolower($tabs[$tab]) }}…">
            <button class="ws-btn" type="submit">Search</button>
            @if($q)<a class="ws-link" href="{{ $link() }}">Clear</a>@endif
            <span class="ws-muted">{{ number_format($view['total']) }} {{ $view['total'] === 1 ? 'result' : 'results' }}</span>
        </form>
    @endif

    <section class="ws-section">
    @switch($tab)
        @case('overview')
            <header>Pipelines</header>
            @forelse($view['pipelines'] as $p)
                <div class="ws-section-body">
                    <strong>{{ $p->name }}</strong>@if($p->is_default) <small class="ws-muted">default</small>@endif
                    <div class="ws-owner-stages">
                        @foreach($p->stages as $s)<span>{{ $s->name }} <b>{{ $s->deals }}</b>@if($s->value > 0) <small>{{ $money($s->value) }}</small>@endif</span>@endforeach
                    </div>
                </div>
            @empty
                <p class="ws-muted ws-section-body">No pipelines yet.</p>
            @endforelse
            <header>Connected apps</header>
            @if($view['connections']->isEmpty())
                <p class="ws-muted ws-section-body">Nothing connected yet (email, calendar, phone).</p>
            @else
                <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>What</th><th>Provider</th><th>Account</th><th>Status</th><th>Last sync</th></tr></thead><tbody>
                @foreach($view['connections'] as $c)
                    <tr><td>{{ ucfirst(str_replace('_', ' ', $c->kind)) }}</td><td>{{ $c->provider }}</td><td>{{ $c->address ?: '—' }}</td><td>{{ $c->status ?: '—' }}</td><td>{{ $ago($c->synced_at) }}</td></tr>
                @endforeach
                </tbody></table></div>
            @endif
            @break

        @case('team')
            <header>People with access</header>
            <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Sees</th><th>Status</th><th>Added</th></tr></thead><tbody>
            @foreach($view['rows'] as $u)
                <tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->role ?? '—' }}</td><td>{{ ['global' => 'All records', 'group' => 'Their groups', 'individual' => 'Own records'][$u->view_permission] ?? $u->view_permission }}</td><td>{{ $u->status ? 'Active' : 'Off' }}</td><td>{{ $day($u->created_at) }}</td></tr>
            @endforeach
            </tbody></table></div>
            @if($view['invites']->isNotEmpty())
                <header>Invites not accepted yet</header>
                <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>Email</th><th>Sent</th><th>Expires</th></tr></thead><tbody>
                @foreach($view['invites'] as $i)<tr><td>{{ $i->email }}</td><td>{{ $ago($i->created_at) }}</td><td>{{ $day($i->expires_at) }}</td></tr>@endforeach
                </tbody></table></div>
            @endif
            @break

        @case('contacts')
            <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>Name</th><th>Company</th><th>Email</th><th>Phone</th><th>Owner</th><th>Added</th></tr></thead><tbody>
            @forelse($view['rows'] as $r)
                <tr><td><strong>{{ $r->name }}</strong>@if($r->job_title)<br><small class="ws-muted">{{ $r->job_title }}</small>@endif</td><td>{{ $r->company ?? '—' }}</td><td>{{ $r->email ?? '—' }}</td><td>{{ $r->phone ?? '—' }}</td><td>{{ $r->owner ?? '—' }}</td><td>{{ $day($r->created_at) }}</td></tr>
            @empty
                <tr><td colspan="6" class="ws-muted">No contacts{{ $q ? ' match "'.$q.'"' : ' yet' }}.</td></tr>
            @endforelse
            </tbody></table></div>
            @break

        @case('companies')
            <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>Company</th><th>People</th><th>Added</th></tr></thead><tbody>
            @forelse($view['rows'] as $r)
                <tr><td><strong>{{ $r->name }}</strong></td><td>{{ $r->people }}</td><td>{{ $day($r->created_at) }}</td></tr>
            @empty
                <tr><td colspan="3" class="ws-muted">No companies{{ $q ? ' match "'.$q.'"' : ' yet' }}.</td></tr>
            @endforelse
            </tbody></table></div>
            @break

        @case('deals')
            <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>Deal</th><th>Contact</th><th>Pipeline</th><th>Stage</th><th>Value</th><th>Owner</th><th>Added</th></tr></thead><tbody>
            @forelse($view['rows'] as $r)
                <tr><td><strong>{{ $r->title }}</strong></td><td>{{ $r->person ?? '—' }}</td><td>{{ $r->pipeline ?? '—' }}</td><td>{{ $r->stage ?? '—' }}</td><td>{{ $money($r->lead_value) }}</td><td>{{ $r->owner ?? '—' }}</td><td>{{ $day($r->created_at) }}</td></tr>
            @empty
                <tr><td colspan="7" class="ws-muted">No deals{{ $q ? ' match "'.$q.'"' : ' yet' }}.</td></tr>
            @endforelse
            </tbody></table></div>
            @break

        @case('activity')
            <header>Latest 100 calls, notes, meetings and tasks</header>
            <div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>What</th><th>Type</th><th>By</th><th>Done</th><th>When</th></tr></thead><tbody>
            @forelse($view['rows'] as $a)
                <tr><td>{{ $a->title ?: '—' }}</td><td>{{ ucfirst($a->type) }}</td><td>{{ $a->user ?? '—' }}</td><td>{{ $a->is_done ? 'Yes' : 'No' }}</td><td>{{ $ago($a->created_at) }}</td></tr>
            @empty
                <tr><td colspan="5" class="ws-muted">Nothing yet.</td></tr>
            @endforelse
            </tbody></table></div>
            @break
    @endswitch
    </section>

    @if($view['total'] > $per)
        @php $pages = (int) ceil($view['total'] / $per); @endphp
        <nav class="ws-owner-pager" aria-label="Pages">
            @if($page > 1)<a class="ws-btn is-sm" href="{{ $link(['q' => $q ?: null, 'page' => $page - 1]) }}">← Previous</a>@endif
            <span class="ws-muted">Page {{ $page }} of {{ $pages }}</span>
            @if($page < $pages)<a class="ws-btn is-sm" href="{{ $link(['q' => $q ?: null, 'page' => $page + 1]) }}">Next →</a>@endif
        </nav>
    @endif
@endif

<style>
.ws-panel>*{flex-shrink:0}/* sections keep their full height; the panel scrolls */
.ws-owner-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin:16px 0}
.ws-owner-stats>div{background:var(--ws-surface);border:1px solid var(--ws-border);border-radius:14px;padding:12px 14px;display:flex;flex-direction:column;gap:2px}
.ws-owner-stats b{font-size:20px}.ws-owner-stats span{color:var(--ws-muted);font-size:12.5px}
.ws-owner-tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 12px}
.ws-owner-tabs a{padding:7px 14px;border-radius:999px;border:1px solid var(--ws-border);color:var(--ws-text);text-decoration:none;font-weight:600;font-size:13px}
.ws-owner-tabs a[aria-current]{background:var(--ws-text);color:var(--ws-bg,#fff);border-color:var(--ws-text)}
.ws-owner-search{display:flex;gap:8px;align-items:center;margin:0 0 12px;flex-wrap:wrap}.ws-owner-search .ws-input{max-width:320px}
.ws-owner-stages{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.ws-owner-stages span{border:1px solid var(--ws-border);border-radius:10px;padding:4px 10px;font-size:12.5px}
.ws-owner-pager{display:flex;gap:10px;align-items:center;justify-content:center;margin:14px 0}
.ws-section>header+.ws-section-body,.ws-section .ws-section-body+header{margin-top:0}
</style>
@endsection
