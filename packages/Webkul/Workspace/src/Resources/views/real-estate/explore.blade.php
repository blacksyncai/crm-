@extends('workspace::layouts.app')
@section('page-class', 're-page')
@section('title', 'Real Estate')

@section('content')
<div class="re-explore" data-re-explore>
    <header class="re-top">
        <div class="re-title">
            <h1 class="ws-page-title">Real Estate</h1>
            @include('workspace::real-estate._tabs')
        </div>
        <form class="re-search" data-re-search role="search">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 15])
            <input type="search" name="q" placeholder="Address, ZIP, city, county or APN" aria-label="Search properties" autocomplete="off">
            <button class="ws-btn is-sm" type="submit">Search</button>
        </form>
        @if($config['can']['edit'] ?? false)
            <button type="button" class="ws-btn is-sm" data-re-listings title="Pull for-sale, pending, sold or expired listings from Realtor.com. Free.">@include('workspace::partials.icon', ['name' => 'download', 'size' => 14]) Pull listings</button>
        @endif
        <div class="re-modes" role="group" aria-label="Map view">
            <button type="button" data-re-mode="map" aria-pressed="true">Map</button>
            <button type="button" data-re-mode="satellite">Aerial</button>
            <button type="button" data-re-mode="tilt">Tilted 3D</button>
            <button type="button" data-re-mode="photo3d">Photo 3D</button>
        </div>
    </header>

    <div class="re-notice" data-re-notice hidden></div>

    <div class="re-body">
        <aside class="re-left" data-re-left>
            <div class="re-kind" role="group" aria-label="Houses or land">
                <button type="button" data-re-kind="houses" aria-pressed="true">Houses</button>
                <button type="button" data-re-kind="land" aria-pressed="false">Land</button>
                @if(\Webkul\Workspace\RealEstate\Wholesaling::enabled())<a href="{{ route('admin.workspace.real_estate.land') }}" class="re-kind-link">Land tools</a>@endif
            </div>
            <details class="re-filters">
                <summary>Filters <span data-re-filter-count></span></summary>
                <form data-re-filters>
                    <label>Type<select name="type[]" multiple size="4">@foreach($config['types'] as $type)<option>{{ $type }}</option>@endforeach</select></label>
                    <div class="re-pair"><label>Min price<input name="min_value" inputmode="numeric" placeholder="$"></label><label>Max price<input name="max_value" inputmode="numeric" placeholder="$"></label></div>
                    <div class="re-pair"><label>Min beds<input name="min_beds" inputmode="numeric"></label><label>Owned at least<select name="held_min"><option value="">Any</option>@foreach([5,10,15,20] as $y)<option value="{{ $y }}">{{ $y }} years</option>@endforeach</select></label></div>
                    <label>Sold within<select name="sold_within"><option value="">Any time</option><option value="6">6 months</option><option value="12">12 months</option><option value="24">2 years</option></select></label>
                    <label>Listing status<select name="listing[]" multiple size="3">@foreach($config['listing'] as $status)<option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></label>
                    <label>In the CRM<select name="crm"><option value="">All</option><option value="saved">Saved</option><option value="unsaved">Not saved</option></select></label>
                    <label>List<select name="list" data-re-list-filter><option value="">Any</option></select></label>
                    <label class="re-check"><input type="checkbox" name="absentee" value="1"> Absentee owner (reported)</label>
                    <fieldset class="re-land-filters" data-re-land-filters hidden>
                        <legend>Land</legend>
                        <div class="re-pair"><label>Min acres<input name="min_acres" inputmode="decimal"></label><label>Max acres<input name="max_acres" inputmode="decimal"></label></div>
                        <div class="re-pair"><label>Land use<select name="land_use[]" multiple size="3">@foreach(\Webkul\Workspace\RealEstate\PropertySearch::LAND_USES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label>Max $ per acre<input name="max_per_acre" inputmode="numeric" placeholder="$"></label></div>
                        <label class="re-check"><input type="checkbox" name="out_of_state" value="1"> Owner lives out of state</label>
                        <label class="re-check"><input type="checkbox" name="delinquent" value="1"> Tax delinquent or forfeited</label>
                        <label class="re-check"><input type="checkbox" name="inherited" value="1"> Inherited (estate or probate)</label>
                        <label class="re-check"><input type="checkbox" name="company_owner" value="1"> Owned by a company</label>
                        <label class="re-check"><input type="checkbox" name="free_clear" value="1"> No mortgage holder (where a list says so)</label>
                    </fieldset>
                    <input type="hidden" name="land">
                    <label class="re-check"><input type="checkbox" name="unknown" value="1"> Include properties where a filtered value is unknown</label>
                    <label class="re-check" data-re-sample-toggle hidden><input type="checkbox" name="sample" value="1"> Show sample data instead of real data</label>
                    <input type="hidden" name="quick"><input type="hidden" name="distress">
                    <div class="re-filter-actions"><button type="reset" class="ws-btn is-ghost is-sm">Clear</button></div>
                </form>
            </details>
            <div class="re-quick" data-re-quick role="group" aria-label="One-tap lists">
                @foreach(\Webkul\Workspace\RealEstate\PropertySearch::QUICK as $key => $label)<button type="button" data-quick="{{ $key }}" aria-pressed="false" @if(in_array($key, \Webkul\Workspace\RealEstate\PropertySearch::LAND_QUICK, true)) data-re-land-only hidden @endif>{{ $label }}</button>@endforeach
                @if(\Webkul\Workspace\RealEstate\Wholesaling::enabled())@foreach(\Webkul\Workspace\RealEstate\Wholesaling::MARKERS as $key => $marker)<button type="button" data-distress="{{ $key }}" aria-pressed="false">{{ $marker['label'] }}</button>@endforeach @endif
                <p class="re-quick-note" data-re-quick-note hidden></p>
            </div>
            <div class="re-list-head"><strong data-re-count>…</strong> <span>in view</span>
                <select data-re-sort aria-label="Sort">@if(\Webkul\Workspace\RealEstate\Wholesaling::enabled())<option value="motivation">Most motivated</option>@endif<option value="address">Address</option><option value="value">Price</option><option value="last_sale">Longest owned</option></select>
            </div>
            <ol class="re-rows is-loading" data-re-rows aria-label="Properties" aria-busy="true">@for ($i = 0; $i < 5; $i++)<li class="re-row-skel" aria-hidden="true"><span></span><span></span><span></span></li>@endfor</ol>
            <button type="button" class="ws-btn is-sm re-more" data-re-more hidden>Load more</button>
        </aside>

        <section class="re-mapwrap">
            <div class="re-map" data-re-map aria-label="Property map"></div>
            <div class="re-cesium" data-re-cesium hidden></div>
            <div class="re-tools" role="toolbar" aria-label="Selection tools">
                <button type="button" data-re-tool="polygon" title="Draw an area: click points, then Finish">Draw area</button>
                <button type="button" data-re-tool="radius" title="Click a center point">Radius</button>
                <button type="button" data-re-tool="view">Select in view</button>
                <button type="button" data-re-tool="finish" hidden>Finish</button>
                <button type="button" data-re-tool="cancel" hidden>Cancel</button>
                <label data-re-radius hidden>Miles <input type="number" value="0.5" min="0.05" max="25" step="0.05"></label>
            </div>
            <div class="re-legend" data-re-legend>
                <label>Color by <select data-re-metric><option value="band">Opportunity score</option><option value="listing">Listing status</option><option value="saved">In CRM</option><option value="held">Years owned</option></select></label>
                <div data-re-legend-items></div>
            </div>
            <div class="re-empty" data-re-empty hidden></div>
            <div class="re-selection" data-re-selection hidden>
                <strong data-re-selected-count></strong>
                <button type="button" class="ws-btn is-sm" data-re-sel="list">Add to list</button>
                <button type="button" class="ws-btn is-sm" data-re-sel="outreach">Outreach preview</button>
                @if(\Webkul\Workspace\RealEstate\Wholesaling::enabled())<button type="button" class="ws-btn is-sm" data-re-sel="distress">Mark distress</button>@endif
                <button type="button" class="ws-btn is-ghost is-sm" data-re-sel="clear">Clear</button>
            </div>
        </section>

        <aside class="re-inspector" data-re-inspector hidden aria-label="Property details"></aside>
    </div>
</div>

<dialog class="re-dialog" data-re-dialog><form method="dialog" data-re-dialog-body></form></dialog>
<script type="application/json" id="re-config">@json($config)</script>
@endsection

@push('scripts')
@vite(['resources/js/real-estate.ts'], 'build')
@endpush
