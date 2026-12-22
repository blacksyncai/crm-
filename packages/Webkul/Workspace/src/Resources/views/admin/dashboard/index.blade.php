@extends('workspace::layouts.app')
@section('title', 'Dashboard')
@section('content')
    @php $dashboardData = app(\Webkul\Workspace\Services\DashboardMetrics::class)->data(); @endphp
    @include('workspace::partials.getting-started')
    <div class="ws-page-body" id="blacksync-dashboard"><div class="ws-empty"><h1>BlackSync dashboard</h1><p>Loading your sales workspace…</p></div></div>
    <script type="application/json" id="blacksync-dashboard-data">{!! json_encode($dashboardData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection
@push('styles')
    <link href="https://fonts.googleapis.com/css2?family=Urbanist:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/js/dashboard.tsx'], 'build')
@endpush
