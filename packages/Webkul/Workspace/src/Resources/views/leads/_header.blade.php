{{-- Profile header: who this is, where they stand, and one-click actions. --}}
@php
    $lastTouch = $timeline->first(fn ($entry) => $entry['kind'] !== 'activity' || $entry['record']->type !== 'system')['at'] ?? null;
    $nextTask = $tasks->first();
    $callCount = isset($calls) ? $calls->count() : $communications->where('kind', 'call')->count();
@endphp
<header class="ws-profile-head">
    <div class="ws-profile-id">
        @if ($canEdit)<button type="button" class="ws-avatar-edit" data-ws-open="ws-company-logo" title="Change logo" aria-label="Change company logo">@endif
        @include('workspace::partials.record-avatar', ['avatarType' => 'organization', 'avatarId' => $organization->id, 'avatarName' => $organization->name, 'avatarClass' => 'is-lg'])
        @if ($canEdit)<span class="ws-avatar-edit-badge">@include('workspace::partials.icon', ['name' => 'image', 'size' => 11])</span></button>@endif
        <div style="min-width: 0;">
            <div class="ws-profile-title">
                <h1 class="ws-record-name">{{ $organization->name }}</h1>
                @if ($canEdit)
                    <span class="ws-status-picker {{ $status ? '' : 'is-empty' }}" style="--dot: {{ $status?->color ?? '#cbd5e1' }}"><select data-ws-status-url="{{ route('admin.workspace.leads.status', $organization->id) }}" aria-label="@lang('workspace::app.common.status')">
                        <option value="" data-color="#cbd5e1">@lang('workspace::app.leads.no-status')</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->id }}" data-color="{{ $option->color }}" @selected($statusId == $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select></span>
                @elseif ($status)
                    <span class="ws-status" style="--dot: {{ $status->color }}">{{ $status->name }}</span>
                @endif
                @if ($openValue > 0)
                    <span class="ws-value-pill" title="Open pipeline">{{ $presenter::money($openValue, true) }}</span>
                @endif
            </div>
            <div class="ws-profile-meta">
                <a href="{{ route('admin.workspace.industries.show', $industry?->id ?? 'unclassified') }}">@include('workspace::partials.icon', ['name' => 'layers', 'size' => 12]) {{ $industry?->name ?? 'Unclassified' }}</a>
                <span>@include('workspace::partials.icon', ['name' => 'user', 'size' => 12]) {{ $organization->user?->name ?? trans('workspace::app.common.unassigned') }}</span>
                @if ($address)<span>@include('workspace::partials.icon', ['name' => 'pin', 'size' => 12]) {{ $address }}</span>@endif
                @foreach (array_slice($labels, 0, 4) as $label)<a class="ws-label" href="{{ route('admin.workspace.leads.index', ['tag' => $label]) }}">{{ $label }}</a>@endforeach
            </div>
        </div>
    </div>

    @if ($canEdit)
        <div class="ws-profile-actions">
            <button type="button" class="ws-btn is-primary is-sm" data-ws-open="ws-call">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 14]) Call</button>
            <button type="button" class="ws-btn is-sm" data-ws-compose="email">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14]) Email</button>
            <button type="button" class="ws-btn is-sm" data-ws-open="ws-sms">@include('workspace::partials.icon', ['name' => 'chat', 'size' => 14]) SMS</button>
            <button type="button" class="ws-btn is-sm" data-ws-compose="note">@include('workspace::partials.icon', ['name' => 'note', 'size' => 14]) Note</button>
            <button type="button" class="ws-btn is-sm" data-ws-compose="lunch">@include('workspace::partials.icon', ['name' => 'task', 'size' => 14]) Task</button>
            @include('workspace::partials.remind-me', ['remindTitle' => $organization->name, 'remindOrg' => $organization->id, 'remindPerson' => $organization->persons->first()?->id])
            <button type="button" class="ws-btn is-sm" data-ws-open="ws-book">@include('workspace::partials.icon', ['name' => 'calendar', 'size' => 14]) Book a meeting</button>
            <div class="ws-menu">
                <button type="button" class="ws-btn is-sm is-icon" data-ws-menu-toggle aria-label="More actions">@include('workspace::partials.icon', ['name' => 'more', 'size' => 15])</button>
                <div class="ws-menu-list" style="right: 0; left: auto;">
                    <a class="ws-menu-item" href="{{ route('admin.workspace.calendar.index', ['organization_id' => $organization->id]) }}" target="_top">Add meeting to CRM calendar</a>
                    <button type="button" class="ws-menu-item" data-ws-open="ws-new-ticket">Create ticket</button>
                    <button type="button" class="ws-menu-item" data-ws-open="ws-enroll">Add to workflow</button>
                    <button type="button" class="ws-menu-item" data-ws-open="ws-new-object">Add custom record</button>
                    @if (bouncer()->hasPermission('contacts.organizations.view'))
                        <a class="ws-menu-item" href="{{ route('admin.contacts.organizations.edit', $organization->id) }}" target="_top">@lang('workspace::app.leads.view.open-classic')</a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <div class="ws-profile-stats">
        <button type="button" data-ws-tab-go="emails"><b>{{ number_format($emailCount) }}</b><span>Emails</span></button>
        <button type="button" data-ws-tab-go="calls"><b>{{ number_format($callCount) }}</b><span>Calls</span></button>
        <button type="button" data-ws-tab-go="files"><b>{{ number_format($files->count()) }}</b><span>Files</span></button>
        <div><b>{{ $opportunities->filter(fn ($lead) => ! in_array($lead->stage?->code, ['won', 'lost']))->count() }}</b><span>Open deals</span></div>
        <div><b>{{ $lastTouch ? $lastTouch->diffForHumans(null, true) : '—' }}</b><span>Last touch</span></div>
        <div title="{{ $nextTask?->title }}"><b>{{ $nextTask ? $presenter::due($nextTask->schedule_from) : 'None' }}</b><span>Next task</span></div>
    </div>
</header>
@if ($canEdit)@include('workspace::leads._booking')@endif
