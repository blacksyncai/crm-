@extends('workspace::layouts.app')
@section('title', $title ?? config('app.name'))
@push('styles')
    <meta http-equiv="content-language" content="{{ app()->getLocale() }}">
    <meta name="base-url" content="{{ url()->to('/') }}">
    <meta name="currency" content="{{ json_encode(['code' => config('app.currency'), 'symbol' => core()->currencySymbol(config('app.currency'))]) }}">
    {{ vite()->set(['src/Resources/assets/css/app.css', 'src/Resources/assets/js/app.js']) }}
    <style>:root { --brand-color: #d2522b; } .ws-legacy-content { flex: 1; min-height: 0; overflow: auto; padding: 22px; color: var(--ws-text); background: var(--ws-surface); } .ws-legacy-content #app { min-height: 100%; } </style>
    {!! view_render_event('admin.layout.head.after') !!}
@endpush
@section('content')
    <div class="ws-legacy-content"><div id="app"><x-admin::flash-group />{{ $slot }}</div></div>
@endsection
@push('scripts')
    {!! view_render_event('admin.layout.vue-app-mount.before') !!}
    <script>window.addEventListener('load', function () { if (window.app) window.app.mount('#app'); });</script>
    {!! view_render_event('admin.layout.vue-app-mount.after') !!}
@endpush
