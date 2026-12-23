@extends('workspace::layouts.app')
@section('title', 'Cash buyers')

@section('content')
@php
    $money = fn ($v) => $v === null || $v === '' ? null : '$'.number_format((float) $v);
    $range = fn ($b) => $b->price_min || $b->price_max ? trim(($money($b->price_min) ?? 'Any').' – '.($money($b->price_max) ?? 'any')) : 'Any price';
@endphp
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Cash buyers</h1>
            <p class="ws-muted" style="margin:4px 0 0">Each buyer's buy box. When a deal reaches Dispositions, buyers are ranked by zip (30), property type (25), price (20) and state (15). Reliability drops when a buyer backs out.</p>
        </div>
    </div>
    @include('workspace::real-estate._tabs')
</div>

@if ($canEdit)
    <details class="re-card re-ws-add" @if ($buyers->isEmpty() || $errors->any()) open @endif>
        <summary><strong>Add a cash buyer</strong></summary>
        @include('workspace::real-estate._buyer-form', ['buyer' => null, 'action' => route('admin.workspace.real_estate.buyers.store'), 'method' => 'POST'])
    </details>
@endif

@if ($buyers->isEmpty())
    <section class="re-card re-ws-empty"><h2>No cash buyers yet</h2><p>Add the investors you sell deals to, with the zips, property types and price range they buy. They are matched to every deal you move to Dispositions.</p></section>
@else
    <section class="re-card">
        <table class="re-ws-table">
            <thead><tr><th>Buyer</th><th>Buys in</th><th>Types</th><th>Price</th><th>Funding</th><th>Reliability</th><th></th></tr></thead>
            <tbody>
            @foreach ($buyers as $b)
                <tr class="{{ $b->active ? '' : 'is-inactive' }}">
                    <td><strong>{{ $b->name }}</strong>@if ($b->company)<small>{{ $b->company }}</small>@endif<small>{{ collect([$b->email, $b->phone])->filter()->implode(' · ') ?: 'No contact details' }}</small>@unless ($b->active)<em class="re-badge">Inactive</em>@endunless</td>
                    <td>{{ collect($b->zips)->take(6)->implode(', ') }}{{ count($b->zips) > 6 ? ' +'.(count($b->zips) - 6) : '' }}@if ($b->states)<small>{{ implode(', ', $b->states) }}</small>@endif @if (! $b->zips && ! $b->states)<span class="ws-muted">Anywhere</span>@endif</td>
                    <td>{{ $b->property_types ? implode(', ', $b->property_types) : 'Any' }}</td>
                    <td>{{ $range($b) }}</td>
                    <td>{{ $funding[$b->funding] ?? $b->funding }}</td>
                    <td><span class="re-ws-score {{ $b->reliability < 60 ? 'is-low' : '' }}">{{ $b->reliability }}%</span><small>{{ $b->closed_count }} closed · {{ $b->backed_out_count }} backed out</small></td>
                    <td>@if ($canEdit)<details class="re-ws-edit"><summary>Edit</summary>@include('workspace::real-estate._buyer-form', ['buyer' => $b, 'action' => route('admin.workspace.real_estate.buyers.update', $b->id), 'method' => 'PUT'])</details>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
@endif
<p class="ws-muted re-ws-credit">Buyer matching follows <a href="https://github.com/InsulaCRM/InsulaCRM" target="_blank" rel="noopener noreferrer">InsulaCRM</a>'s rubric (MIT license).</p>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
@endpush
