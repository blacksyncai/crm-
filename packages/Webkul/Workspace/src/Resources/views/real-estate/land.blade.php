@extends('workspace::layouts.app')
@section('title', 'Land deals')

@section('content')
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Land deals</h1>
            <p class="ws-muted" style="margin:4px 0 0">Vacant lots from the free county roll, priced per acre from sold land nearby. Offers go out by mail first.</p>
        </div>
        <a class="ws-btn is-primary" href="{{ route('admin.workspace.real_estate.index', ['land' => 1]) }}">Open land on the map</a>
    </div>
    @include('workspace::real-estate._tabs')
</div>

<div class="re-ws-stats">
    <div><span>Lots in the CRM</span><strong>{{ number_format($counts['land']) }}</strong><small>{{ number_format($counts['saved']) }} saved as leads</small></div>
    <div><span>Out-of-state owners</span><strong>{{ number_format($counts['out_of_state']) }}</strong><small>Mailing state isn't Michigan</small></div>
    <div><span>Tax delinquent</span><strong>{{ number_format($counts['delinquent']) }}</strong><small>On a delinquent or forfeited list</small></div>
    <div><span>Inherited</span><strong>{{ number_format($counts['inherited']) }}</strong><small>Estate or probate</small></div>
</div>

<section class="re-card re-land-lists">
    <h2>One-tap lists</h2>
    <div class="re-land-chips">
        @foreach ($quick as $key => $label)<a class="ws-btn is-sm" href="{{ route('admin.workspace.real_estate.index', ['land' => 1, 'quick' => $key]) }}">{{ $label }}</a>@endforeach
    </div>
    <p class="ws-muted re-land-note">Open one on the map, then "Save all as a list" to keep it, skip trace it or export letters.</p>
</section>

<div class="re-land-grid">
    @if ($canEdit)
    <section class="re-card">
        <h2>Bring in vacant land</h2>
        <p class="ws-muted re-land-note">Reads the Wayne County {{ \Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor::YEAR }} assessment roll (free). Vacant classes only: 102 agricultural, 202 commercial, 302 industrial, 402 residential, 502 timber. Each lot gets its owner, mailing address, acres, frontage and county values, then a map point from the Census (free).</p>
        <form method="POST" action="{{ route('admin.workspace.real_estate.land.import') }}" class="re-land-form" data-re-busy="Reading the county roll… big cities take a minute or two.">
            @csrf
            <label>City or township<input name="city" list="re-land-cities" required placeholder="Inkster"></label>
            <datalist id="re-land-cities">@foreach ($cities as $c)<option value="{{ $c }}">@endforeach</datalist>
            <label>ZIP codes <small>(optional, comma-separated)</small><input name="zips" placeholder="48141"></label>
            <div class="re-pair"><label>At least (acres)<input name="min_acres" inputmode="decimal" placeholder="0"></label><label>How many, at most<input name="limit" type="number" min="1" max="2000" value="500"></label></div>
            <label class="re-check"><input type="checkbox" name="out_of_state" value="1"> Only owners who live out of state</label>
            <label class="re-check"><input type="checkbox" name="company" value="1"> Only lots owned by a company</label>
            <button class="ws-btn is-primary">Bring in lots</button>
            <p class="ws-muted re-land-note">Detroit has over 120,000 vacant lots: narrow it by ZIP or owner first.</p>
        </form>
        @if ($imports->isNotEmpty())
            <h3 class="re-land-h3">Recent</h3>
            <ul class="re-land-recent">@foreach ($imports as $i)@php $d = json_decode($i->data, true) ?: []; @endphp<li>{{ $i->title }} · {{ number_format($d['found'] ?? 0) }} lots ({{ number_format($d['created'] ?? 0) }} new) · {{ \Illuminate\Support\Carbon::parse($i->created_at)->diffForHumans() }}</li>@endforeach</ul>
        @endif
    </section>
    @endif

    <section class="re-card">
        <h2>Forfeited-list lots</h2>
        @if ($forfeited['vacant'])
            <p>{{ $forfeited['vacant'] }} parcels on the Wayne 2027 forfeited list are vacant lots by their county class{{ $forfeited['untagged'] ? ', '.$forfeited['untagged'].' not labeled land yet' : ', all labeled land' }}.</p>
            @if ($canEdit && $forfeited['untagged'])
                <form method="POST" action="{{ route('admin.workspace.real_estate.land.tag_forfeited') }}">@csrf<button class="ws-btn">Label them land</button></form>
                <p class="ws-muted re-land-note">Changes their type to Land, adds acres and land facts, marks out-of-state and inherited owners, and tags their deals "land". Stages, values and contacts stay as they are.</p>
            @endif
        @else
            <p class="ws-muted">No vacant lots among the forfeited-list parcels in this workspace.</p>
        @endif

        <h2 style="margin-top:18px">Find land buyers</h2>
        <p class="ws-muted re-land-note">Who bought vacant land in a ZIP in the last two years, from the county roll (free). Each lot also shows its neighbors: they buy land more than anyone.</p>
        <form method="GET" action="{{ route('admin.workspace.real_estate.land.buyers') }}" class="re-ws-inline">
            <input name="city" list="re-land-cities" required placeholder="City" style="width:150px">
            <input name="zip" inputmode="numeric" pattern="\d{5}" maxlength="5" placeholder="ZIP" required style="width:100px">
            <button class="ws-btn">Find buyers</button>
        </form>

        @if ($canExport)
        <h2 style="margin-top:18px">Blind-offer letters</h2>
        <p class="ws-muted re-land-note">A mail-merge CSV for a saved list: owner, mailing address, the lot, its market value and your offer. Lots without a mailing address or a value are left out. Nothing is mailed from here.</p>
        @if ($lists->isEmpty())
            <p class="ws-muted">Save a list from the map first.</p>
        @else
            <form method="GET" class="re-ws-inline" data-re-letters>
                <select name="list" required>@foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
                <label style="display:flex;align-items:center;gap:4px;white-space:nowrap">Offer at <input name="pct" type="number" min="1" max="100" value="{{ $pct }}" style="width:60px">%</label>
                <button class="ws-btn">Download CSV</button>
            </form>
        @endif
        @endif
    </section>
