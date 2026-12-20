@extends('workspace::layouts.app')
@section('title', 'Deal analysis · '.$profile['address'])

@section('content')
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">{{ $profile['address'] }}</h1>
            <p class="ws-muted" style="margin:4px 0 0">@if($profile['sample'])<em class="re-badge is-sample">Sample data</em> @endif Deal analysis · <a href="{{ route('admin.workspace.real_estate.index') }}">Back to the map</a>@if($profile['crm']['opportunity_url']) · <a href="{{ $profile['crm']['opportunity_url'] }}">Opportunity</a>@endif</p>
        </div>
    </div>
    @include('workspace::real-estate._tabs')
</div>

<div class="re-analyze" data-re-deal>
    <section class="re-card">
        <h2>Assumptions</h2>
        <p class="ws-muted" style="font-size:12px;margin:-4px 0 12px">Every number is yours to edit. Estimates from data sources are starting points only. Example: buy at $80,000 and assign to a buyer at $95,000 for a $15,000 gross spread before costs.</p>
        <form class="re-inputs" data-re-inputs>
            @foreach($labels as $key => $label)
                <label>{{ $label }}<input name="{{ $key }}" inputmode="decimal" value="{{ $inputs[$key] ?? '' }}" @disabled(! $can['edit'])></label>
            @endforeach
        </form>
        @if($can['edit'])
            <label style="display:grid;gap:4px;font-size:11.5px;font-weight:600;color:var(--cb-muted);margin-top:12px">Notes<textarea name="notes" rows="3" data-re-notes style="font:inherit;font-size:13px;padding:8px 10px;border:1px solid var(--cb-line);border-radius:10px;background:var(--cb-glass);color:var(--cb-text)"></textarea></label>
            <div style="display:flex;gap:8px;margin-top:12px"><button type="button" class="ws-btn is-primary is-sm" data-re-save>Save as version {{ ($versions->first()['version'] ?? 0) + 1 }}</button></div>
        @endif
    </section>

    <section class="re-card">
        <h2>Projected numbers</h2>
        <div data-re-results></div>
    </section>

    <section class="re-card">
        <h2>Comparables</h2>
        @php $comps = $profile['comps']; @endphp
        @if(count($comps['items']))
            <p style="font-size:12.5px">{{ $comps['summary']['count'] }} used · median ${{ number_format($comps['summary']['median_ppsf'] ?? 0) }}/sq ft @if($comps['summary']['implied_value']) · implies about ${{ number_format($comps['summary']['implied_value']) }}@endif @if($comps['summary']['from'])· {{ $comps['summary']['from'] }} to {{ $comps['summary']['to'] }}@endif</p>
            <table class="re-comps"><thead><tr><th>Address</th><th>Price</th><th>$/sq ft</th><th>Size</th><th>Date</th><th>Mi</th></tr></thead><tbody>
            @foreach($comps['items'] as $c)<tr class="{{ $c['excluded'] ? 'is-excluded' : '' }}"><td>{{ $c['address'] }}<small>{{ $c['basis'] === 'listing' ? 'asking price' : 'sold' }}</small></td><td>{{ $c['price'] ? '$'.number_format($c['price']) : '—' }}</td><td>{{ $c['ppsf'] ? '$'.number_format($c['ppsf']) : '—' }}</td><td>{{ $c['sqft'] ? number_format($c['sqft']) : '—' }}</td><td>{{ $c['date'] ?? '—' }}</td><td>{{ $c['distance_mi'] ?? '—' }}</td></tr>@endforeach
            </tbody></table>
            <p class="ws-muted" style="font-size:11.5px">{{ $comps['summary']['method'] }} Include or exclude comparables from the property drawer on the map.</p>
        @else
            <p class="ws-muted">No comparables yet. Refresh the property from a data source; none are invented.</p>
        @endif
    </section>

    <section class="re-card">
        <h2>Versions & approval</h2>
        <p class="ws-muted" style="font-size:12px;margin-top:-4px">Statuses are a record for your team. Nothing here sends an offer, signs a contract or moves money.</p>
        @forelse($versions as $v)
            <div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-top:1px solid var(--cb-line);font-size:12.5px;flex-wrap:wrap">
                <strong>v{{ $v['version'] }}</strong>
                <span>{{ $v['results']['gross_spread'] !== null ? 'Gross $'.number_format($v['results']['gross_spread']) : 'Gross —' }} · {{ $v['results']['net_spread'] !== null ? 'Net $'.number_format($v['results']['net_spread']) : 'Net —' }}</span>
                <span class="ws-muted">{{ $v['by'] }} · {{ \Illuminate\Support\Carbon::parse($v['created_at'])->diffForHumans() }}</span>
                <em class="re-badge">{{ str_replace('_', ' ', $v['status']) }}{{ $v['approved_by'] ? ' by '.$v['approved_by'] : '' }}</em>
                @if($can['edit'])
                    <span style="margin-left:auto;display:flex;gap:6px">
                        <button type="button" class="ws-btn is-ghost is-sm" data-re-load="{{ $v['version'] }}">Load</button>
                        @if($can['approve'] && ! $v['approved_by'])<button type="button" class="ws-btn is-sm" data-re-status="{{ $v['id'] }}" data-status="approved">Approve</button>@endif
                        @if($v['approved_by'])<select data-re-status-select="{{ $v['id'] }}" class="ws-select" style="font-size:12px">@foreach(['approved' => 'Approved', 'offer_sent' => 'Offer sent', 'accepted' => 'Accepted', 'declined' => 'Declined'] as $k => $l)<option value="{{ $k }}" @selected($v['status'] === $k)>{{ $l }}</option>@endforeach</select>@endif
                    </span>
                @endif
            </div>
        @empty
            <p class="ws-muted">No saved versions yet.</p>
        @endforelse
        <h2 style="margin-top:18px">Document checklist</h2>
        <ul class="re-checklist" data-re-checklist>
            @php $checklist = ['Title search ordered', 'Purchase agreement reviewed by counsel', 'Assignment agreement prepared', 'Repair estimate or inspection on file', 'Buyer proof of funds received', 'Earnest money terms agreed, handled outside the CRM']; $done = $versions->first()['results']['checklist'] ?? []; @endphp
            @foreach($checklist as $item)
                <li><label><input type="checkbox" value="{{ $item }}" @checked(in_array($item, $done, true)) @disabled(! $can['edit'])> {{ $item }}</label></li>
            @endforeach
        </ul>
    </section>
</div>

@php $dealConfig = ['results' => $results, 'versions' => $versions, 'routes' => $routes, 'property' => $profile['id'], 'can' => $can]; @endphp
<script type="application/json" id="re-deal-config">@json($dealConfig)</script>
@endsection

@push('scripts')
@vite(['resources/js/real-estate-deal.ts'], 'build')
@endpush
