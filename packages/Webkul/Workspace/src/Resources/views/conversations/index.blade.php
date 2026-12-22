@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
@endphp

@section('title', trans('workspace::app.conversations.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.conversations.title')</h1>
            <div class="ws-page-actions">
                @if (bouncer()->hasPermission('mail.compose'))
                    <a class="ws-btn is-primary is-sm" href="{{ route('admin.mail.index', ['route' => 'inbox']) }}">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14]) @lang('workspace::app.conversations.compose')</a>
                @endif
            </div>
        </div>
    </div>

    @include('workspace::conversations._channels', ['channel' => 'email', 'counts' => []])

    <nav class="ws-tabs is-sub" aria-label="Email folders">
        @foreach (trans('workspace::app.conversations.folders') as $key => $label)
            <a href="{{ route('admin.workspace.conversations.index', ['channel' => 'email', 'folder' => $key]) }}" class="ws-tab {{ $folder === $key ? 'is-active' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="ws-toolbar" data-ws-autosubmit>
        <input type="hidden" name="channel" value="email">
        <input type="hidden" name="folder" value="{{ $folder }}">
        <div class="ws-search-inline">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 14])
            <input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="@lang('workspace::app.common.search')">
        </div>
        <label class="ws-filter-chip">
            <input type="checkbox" class="ws-checkbox" name="unread" value="1" @checked(! empty($filters['unread']))>
            @lang('workspace::app.conversations.unread-only')
        </label>
    </form>

    <div class="ws-page-body" style="border-top: 1px solid var(--ws-border);">
        @forelse ($threads as $email)
            @php $organization = $email->person?->organization ?? $email->lead?->person?->organization; @endphp
            <a class="ws-row" href="{{ route('admin.mail.view', ['route' => $folder, 'id' => $email->id]) }}" style="grid-template-columns: 32px minmax(140px, 220px) minmax(0, 1fr) auto 92px; {{ $email->is_read ? '' : 'font-weight: 600;' }}">
                <span class="ws-type-icon is-email">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14])</span>
                <div class="ws-row-who">
                    {{ $presenter::sender($email) }}
                    @if ($email->emails_count)<span class="ws-muted">({{ $email->emails_count + 1 }})</span>@endif
                </div>
                <div class="ws-row-what">
                    <span class="ws-title">{{ $email->subject }}</span>
                    <span class="ws-snippet" style="font-weight: 400;">{{ $presenter::excerpt($email->reply, 140) }}</span>
                </div>
                <span class="ws-hide-sm">
                    @if ($organization)
                        <span class="ws-tag">{{ $organization->name }}</span>
                    @elseif ($email->lead)
                        <span class="ws-tag">{{ $email->lead->title }}</span>
                    @endif
                </span>
                <span class="ws-row-date ws-muted">{{ $presenter::due($email->updated_at) }}</span>
            </a>
        @empty
            <div class="ws-empty"><p>@lang('workspace::app.conversations.empty')</p></div>
        @endforelse

        @include('workspace::partials.pagination', ['paginator' => $threads])
    </div>
@endsection
