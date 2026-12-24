@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $typeIcons = ['call' => 'phone', 'meeting' => 'calendar', 'lunch' => 'task', 'note' => 'note', 'email' => 'mail'];
    $badge = fn ($count) => $count > 99 ? '99+' : $count;
    $canEdit = bouncer()->hasPermission('workspace.edit');
    $query = fn (array $merge) => array_filter(array_merge(['bucket' => $bucket, 'tab' => $tab, 'owner' => $owner, 'due' => $due], $merge), fn ($value) => $value !== null && $value !== '');
@endphp

@section('title', trans('workspace::app.inbox.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.inbox.title')</h1>

            <div class="ws-menu">
                <button type="button" class="ws-btn is-sm" data-ws-menu-toggle>
                    @lang('workspace::app.inbox.'.$bucket)
                    @include('workspace::partials.icon', ['name' => 'chevron-down', 'size' => 14])
                </button>
                <div class="ws-menu-list" style="left: 0; right: auto;">
                    @foreach (['current', 'future', 'done'] as $option)
                        <a href="{{ route('admin.workspace.inbox.index', $query(['bucket' => $option, 'due' => null])) }}" class="ws-menu-item">
                            @include('workspace::partials.icon', ['name' => $option === 'done' ? 'check-circle' : ($option === 'future' ? 'clock' : 'inbox')])
                            @lang('workspace::app.inbox.'.$option)
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="ws-page-actions">
                @if ($canEdit)
                    <button type="button" class="ws-btn is-primary" data-ws-open="ws-quick-followup">
                        @include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) @lang('workspace::app.focus.new')
                    </button>
                @endif
                <form method="GET" data-ws-autosubmit>
                    <input type="hidden" name="bucket" value="{{ $bucket }}">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="hidden" name="due" value="{{ $due }}">
                    <label class="ws-filter-chip">
                        <span class="ws-avatar is-sm is-outline">{{ $presenter::initials(auth()->guard('user')->user()->name) }}</span>
                        <select name="owner">
                            <option value="me" @selected($owner === 'me')>{{ auth()->guard('user')->user()->name }}</option>
                            <option value="all" @selected($owner === 'all')>@lang('workspace::app.common.all-users')</option>
                        </select>
                    </label>
                </form>
            </div>
        </div>
    </div>

    <nav class="ws-focus" aria-label="@lang('workspace::app.focus.title')">
        @foreach ($summary as $key => $count)
            <a class="ws-focus-card {{ ($key === 'future' ? $bucket === 'future' : $bucket === 'current' && $due === $key) && $tab === 'primary' ? 'is-active' : '' }} {{ $key === 'overdue' && $count ? 'is-urgent' : '' }}"
               href="{{ route('admin.workspace.inbox.index', $query(['tab' => 'primary', 'bucket' => $key === 'future' ? 'future' : 'current', 'due' => $key === 'future' ? null : $key])) }}">
                <span>@lang('workspace::app.focus.'.$key)</span>
                <strong>{{ number_format($count) }}</strong>
            </a>
        @endforeach
    </nav>
    @if ($bucket === 'current' && $due && $tab !== 'emails')
        <div class="ws-focus-filter">
            <span>@lang('workspace::app.focus.'.$due)</span>
            <a class="ws-link" href="{{ route('admin.workspace.inbox.index', $query(['due' => null])) }}">@lang('workspace::app.focus.all')</a>
        </div>
    @endif

    <nav class="ws-tabs">
        <a href="{{ route('admin.workspace.inbox.index', $query(['tab' => 'primary'])) }}" class="ws-tab {{ $tab === 'primary' ? 'is-active' : '' }}">
            @include('workspace::partials.icon', ['name' => 'inbox', 'size' => 15]) @lang('workspace::app.inbox.tabs.primary')
            <span class="ws-tab-count">{{ $badge($counts['primary']) }}</span>
        </a>
        <a href="{{ route('admin.workspace.inbox.index', $query(['tab' => 'emails'])) }}" class="ws-tab {{ $tab === 'emails' ? 'is-active' : '' }}">
            @include('workspace::partials.icon', ['name' => 'mail', 'size' => 15]) @lang('workspace::app.inbox.tabs.emails')
            <span class="ws-tab-count">{{ $badge($counts['emails']) }}</span>
        </a>
        <a href="{{ route('admin.workspace.inbox.index', $query(['tab' => 'calls'])) }}" class="ws-tab {{ $tab === 'calls' ? 'is-active' : '' }}">
            @include('workspace::partials.icon', ['name' => 'phone', 'size' => 15]) @lang('workspace::app.inbox.tabs.calls')
            <span class="ws-tab-count">{{ $badge($counts['calls']) }}</span>
        </a>
        <a href="{{ route('admin.workspace.inbox.index', $query(['tab' => 'meetings'])) }}" class="ws-tab {{ $tab === 'meetings' ? 'is-active' : '' }}">
            @include('workspace::partials.icon', ['name' => 'calendar', 'size' => 15]) @lang('workspace::app.inbox.tabs.meetings')
            <span class="ws-tab-count">{{ $badge($counts['meetings']) }}</span>
        </a>
        <a href="{{ route('admin.workspace.inbox.index', $query(['tab' => 'tasks'])) }}" class="ws-tab {{ $tab === 'tasks' ? 'is-active' : '' }}">
            @include('workspace::partials.icon', ['name' => 'task', 'size' => 15]) @lang('workspace::app.inbox.tabs.tasks')
            <span class="ws-tab-count">{{ $badge($counts['tasks']) }}</span>
        </a>
    </nav>

    <div class="ws-page-body">
        <div class="ws-select-bar" data-ws-select-bar>
            <input type="checkbox" class="ws-checkbox" data-ws-select-all aria-label="@lang('workspace::app.common.select-all')">
            <span data-ws-selected-label data-default="@lang('workspace::app.common.select-all')">@lang('workspace::app.common.select-all')</span>
            @if ($canEdit)
                <button type="button" class="ws-btn is-sm" data-ws-bulk-complete hidden>
                    @lang($tab === 'emails' ? 'workspace::app.focus.bulk-read' : ($bucket === 'done' ? 'workspace::app.focus.bulk-reopen' : 'workspace::app.focus.bulk-done'))
                </button>
            @endif
            <span class="ws-spacer" style="flex: 1;"></span>
            <span class="ws-faint ws-hide-sm" style="font-size: 12px;">j / k · e · Enter</span>
        </div>

        @php $hasRows = $tab === 'emails' ? $emails->count() : $items->count(); @endphp

        @if ($tab === 'emails')
            @foreach ($emails as $email)
                @php
                    $organization = \Webkul\Workspace\Http\Controllers\InboxController::organizationOf($email);
                    $statusId = $organization ? ($statusMap[$organization->id] ?? null) : null;
                    $status = $statusId ? ($statuses[$statusId] ?? null) : null;
                    $from = $presenter::sender($email);
                    $openUrl = route('admin.mail.view', ['route' => 'inbox', 'id' => $email->id]);
                @endphp
                <div class="ws-row" data-ws-item>
                    <input type="checkbox" class="ws-checkbox" data-ws-check value="{{ $email->id }}">
                    <span class="ws-type-icon is-email">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14])</span>
                    <div class="ws-row-who">
                        @if ($organization)
                            <a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}">{{ $organization->name }}</a><span class="ws-muted">, {{ $from }}</span>
                        @else
                            <span class="ws-strong">{{ $from }}</span>
                        @endif
                    </div>
                    <div class="ws-row-what">
                        <span class="ws-tag">@lang('workspace::app.types.email')</span>
                        <a class="ws-title" href="{{ $openUrl }}" data-ws-primary-link>{{ $email->subject }}</a>
                        <span class="ws-snippet">{{ $presenter::excerpt($email->reply, 120) }}</span>
                    </div>
                    <span class="ws-hide-sm">@if ($email->lead && $email->lead->lead_value)<span class="ws-value-pill">{{ $presenter::money($email->lead->lead_value, true) }}</span>@endif</span>
                    <span class="ws-hide-sm">
                        @if ($status)
                            <span class="ws-status" style="--dot: {{ $status->color }}">{{ $status->name }}</span>
                        @elseif (! $organization)
                            <span class="ws-tag ws-muted">@lang('workspace::app.inbox.no-lead')</span>
                        @endif
                    </span>
                    <span class="ws-row-date ws-due">{{ $presenter::due($email->created_at) }}</span>

                    @if ($canEdit)
                        <div class="ws-row-actions">
                            <button type="button" class="ws-btn is-sm" data-ws-done="{{ route('admin.workspace.conversations.read', $email->id) }}">
                                @include('workspace::partials.icon', ['name' => 'check', 'size' => 14]) @lang('workspace::app.inbox.mark-read')
                            </button>
                            <a href="{{ $openUrl }}" class="ws-btn is-sm is-icon" title="@lang('workspace::app.common.open')">@include('workspace::partials.icon', ['name' => 'external', 'size' => 14])</a>
                        </div>
                    @endif
                </div>
            @endforeach
        @else
            @foreach ($items as $activity)
                @php
                    $organization = \Webkul\Workspace\Http\Controllers\InboxController::organizationOf($activity);
                    $statusId = $organization ? ($statusMap[$organization->id] ?? null) : null;
                    $status = $statusId ? ($statuses[$statusId] ?? null) : null;
                    $person = $activity->persons->first() ?? $activity->leads->first()?->person;
                    $lead = $activity->leads->first();
                    $due = $activity->schedule_from;
                    $dueClass = $activity->is_done ? '' : ($due && $due->isPast() && ! $due->isToday() ? 'is-overdue' : ($due && $due->isToday() ? 'is-today' : ''));
                    $openUrl = $organization
                        ? route('admin.workspace.leads.view', $organization->id)
                        : ($lead ? route('admin.leads.view', $lead->id) : route('admin.activities.edit', $activity->id));
                @endphp
                <div class="ws-row" data-ws-item>
                    <input type="checkbox" class="ws-checkbox" data-ws-check value="{{ $activity->id }}">
                    <span class="ws-type-icon is-{{ $activity->is_done ? 'done' : $activity->type }}">
                        @include('workspace::partials.icon', ['name' => $activity->is_done ? 'check' : ($typeIcons[$activity->type] ?? 'task'), 'size' => 14])
                    </span>
                    <div class="ws-row-who">
                        @if ($organization)
                            <a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}">{{ $organization->name }}</a>@if ($person)<span class="ws-muted">, {{ $person->name }}</span>@endif
                        @elseif ($person)
                            <a class="ws-link" href="{{ route('admin.contacts.persons.view', $person->id) }}">{{ $person->name }}</a>
                        @elseif ($lead)
                            <a class="ws-link" href="{{ route('admin.leads.view', $lead->id) }}">{{ $lead->title }}</a>
                        @else
                            <span class="ws-muted">{{ $activity->user?->name }}</span>
                        @endif
                    </div>
                    <div class="ws-row-what">
                        <span class="ws-tag">@lang('workspace::app.types.'.$activity->type)</span>
                        <a class="ws-title" href="{{ $openUrl }}" data-ws-primary-link>{{ $activity->title }}</a>
                        <span class="ws-snippet">{{ $presenter::excerpt($activity->comment, 120) }}</span>
                    </div>
                    <span class="ws-hide-sm">@if ($lead && $lead->lead_value)<span class="ws-value-pill">{{ $presenter::money($lead->lead_value, true) }}</span>@endif</span>
                    <span class="ws-hide-sm">
                        @if ($status)
                            <span class="ws-status" style="--dot: {{ $status->color }}">{{ $status->name }}</span>
                        @elseif (! $organization)
                            <span class="ws-tag ws-muted">@lang('workspace::app.inbox.no-lead')</span>
                        @endif
                    </span>
                    <span class="ws-row-date ws-due {{ $dueClass }}">{{ $presenter::due($due) }}</span>

                    @if ($canEdit)
                        <div class="ws-row-actions">
                            @if ($activity->is_done)
                                <button type="button" class="ws-btn is-sm" data-ws-done="{{ route('admin.workspace.activities.complete', $activity->id) }}" data-ws-body='{"is_done":0}'>
                                    @include('workspace::partials.icon', ['name' => 'inbox', 'size' => 14]) @lang('workspace::app.inbox.reopen')
                                </button>
                            @else
                                <button type="button" class="ws-btn is-sm" data-ws-done="{{ route('admin.workspace.activities.complete', $activity->id) }}" title="e">
                                    @include('workspace::partials.icon', ['name' => 'check', 'size' => 14]) @lang('workspace::app.inbox.mark-done')
                                </button>
                                <div class="ws-menu">
                                    <button type="button" class="ws-btn is-sm" data-ws-menu-toggle>
                                        @include('workspace::partials.icon', ['name' => 'clock', 'size' => 14]) @lang('workspace::app.inbox.snooze')
                                    </button>
                                    <div class="ws-menu-list">
                                        @foreach (trans('workspace::app.inbox.snooze-options') as $key => $label)
                                            <button type="button" class="ws-menu-item" data-ws-snooze="{{ $key }}" data-ws-url="{{ route('admin.workspace.activities.snooze', $activity->id) }}">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        @endif

        <div class="ws-empty" id="ws-inbox-empty" @if ($hasRows) hidden @endif>
            <div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'check-circle', 'size' => 26])</div>
            <h3>@lang('workspace::app.inbox.empty-title')</h3>
            <p>@lang('workspace::app.inbox.empty')</p>
        </div>

        @include('workspace::partials.pagination', ['paginator' => $tab === 'emails' ? $emails : $items])
    </div>
