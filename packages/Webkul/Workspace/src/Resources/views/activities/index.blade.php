@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $typeIcons = ['call' => 'phone', 'meeting' => 'calendar', 'lunch' => 'task', 'note' => 'note', 'email' => 'mail', 'file' => 'file', 'system' => 'bolt'];
@endphp

@section('title', trans('workspace::app.activities.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.activities.title')</h1>
        </div>
    </div>

    <form method="GET" class="ws-toolbar" data-ws-autosubmit>
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'filter', 'size' => 14])
            <select name="type">
                <option value="">@lang('workspace::app.activities.all-types')</option>
                @foreach (['call', 'meeting', 'lunch', 'note', 'email', 'file', 'system'] as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>@lang('workspace::app.types.'.$type)</option>
                @endforeach
            </select>
        </label>
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'users', 'size' => 14])
            <select name="owner">
                <option value="">@lang('workspace::app.common.all-users')</option>
                <option value="me" @selected(($filters['owner'] ?? '') === 'me')>@lang('workspace::app.common.me')</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected(($filters['owner'] ?? '') == $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'calendar', 'size' => 14])
            <select name="days">
                <option value="">@lang('workspace::app.activities.any-time')</option>
                @foreach ([1, 7, 30, 90] as $days)
                    <option value="{{ $days }}" @selected(($filters['days'] ?? '') == $days)>@lang('workspace::app.activities.last-days', ['days' => $days])</option>
                @endforeach
            </select>
        </label>
    </form>

    <div class="ws-page-body" style="border-top: 1px solid var(--ws-border); padding: 0 24px;">
        @forelse ($activities as $activity)
            @php
                $person = $activity->persons->first();
                $organization = $person?->organization;
                $lead = $activity->leads->first();
            @endphp
            <div class="ws-event">
                <span class="ws-type-icon is-{{ $activity->type }}">@include('workspace::partials.icon', ['name' => $typeIcons[$activity->type] ?? 'note', 'size' => 14])</span>
                <div>
                    <div class="ws-event-head">
                        <span class="ws-event-title">{{ $activity->title ?: trans('workspace::app.types.'.$activity->type) }}</span>
                        @if ($organization)
                            <a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}">{{ $organization->name }}</a>
                        @elseif ($lead)
                            <a class="ws-link" href="{{ route('admin.leads.view', $lead->id) }}">{{ $lead->title }}</a>
                        @endif
                        @if ($person)<span class="ws-muted">{{ $person->name }}</span>@endif
                        @if (in_array($activity->type, ['call', 'meeting', 'lunch']))
                            <span class="ws-tag" style="{{ $activity->is_done ? 'color: var(--ws-success);' : '' }}">{{ $activity->is_done ? trans('workspace::app.activities.completed') : trans('workspace::app.activities.pending') }}</span>
                        @endif
                        <span class="ws-event-time">
                            <span class="ws-avatar is-sm" style="background: {{ $presenter::avatarColor($activity->user?->name) }}; vertical-align: middle;">{{ $presenter::initials($activity->user?->name) }}</span>
                            {{ $activity->created_at?->format('M j, Y g:ia') }}
                        </span>
                    </div>
                    @php $body = $presenter::activityBody($activity); @endphp
                    @if ($body['text'] !== '' || $body['link'] || $body['next'])
                        <div class="ws-event-body">{{ $body['text'] }}</div>
                        @if ($body['next'] || $body['link'])
                            <div class="ws-event-foot">
                                @if ($body['next'])<span><strong>Next step:</strong> {{ $body['next'] }}</span>@endif
                                @if ($body['link'])<a class="ws-btn is-sm is-ghost" href="{{ $body['link'] }}" target="_blank" rel="noopener noreferrer">@include('workspace::partials.icon', ['name' => 'play', 'size' => 12]) Recording and details</a>@endif
                            </div>
                        @endif
                    @endif
                    @if ($activity->schedule_from && ! $activity->is_done)
                        <div class="ws-task-meta">@lang('workspace::app.activities.scheduled-for', ['date' => $activity->schedule_from->format('M j, Y g:ia')])</div>
                    @endif
                </div>
            </div>
        @empty
            <div class="ws-empty"><p>{{ collect(request()->except(['page', 'sort', 'direction']))->filter(fn ($v) => $v !== null && $v !== '')->isEmpty() ? trans('workspace::app.activities.none') : trans('workspace::app.activities.empty') }}</p></div>
        @endforelse

        @include('workspace::partials.pagination', ['paginator' => $activities])
    </div>
@endsection
