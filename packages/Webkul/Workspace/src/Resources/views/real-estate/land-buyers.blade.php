@extends('workspace::layouts.app')
@section('title', 'Land buyers in '.$zip)

@section('content')
@php $money = fn ($v) => $v ? '$'.number_format((float) $v) : '—'; @endphp
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Land buyers in {{ $zip }}</h1>
            <p class="ws-muted" style="margin:4px 0 0">Current owners of vacant lots in {{ $city }} {{ $zip }} who bought them in the last {{ $months }} months, from the Wayne County roll. One mailing address counts as one buyer.</p>
        </div>
        <a class="ws-btn" href="{{ route('admin.workspace.real_estate.land') }}">Back to land</a>
    </div>
    @include('workspace::real-estate._tabs')
</div>

<section class="re-card">
    @if (! $buyers)
        <p class="ws-muted">No vacant-lot purchases with a recorded sale date in {{ $zip }} in the last {{ $months }} months. Try another ZIP or <a href="{{ request()->fullUrlWithQuery(['months' => 60]) }}">5 years</a>.</p>
    @else
        <form method="POST" action="{{ route('admin.workspace.real_estate.land.buyers.save') }}">@csrf
            <input type="hidden" name="city" value="{{ $city }}"><input type="hidden" name="zip" value="{{ $zip }}"><input type="hidden" name="months" value="{{ $months }}">
            <table class="re-ws-table">
                <thead><tr><th><input type="checkbox" data-re-all aria-label="Select all"></th><th>Buyer</th><th>Lots bought</th><th>Price range</th><th>Lots</th></tr></thead>
                <tbody>
                @foreach ($buyers as $b)
                    @php $have = isset($saved[$b['name']]); @endphp
                    <tr>
                        <td>@if ($have)<span class="re-badge" title="Already on your list">✓</span>@else<input type="checkbox" name="keys[]" value="{{ $b['key'] }}" @checked(count($b['purchases']) > 1 || $b['company'])>@endif</td>
                        <td><strong>{{ $b['name'] }}</strong>@if ($b['company'])<small>Company</small>@endif<small>{{ $b['mailing'] ?? 'No mailing address' }}</small></td>
                        <td><span class="re-badge is-{{ $b['tier'] }}">{{ count($b['purchases']) }}</span><small>Last {{ $b['last_bought'] }}</small></td>
                        <td>{{ $money($b['price_min']) }}@if ($b['price_max'] && $b['price_max'] !== $b['price_min']) – {{ $money($b['price_max']) }}@endif</td>
                        <td><small>@foreach (array_slice($b['purchases'], 0, 5) as $p){{ $p['address'] }} · {{ $p['acres'] ? $p['acres'].' ac' : '' }} · {{ $money($p['price']) }}<br>@endforeach</small></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($canEdit)<div style="margin-top:12px"><button class="ws-btn is-primary">Add selected to cash buyers</button> <span class="ws-muted" style="font-size:12.5px">Their buy box is Land in {{ $zip }}, priced from what they paid (±20%).</span></div>@endif
        </form>
    @endif
</section>
<p class="ws-muted re-ws-credit">Sale prices on the roll are what the county recorded; some transfers are $0 or $1 and show as —. Records don't show how a sale was paid for.</p>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
@endpush

@push('scripts')
<script>
document.querySelector('[data-re-all]')?.addEventListener('change', e => document.querySelectorAll('input[name="keys[]"]').forEach(c => c.checked = e.target.checked));
</script>
@endpush
