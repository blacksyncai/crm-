@extends('workspace::settings._layout')

@section('title', 'Integrations')

@section('settings')
    <header>
        <div>
            <h1>Integrations</h1>
            <p>Plug your tools into BlackSync. Each one takes a minute, and you can change it any time.</p>
        </div>
        <span class="ws-hub-score" aria-label="{{ $connected }} of {{ $total }} connected"><strong>{{ $connected }}</strong> of {{ $total }} connected</span>
    </header>
    @if(app(\Webkul\Workspace\Platform\Nango::class)->secret())
        <a class="ws-btn is-primary" href="{{ route('admin.workspace.hub.nango') }}">Connect apps with Nango →</a>
    @endif

    @foreach ($groups as $group => $cards)
        <section class="ws-hub-group" aria-labelledby="hub-{{ \Illuminate\Support\Str::slug($group) }}">
            <h2 id="hub-{{ \Illuminate\Support\Str::slug($group) }}">{{ $group }}</h2>
            <div class="ws-hub-grid">
                @foreach ($cards as $card)
                    <a class="ws-hub-card {{ $card['on'] ? 'is-on' : '' }}" href="{{ $card['route'] }}" data-hub="{{ $card['key'] }}">
                        <span class="ws-hub-top">
                            <span class="ws-hub-logos">
                                @include('workspace::partials.app-logo', ['app' => $card['logo'] ?? null, 'icon' => $card['icon'] ?? 'plug', 'size' => 40])
                                @if (! empty($card['logo2']))@include('workspace::partials.app-logo', ['app' => $card['logo2'], 'size' => 40])@endif
                            </span>
                            <span class="ws-hub-pill">{{ $card['status'] }}</span>
                        </span>
                        <strong class="ws-hub-name">{{ $card['name'] }}</strong>
                        <span class="ws-hub-blurb">{{ $card['blurb'] }}</span>
                        <span class="ws-hub-cta">{{ $card['on'] ? 'Manage' : 'Set up' }} →</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
@endsection
