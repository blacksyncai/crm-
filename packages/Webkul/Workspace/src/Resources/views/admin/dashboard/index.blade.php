@extends('workspace::layouts.app')
@section('title', 'Dashboard')
@section('content')
    @php $dashboardData = app(\Webkul\Workspace\Services\DashboardMetrics::class)->data(); @endphp
    @include('workspace::partials.getting-started')
    @if (bouncer()->hasPermission('workspace'))
        <nav class="ws-shortcuts" aria-label="Dashboard shortcuts">
            @foreach ([
                ['Intelligent Lists', 'list', route('admin.workspace.intelligent.index')],
                ['Pipeline', 'columns', $dashboardData['links']['opportunities']],
                ['Tasks', 'task', route('admin.workspace.tasks.index')],
                ['Calendar', 'calendar', route('admin.workspace.calendar.index')],
            ] as [$label, $icon, $url])
                <a class="ws-btn is-sm" href="{{ $url }}">@include('workspace::partials.icon', ['name' => $icon, 'size' => 16]) {{ $label }}</a>
            @endforeach
        </nav>
    @endif
    <div class="ws-page-body" id="blacksync-dashboard">
        <section class="ws-start" aria-label="Sales summary">
            <h1>Dashboard</h1>
            <p>{{ number_format($dashboardData['leads']) }} leads · {{ number_format($dashboardData['contacts']) }} contacts · {{ number_format($dashboardData['openCount']) }} open opportunities</p>
            <button type="button" class="ws-btn is-sm" onclick="location.reload()">Refresh dashboard</button>
        </section>
    </div>
    <script type="application/json" id="blacksync-dashboard-data">{!! json_encode($dashboardData, JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection
@push('styles')
    <link href="https://fonts.googleapis.com/css2?family=Urbanist:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/js/dashboard.tsx'], 'build')
@endpush