@endsection

@if ($canEdit)
    @push('scripts')
    <div class="ws-modal-backdrop" id="ws-quick-followup" hidden>
        <form class="ws-modal" method="POST" action="{{ route('admin.workspace.activities.store') }}" data-ws-ajax role="dialog" aria-modal="true" aria-labelledby="ws-followup-heading">
            @csrf
            <div class="ws-modal-head">
                <h2 id="ws-followup-heading">@lang('workspace::app.focus.new')</h2>
                <button type="button" class="ws-btn is-icon" data-ws-close aria-label="@lang('workspace::app.common.cancel')">@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-field">
                    <label for="ws-followup-title">@lang('workspace::app.focus.title-label')</label>
                    <input id="ws-followup-title" class="ws-input" name="title" required maxlength="255" autofocus>
                </div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label for="ws-followup-type">@lang('workspace::app.focus.type')</label>
                        <select id="ws-followup-type" class="ws-select" name="type">
                            @foreach (['lunch', 'call', 'meeting'] as $type)
                                <option value="{{ $type }}">@lang('workspace::app.types.'.$type)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ws-field">
                        <label for="ws-followup-due">@lang('workspace::app.focus.due')</label>
                        <input id="ws-followup-due" class="ws-input" name="schedule_from" type="datetime-local" required value="{{ now()->addHour()->format('Y-m-d\TH:i') }}">
                    </div>
                </div>
                @php
                    $wsBoards = app(\Webkul\Workspace\Repositories\TaskPipelineRepository::class)->options();
                    $wsBoardDefault = app(\Webkul\Workspace\Repositories\TaskPipelineRepository::class)->forRole('sales', $wsBoards);
                @endphp
                <div class="ws-field" data-ws-followup-board>
                    <label for="ws-followup-board">Board <span class="ws-faint">(for tasks)</span></label>
                    <select id="ws-followup-board" class="ws-select" name="pipeline_id">
                        @foreach ($wsBoards as $wsBoard)
                            <option value="{{ $wsBoard->id }}" @selected($wsBoard->id === $wsBoardDefault)>{{ $wsBoard->name }}</option>
                        @endforeach
                        <option value="" @selected(! $wsBoardDefault)>General</option>
                    </select>
                </div>
                <div class="ws-field">
                    <label for="ws-followup-notes">@lang('workspace::app.focus.notes')</label>
                    <textarea id="ws-followup-notes" class="ws-textarea" name="comment" rows="3" maxlength="65000"></textarea>
                </div>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn" data-ws-close>@lang('workspace::app.common.cancel')</button>
                <button type="submit" class="ws-btn is-primary">@lang('workspace::app.focus.create')</button>
            </div>
        </form>
    </div>
    @endpush
@endif
