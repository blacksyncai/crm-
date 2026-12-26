@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $outcomes = \Webkul\Workspace\Platform\CallOutcomes::class;
    $phoneNames = [];
    $lastDay = null;
@endphp

@section('title', trans('workspace::app.conversations.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.conversations.title')</h1>
            <div class="ws-page-actions">
                <a class="ws-btn is-sm" href="{{ route('admin.workspace.reports.index') }}">@include('workspace::partials.icon', ['name' => 'chart', 'size' => 14]) Call report</a>
            </div>
        </div>
        <p class="ws-muted" style="margin: 4px 0 0;">Every call, voicemail, text and email in one place: open a row for the recording, AI summary and transcript.</p>
    </div>

    @include('workspace::partials.comms-switch', ['active' => in_array($channel, ['calls', 'texts', 'missed'], true) ? $channel : null])
    @include('workspace::conversations._channels', ['channel' => $channel, 'counts' => $counts])

    <form method="GET" class="ws-toolbar" data-ws-autosubmit>
        <input type="hidden" name="channel" value="{{ $channel }}">
        <div class="ws-search-inline">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 14])
            <input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name, number or transcript">
        </div>
        <select class="ws-select" name="direction" style="width: auto;">
            <option value="">In and out</option>
            <option value="in" @selected(($filters['direction'] ?? '') === 'in')>Inbound only</option>
            <option value="out" @selected(($filters['direction'] ?? '') === 'out')>Outbound only</option>
        </select>
    </form>

    <div class="ws-page-body ws-convo-feed">
        @forelse ($items as $item)
            @php
                $record = $item['record'];
                $day = $item['at']?->isToday() ? 'Today' : ($item['at']?->isYesterday() ? 'Yesterday' : $item['at']?->format('l, M j'));
            @endphp
            @if ($day !== $lastDay)
                <h2 class="ws-convo-day">{{ $day }}</h2>
                @php $lastDay = $day; @endphp
            @endif

            @if ($item['type'] === 'aicall')
                @php
                    $aiPerson = $record->persons->first();
                    $aiOrg = $aiPerson?->organization;
                @endphp
                <div class="ws-convo-call">
                    <div class="ws-convo-callfor">
                        <span>{{ $aiPerson?->name ?? 'Unknown contact' }}@if($aiOrg) · {{ $aiOrg->name }}@endif</span>
                        @if($aiOrg)<a class="ws-link" href="{{ route('admin.workspace.leads.view', $aiOrg->id) }}#calls">Open file</a>@endif
                    </div>
                    @include('workspace::leads._call', ['call' => $item['call'], 'variant' => 'list'])
                </div>
            @elseif ($item['type'] === 'email')
                @php $organization = $record->person?->organization ?? $record->lead?->person?->organization; @endphp
                <a class="ws-convo-row" href="{{ route('admin.mail.view', ['route' => in_array('sent', (array) $record->folders, true) ? 'sent' : 'inbox', 'id' => $record->id]) }}">
                    <span class="ws-convo-icon is-email">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 15])</span>
                    <span class="ws-convo-who"><b>{{ $presenter::sender($record) }}</b><small>{{ $organization?->name ?? 'Email' }}</small></span>
                    <span class="ws-convo-what"><b>{{ $record->subject }}</b> <span class="ws-muted">{{ $presenter::excerpt($record->reply, 120) }}</span></span>
                    <span class="ws-convo-meta">@if (! $record->is_read)<span class="ws-tag is-info">Unread</span>@endif</span>
                    <span class="ws-convo-time">{{ $item['at']?->format('g:i A') }}</span>
                </a>
            @else
                @php
                    $inbound = in_array($record->direction, ['incoming', 'inbound'], true);
                    $remote = $inbound ? $record->from_number : $record->to_number;
                    $org = $organizations[$record->organization_id] ?? null;
                    $isPlaceholder = $org && str_starts_with($org->name, 'Inbound ');
                    $person = $org && ! $isPlaceholder ? ($people[$record->organization_id] ?? null) : null;
                    $isCall = $item['type'] === 'call';
                    $missed = $isCall && $inbound && in_array($record->status, ['missed', 'no-answer', 'busy', 'canceled', 'cancel'], true);
                    $voicemail = $missed && ! empty($record->data['recording_url']);
                    $seconds = (int) ($record->data['duration_seconds'] ?? 0);
                    $outcome = $isCall ? $outcomes::of($record) : null;
                    $summary = $record->data['analysis']['summary'] ?? null;
                    $icon = ! $isCall ? 'chat' : ($missed ? 'phone-missed' : 'phone');
                @endphp
                <details class="ws-convo-item">
                    <summary class="ws-convo-row">
                        <span class="ws-convo-icon is-{{ $voicemail ? 'voicemail' : ($missed ? 'missed' : ($isCall ? 'call' : 'text')) }}">@include('workspace::partials.icon', ['name' => $icon, 'size' => 15])</span>
                        <span class="ws-convo-who">
                            <b>{{ $person ?? ($org && ! $isPlaceholder ? $org->name : $presenter::phone($remote)) }}</b>
                            <small>{{ $org && ! $isPlaceholder ? ($person ? $org->name.' · ' : '').$presenter::phone($remote) : 'No contact' }}</small>
                        </span>
                        <span class="ws-convo-what">
                            <b>{{ $voicemail ? 'Voicemail' : ($missed ? 'Missed call' : ($inbound ? 'Inbound' : 'Outbound').' '.($isCall ? 'call' : 'text')) }}</b>
                            @if ($seconds)<span class="ws-muted"> · {{ gmdate($seconds >= 3600 ? 'G:i:s' : 'i:s', $seconds) }}</span>@endif
                            @if ($record->user)<span class="ws-muted"> · {{ $record->user->name }}</span>@endif
                            @if (is_string($summary))<span class="ws-convo-snippet">{{ \Illuminate\Support\Str::limit($summary, 150) }}</span>
                            @elseif (! $isCall && $record->body)<span class="ws-convo-snippet">{{ \Illuminate\Support\Str::limit($record->body, 150) }}</span>@endif
                        </span>
                        <span class="ws-convo-meta">
                            @if ($outcome && ($outcome['code'] ?? null))<span class="cb-chip ws-outcome-chip is-{{ $outcome['tone'] }}">{{ $outcome['label'] }}</span>@endif
                            @if (! empty($record->data['recording_url']))<span class="ws-muted" title="Recording">@include('workspace::partials.icon', ['name' => 'mic', 'size' => 13])</span>@endif
                        </span>
                        <span class="ws-convo-time">{{ $item['at']?->format('g:i A') }}</span>
                    </summary>
                    <div class="ws-convo-detail">
                        <div class="ws-convo-actions">
                            @if ($org)<a class="ws-btn is-sm" href="{{ route('admin.workspace.leads.view', $org->id) }}">@include('workspace::partials.icon', ['name' => 'user', 'size' => 13]) {{ $isPlaceholder ? 'Name this caller' : 'Open file' }}</a>@endif
                            @if ($remote && $canEdit)<button type="button" class="ws-btn is-sm is-primary" data-ws-phone-dial="{{ $record->organization_id }}" data-number="{{ $remote }}">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 13]) Call back</button>@endif
                        </div>
                        @include('workspace::leads._communication', ['message' => $record, 'phoneNames' => $phoneNames, 'canEdit' => $canEdit])
                    </div>
                </details>
            @endif
        @empty
            <div class="ws-empty">
                <p>{{ $channel === 'missed' ? 'No missed calls.' : ($channel === 'voicemail' ? 'No voicemails.' : 'No conversations yet. Calls and texts from the phone panel and the dialer show up here.') }}</p>
            </div>
        @endforelse

        @if ($next)
            <div style="text-align: center; padding: 18px;">
                <a class="ws-btn" href="{{ request()->fullUrlWithQuery(['before' => $next]) }}">Older conversations</a>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
@include('workspace::leads._call-scripts')
@endpush