</div>

<section class="re-card re-land-how">
    <h2>How land is priced</h2>
    <ul>
        <li><strong>Market value</strong> = median sold price per acre of land within the radius, in the same size band (under ½ acre, ½ to 2, 2 to 5, 5 to 10, 10 to 40, 40+), times the lot's acres. Sold land comes from Realtor.com (free).</li>
        <li>Where there are no sales in the band, the floor is <strong>twice the assessed value</strong>: Michigan assesses at half of market value.</li>
        <li><strong>Opening offer</strong> = {{ $pct }}% of market value (change it per lot or per letter run). Blind offers usually run 15 to 25%.</li>
        <li><strong>Assignment fee</strong> = what your buyer pays minus your contract price.</li>
        <li>Outreach is mail first. AI voice calls go only to owners who gave written consent.</li>
    </ul>
    @if (! $pipeline)<p class="re-warn">This workspace has no Wholesaling pipeline yet, so lots can't be added as deals.</p>@endif
</section>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
<style>
.re-land-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px;margin:14px 0}
.re-land-lists .re-land-chips{display:flex;flex-wrap:wrap;gap:8px}
.re-land-note{font-size:12.5px;margin:8px 0 0}
.re-land-form{display:grid;gap:10px;margin-top:12px}.re-land-form label{display:grid;gap:4px;font-size:12.5px;font-weight:600}.re-land-form label.re-check{display:flex;font-weight:500}
.re-land-form input:not([type=checkbox]){width:100%}.re-land-form button{justify-self:start}
.re-land-h3{font-size:13px;margin:16px 0 6px}.re-land-recent{margin:0;padding-left:18px;font-size:12.5px;color:var(--cb-muted)}
.re-land-how ul{margin:0;padding-left:18px;display:grid;gap:6px;font-size:13px}
</style>
@endpush

@push('scripts')
<script>
document.querySelector('[data-re-letters]')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = new FormData(e.target);
    location.href = @json(route('admin.workspace.real_estate.land.letters', '__LIST__')).replace('__LIST__', f.get('list')) + '?pct=' + encodeURIComponent(f.get('pct') || '');
});
document.querySelectorAll('[data-re-busy]').forEach((form) => form.addEventListener('submit', () => {
    const b = form.querySelector('button'); b.disabled = true; b.textContent = form.dataset.reBusy;
}));
</script>
@endpush
