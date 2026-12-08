@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
@endphp

@section('title', trans('workspace::app.notifications.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.notifications.title')</h1>
            <div class="ws-page-actions">
                <button type="button" class="ws-btn is-sm" data-ws-desktop-alerts>@include('workspace::partials.icon', ['name' => 'bell', 'size' => 14]) @lang('workspace::app.notifications.enable-desktop')</button>
                <a class="ws-btn is-sm" href="{{ route('admin.workspace.settings.notifications.edit') }}">@include('workspace::partials.icon', ['name' => 'settings', 'size' => 14]) @lang('workspace::app.notifications.preferences')</a>
                @if ($unread)
                    <form method="POST" action="{{ route('admin.workspace.notifications.read_all') }}">
                        @csrf
                        <button type="submit" class="ws-btn is-primary is-sm">@include('workspace::partials.icon', ['name' => 'check', 'size' => 14]) @lang('workspace::app.notifications.mark-all-read')</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <nav class="ws-tabs">
        <a href="{{ route('admin.workspace.notifications.index') }}" class="ws-tab {{ $filter === 'all' ? 'is-active' : '' }}">@lang('workspace::app.notifications.all')</a>
        <a href="{{ route('admin.workspace.notifications.index', ['filter' => 'unread']) }}" class="ws-tab {{ $filter === 'unread' ? 'is-active' : '' }}">@lang('workspace::app.notifications.unread') <span class="ws-tab-count">{{ $unread }}</span></a>
    </nav>

    <div class="ws-page-body">
        @forelse ($notifications as $notification)
            @php $type = \Webkul\Workspace\Notifications\Notifier::typeOf($notification); @endphp
            <a class="ws-notification-row {{ $notification->is_read ? '' : 'is-unread' }}" href="{{ route('admin.workspace.notifications.read', $notification->id) }}">
                <span class="ws-bell-icon is-{{ $type }}">@include('workspace::partials.icon', ['name' => \Webkul\Workspace\Notifications\Notifier::icon($type), 'size' => 15])</span>
                <div>
                    <div class="ws-notification-title">{{ $notification->title }}</div>
                    @if ($notification->description)<p>{{ $notification->description }}</p>@endif
                </div>
                <span class="ws-bell-time" title="{{ $notification->created_at->format('M j, Y g:ia') }}">{{ $presenter::ago($notification->created_at) }}</span>
            </a>
        @empty
            <div class="ws-empty">
                <div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'bell', 'size' => 24])</div>
                <p>@lang('workspace::app.notifications.empty')</p>
            </div>
        @endforelse

        @include('workspace::partials.pagination', ['paginator' => $notifications])
    </div>
@endsection
