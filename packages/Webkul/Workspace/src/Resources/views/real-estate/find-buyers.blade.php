@extends('workspace::layouts.app')
@section('title', 'Find investor buyers')

@section('content')
@php $money = fn ($v) => $v ? '$'.number_format((float) $v) : '—'; @endphp
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Find investor buyers</h1>
            <p class="ws-muted" style="margin:4px 0 0">Everyone who bought in a ZIP this past year as a company (LLC, trust, holdings) or without living there. The same investor under different LLC names at one mailing address counts as one buyer.</p>
        </div>
    </div>
    @include('workspace::real-estate._tabs')
</div>

<section class="re-card re-ws-find">
    <form method="GET" class="re-ws-inline"><input name="zip" value="{{ $zip }}" inputmode="numeric" pattern="\d{5}" maxlength="5" placeholder="ZIP" required><button class="ws-btn">Show</button></form>
    @if ($recent->isNotEmpty())<p class="ws-muted" style="margin:0;font-size:12.5px">Scanned: @foreach ($recent as $r)<a href="{{ route('admin.workspace.real_estate.buyers.find', ['zip' => \Illuminate\Support\Str::after($r->external_key, 're_buyer_scan:')]) }}">{{ \Illuminate\Support\Str::after($r->external_key, 're_buyer_scan:') }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>@endif
</section>

@if ($zip)
    @if (! $scan)
        <section class="re-card re-ws-empty">
            <h2>{{ $zip }} hasn't been scanned yet</h2>
            @if (! $rentcast)
                <p>This needs RentCast, which has the owner of record for each sale. Add the key in <a href="{{ route('admin.workspace.real_estate.settings') }}">Property data</a>.</p>
            @elseif ($canEdit)
                <p>One scan uses 1 RentCast request ({{ $used }} of {{ $limit }} used this month) and looks at up to 500 sales. The result is kept, so opening it again is free.</p>
                <form method="POST" action="{{ route('admin.workspace.real_estate.buyers.scan') }}">@csrf<input type="hidden" name="zip" value="{{ $zip }}"><button class="ws-btn is-primary">Scan {{ $zip }}</button></form>
            @endif
        </section>
    @else
        @php $buyers = collect($scan['buyers'] ?? []); @endphp
        <section class="re-card">
            <div class="re-ws-head-row">
                <div><h2 style="margin:0">{{ $buyers->count() }} investor buyers in {{ $zip }}</h2><small class="ws-muted">From {{ $scan['sales'] }} sales in the last 12 months · scanned {{ \Illuminate\Support\Carbon::parse($scan['scanned_at'])->diffForHumans() }} · {{ $buyers->where('tier', 'hot')->count() }} hot, {{ $buyers->where('tier', 'warm')->count() }} warm</small></div>
                @if ($canEdit && $rentcast)<form method="POST" action="{{ route('admin.workspace.real_estate.buyers.scan') }}">@csrf<input type="hidden" name="zip" value="{{ $zip }}"><input type="hidden" name="fresh" value="1"><button class="ws-btn is-sm" title="Uses 1 RentCast request">Scan again</button></form>@endif
            </div>
            @if ($buyers->isEmpty())
                <p class="ws-muted">No company or absentee purchases in the records for this ZIP this year.</p>
            @else
                <form method="POST" action="{{ route('admin.workspace.real_estate.buyers.save_found') }}">@csrf<input type="hidden" name="zip" value="{{ $zip }}">
                    <table class="re-ws-table">
                        <thead><tr><th><input type="checkbox" data-re-all aria-label="Select all"></th><th>Buyer</th><th>Activity</th><th>Bought</th><th>Price range</th><th>Recent buys</th></tr></thead>
                        <tbody>
                        @foreach ($buyers as $b)
                            @php $have = isset($saved[$b['name']]); @endphp
                            <tr>
                                <td>@if ($have)<span class="re-badge" title="Already on your list">✓</span>@else<input type="checkbox" name="keys[]" value="{{ $b['key'] }}" @checked($b['tier'] !== 'cold')>@endif</td>
                                <td><strong>{{ $b['name'] }}</strong>@if ($b['aliases'])<small>Also as {{ implode(', ', array_slice($b['aliases'], 0, 3)) }}</small>@endif<small>{{ $b['mailing'] ?? 'No mailing address' }}</small></td>
                                <td><span class="re-badge is-{{ $b['tier'] }}">{{ ucfirst($b['tier']) }}</span><small>{{ $b['purchases_12m'] }} in 12 mo · {{ $b['purchases_3m'] }} in 3 mo</small></td>
                                <td>{{ implode(', ', $b['property_types']) ?: '—' }}<small>Last {{ $b['last_bought'] }}</small></td>
                                <td>{{ $money($b['price_min']) }}@if ($b['price_max'] && $b['price_max'] !== $b['price_min']) – {{ $money($b['price_max']) }}@endif</td>
                                <td><small>@foreach ($b['purchases'] as $p){{ $p['address'] }} · {{ $money($p['price']) }}<br>@endforeach</small></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @if ($canEdit)<div style="margin-top:12px"><button class="ws-btn is-primary">Add selected to cash buyers</button> <span class="ws-muted" style="font-size:12.5px">Their buy box is set from what they bought (price range ±20%). Records give a mailing address, not a phone or email.</span></div>@endif
                </form>
            @endif
        </section>
    @endif
@endif
<p class="ws-muted re-ws-credit">Buyer merging and hot/warm/cold ranking follow <a href="https://github.com/marcmunoz-uno/cash-buyer-scraper" target="_blank" rel="noopener noreferrer">cash-buyer-scraper</a> (Apache-2.0). Purchase records don't show how a sale was paid for, so a buyer here is an active investor, not a confirmed cash buyer.</p>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
@endpush

@push('scripts')
<script>
document.querySelector('[data-re-all]')?.addEventListener('change', e => document.querySelectorAll('input[name="keys[]"]').forEach(c => c.checked = e.target.checked));
</script>
@endpush
