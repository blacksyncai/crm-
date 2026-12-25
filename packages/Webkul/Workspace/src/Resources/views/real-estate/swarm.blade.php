@extends('workspace::layouts.app')
@section('title', 'Swarm analysis')
@section('page-class', 're-swarm-page')

@section('content')
<div class="ws-page-head">
    @include('workspace::real-estate._tabs')
</div>

<div class="sw" data-sw>
    <section class="sw-side">
        <div class="sw-card sw-controls">
            <header class="sw-hero">
                <span class="sw-new">New</span>
                <h1>Swarm analysis</h1>
                <p>Pull up to 250 listings in one go. Each gets an ARV, a rough repair cost and a max offer, best deals first.</p>
            </header>
            <form data-sw-form>
                <label class="sw-where">@include('workspace::partials.icon', ['name' => 'pin', 'size' => 15])
                    <input name="location" required minlength="2" maxlength="120" placeholder="City, ZIP or neighborhood, e.g. Southgate, MI" value="{{ $config['place'] }}" aria-label="Where to look" autocomplete="off">
                </label>
                <div class="sw-seg" role="radiogroup" aria-label="On or off market">
                    <button type="button" role="radio" aria-checked="false" data-sw-market="on">On market</button>
                    <button type="button" role="radio" aria-checked="true" data-sw-market="off">Off market</button>
                </div>
                <p class="sw-label">Properties <span data-sw-count-note>· 100 listings</span></p>
                <div class="sw-chips" role="radiogroup" aria-label="How many">
                    @foreach ([10, 50, 100, 250] as $n)<button type="button" role="radio" aria-checked="{{ $n === 100 ? 'true' : 'false' }}" data-sw-limit="{{ $n }}">{{ $n }}</button>@endforeach
                </div>
                <p class="sw-hint" data-sw-market-note>Off market: expired and withdrawn listings from the past year, plus foreclosures.</p>
                <button type="submit" class="sw-run" data-sw-run>@include('workspace::partials.icon', ['name' => 'bolt', 'size' => 15]) Run swarm <span data-sw-run-n>100</span></button>
            </form>
        </div>

        <div class="sw-results" data-sw-results hidden>
            <div class="sw-results-head">
                <h2><span data-sw-found>0</span> deals</h2>
                <select data-sw-sort aria-label="Sort deals">
                    <option value="score">Best deals first</option>
                    <option value="spread">Biggest spread</option>
                    <option value="price">Lowest price</option>
                    <option value="dom">Longest on market</option>
                </select>
            </div>
            <div class="sw-progress" data-sw-progress><span data-sw-progress-label>Pulling listings</span><i><b data-sw-bar></b></i></div>
            <ol class="sw-list" data-sw-list></ol>
            <p class="sw-foot">Numbers are quick estimates from listing data: ARV is Realtor.com's estimate until you pull comps, and repairs use a cost per square foot. Check every deal before you make an offer.</p>
        </div>
    </section>

    <section class="sw-map-wrap" aria-label="Map of deals">
        <div class="sw-map" data-sw-map></div>
    </section>
</div>

<aside class="sw-sheet" data-sw-sheet hidden aria-label="Property"></aside>
<div class="sw-shade" data-sw-shade hidden></div>

<script type="application/json" id="sw-config">@json($config)</script>
@endsection

@push('scripts')
@vite(['resources/js/real-estate-swarm.ts'], 'build')
@endpush
