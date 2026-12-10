@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $canEdit = bouncer()->hasPermission('workspace.edit');
    $sortLink = function ($key) use ($sort, $direction) {
        $next = $sort === $key && $direction === 'asc' ? 'desc' : 'asc';

        return request()->fullUrlWithQuery(['sort' => $key, 'direction' => $next, 'page' => null]);
    };
    $sortIcon = fn ($key) => $sort === $key ? view('workspace::partials.icon', ['name' => $direction === 'asc' ? 'arrow-up' : 'arrow-down', 'size' => 12])->render() : '';
    $selectedStatuses = array_map('strval', (array) ($filters['status'] ?? []));
@endphp

@section('title', $smartView?->name ?? trans('workspace::app.leads.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">{{ $smartView?->name ?? trans('workspace::app.leads.title') }}</h1>
            <div class="ws-page-actions">
                @if (bouncer()->hasPermission('workspace.smart_views'))
                    <button type="button" class="ws-btn is-sm" data-ws-open="ws-save-view">@include('workspace::partials.icon', ['name' => 'pin', 'size' => 14]) @lang('workspace::app.leads.save-as')</button>
                @endif
                @if ($canEdit)
                    <button type="button" class="ws-btn is-primary is-sm" data-ws-open="ws-new-lead">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) @lang('workspace::app.nav.new-lead')</button>
                @endif
            </div>
        </div>
    </div>

    <form method="GET" class="ws-toolbar" data-ws-autosubmit>
        <select class="ws-select" name="industry" aria-label="Industry"><option value="">All industries</option><option value="unclassified" @selected(request('industry')==='unclassified')>Unclassified</option>@foreach($industries as $item)<option value="{{ $item->id }}" @selected(request('industry')==$item->id)>{{ $item->name }}</option>@endforeach</select>
        @if (request('view'))<input type="hidden" name="view" value="{{ request('view') }}">@endif
        @if (request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="direction" value="{{ $direction }}">@endif

        <select class="ws-select" name="tag" aria-label="Filter by tag"><option value="">All tags</option>@foreach($labelOptions as $label)<option value="{{ $label }}" @selected(($filters['tag']??'')===$label)>{{ $label }}</option>@endforeach</select>
        <div class="ws-search-inline">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 14])
            <input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="@lang('workspace::app.common.search')">
        </div>

        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'filter', 'size' => 14])
            <span class="ws-muted">@lang('workspace::app.common.status'):</span>
            <select name="status">
                <option value="">@lang('workspace::app.leads.any-status')</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->id }}" @selected(in_array((string) $status->id, $selectedStatuses))>{{ $status->name }}</option>
                @endforeach
                <option value="none" @selected(in_array('none', $selectedStatuses))>@lang('workspace::app.leads.no-status')</option>
            </select>
        </label>

        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'users', 'size' => 14])
            <select name="owner">
                <option value="">@lang('workspace::app.common.all-users')</option>
                <option value="me" @selected(($filters['owner'] ?? '') === 'me')>@lang('workspace::app.common.me')</option>
            </select>
        </label>

        @if (! $canEdit)
            <span class="ws-muted">@lang('workspace::app.leads.count', ['count' => number_format($organizations->total())])</span>
        @endif

        @if (array_filter($filters))
            <a class="ws-btn is-ghost is-sm" href="{{ route('admin.workspace.leads.index') }}">@lang('workspace::app.common.clear')</a>
        @endif
    </form>

    <div class="ws-page-body">
        @if ($canEdit)
            <div class="ws-select-bar" data-ws-select-bar style="border-top: 1px solid var(--ws-border);">
                <span data-ws-selected-label data-default="{{ trans('workspace::app.leads.count', ['count' => number_format($organizations->total())]) }}">@lang('workspace::app.leads.count', ['count' => number_format($organizations->total())])</span>
                <div class="ws-bulk">
                    <div class="ws-menu">
                        <button type="button" class="ws-btn is-sm" data-ws-menu-toggle>@lang('workspace::app.leads.change-status') @include('workspace::partials.icon', ['name' => 'chevron-down', 'size' => 14])</button>
                        <div class="ws-menu-list" style="left: 0; right: auto;">
                            @foreach ($statuses as $status)
                                <button type="button" class="ws-menu-item" data-ws-bulk-status="{{ $status->id }}" data-ws-url="{{ route('admin.workspace.leads.mass_status') }}">
                                    <span class="ws-status" style="--dot: {{ $status->color }}; border: 0; background: none; padding: 0;">{{ $status->name }}</span>
                                </button>
                            @endforeach
                            <div class="ws-menu-sep"></div>
                            <button type="button" class="ws-menu-item ws-muted" data-ws-bulk-status="" data-ws-url="{{ route('admin.workspace.leads.mass_status') }}">@lang('workspace::app.leads.no-status')</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <table class="ws-table">
            <thead>
                <tr>
                    @if ($canEdit)
                        <th class="is-check"><input type="checkbox" class="ws-checkbox" data-ws-select-all aria-label="@lang('workspace::app.common.select-all')"></th>
                    @endif
                    <th @if (! $canEdit) style="padding-left: 24px;" @endif><a href="{{ $sortLink('name') }}">@lang('workspace::app.leads.columns.name') {!! $sortIcon('name') !!}</a></th>
                    <th style="width: 44px;"></th>
                    <th>@lang('workspace::app.leads.columns.contacts')</th>
                    <th>@lang('workspace::app.leads.columns.status')</th>
                    <th class="is-num">@lang('workspace::app.leads.columns.opportunities')</th>
                    <th><a href="{{ $sortLink('updated') }}">@lang('workspace::app.leads.columns.last-activity') {!! $sortIcon('updated') !!}</a></th>
                    <th>@lang('workspace::app.leads.columns.owner')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($organizations as $organization)
                    @php
                        $statusId = $statusMap[$organization->id] ?? null;
                        $status = $statusId ? ($statuses[$statusId] ?? null) : null;
                        $stats = $pipelineStats[$organization->id] ?? null;
                        $firstPerson = $organization->persons->first();
                        $phone = $presenter::first($firstPerson?->contact_numbers);
                        $email = $presenter::first($firstPerson?->emails);
                        $last = $lastActivity[$organization->id] ?? null;
                    @endphp
                    <tr>
                        @if ($canEdit)
                            <td class="is-check"><input type="checkbox" class="ws-checkbox" data-ws-check value="{{ $organization->id }}"></td>
                        @endif
                        <td class="ws-cell-truncate" @if (! $canEdit) style="padding-left: 24px;" @endif>
                            <span class="ws-avatar is-sm" style="background: {{ $presenter::avatarColor($organization->name) }}; margin-right: 8px;">{{ $presenter::initials($organization->name) }}</span><a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}">{{ $organization->name }}</a><br><a class="ws-muted" href="{{ route('admin.workspace.industries.show', $industryMap->get($organization->id)?->id ?? 'unclassified') }}">{{ $industryMap->get($organization->id)?->name ?? 'Unclassified' }}</a>
                        </td>
                        <td class="ws-nowrap">
                            @if ($phone)<a href="tel:{{ $phone }}" class="ws-btn is-ghost is-sm is-icon" title="{{ $phone }}">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 14])</a>@endif
                            @if ($email)<a href="mailto:{{ $email }}" class="ws-btn is-ghost is-sm is-icon" title="{{ $email }}">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14])</a>@endif
                        </td>
                        <td class="ws-cell-truncate">
                            {{ $firstPerson?->name }}
                            @if ($organization->persons->count() > 1)<span class="ws-muted">+{{ $organization->persons->count() - 1 }}</span>@endif
                        </td>
                        <td>
                            @if ($canEdit)
                                <span class="ws-status-picker {{ $status ? '' : 'is-empty' }}" style="--dot: {{ $status?->color ?? '#cbd5e1' }}"><select data-ws-status-url="{{ route('admin.workspace.leads.status', $organization->id) }}" aria-label="@lang('workspace::app.common.status')">
                                    <option value="" data-color="#cbd5e1">@lang('workspace::app.common.none')</option>
                                    @foreach ($statuses as $option)
                                        <option value="{{ $option->id }}" data-color="{{ $option->color }}" @selected($statusId == $option->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select></span>
                            @elseif ($status)
                                <span class="ws-status" style="--dot: {{ $status->color }}">{{ $status->name }}</span>
                            @endif
                        </td>
                        <td class="is-num">
                            @if ($stats)
                                <span class="ws-strong">{{ $presenter::money($stats->open_value, true) }}</span>
                                <span class="ws-muted">· {{ $stats->open_count }}</span>
                            @else
                                <span class="ws-faint">—</span>
                            @endif
                        </td>
                        <td class="ws-muted ws-nowrap">{{ $last ? \Carbon\Carbon::parse($last)->diffForHumans() : trans('workspace::app.common.never') }}</td>
                        <td class="ws-nowrap ws-muted">{{ $organization->user?->name ?? trans('workspace::app.common.unassigned') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ws-empty"><p>@lang('workspace::app.leads.empty')</p></div></td></tr>
                @endforelse
            </tbody>
        </table>

        @include('workspace::partials.pagination', ['paginator' => $organizations])
    </div>

    @include('workspace::partials.save-view', ['entity' => 'leads'])
@endsection
