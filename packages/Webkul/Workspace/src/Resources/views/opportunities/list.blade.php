@extends('workspace::layouts.app')

@php
    $sortLink = function ($key) use ($sort, $direction) {
        $next = $sort === $key && $direction === 'desc' ? 'asc' : 'desc';

        return request()->fullUrlWithQuery(['sort' => $key, 'direction' => $next, 'page' => null]);
    };
    $sortIcon = fn ($key) => $sort === $key ? view('workspace::partials.icon', ['name' => $direction === 'asc' ? 'arrow-up' : 'arrow-down', 'size' => 12])->render() : '';
@endphp

@section('title', trans('workspace::app.opportunities.list-title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.opportunities.list-title')</h1>
            <div class="ws-page-actions">
@if(bouncer()->hasPermission('settings.automation.data_transfer.imports.create'))<a class="ws-btn is-sm" href="{{ route('admin.settings.data_transfer.imports.create') }}">Upload leads CSV</a>@endif

@if(bouncer()->hasPermission('workspace.edit'))<a class="ws-btn is-sm" href="{{ route('admin.workspace.parallel.index', ['pipeline'=>$pipeline->id]) }}">Parallel dialer</a>@endif
@if(bouncer()->hasPermission('workspace.settings'))<a class="ws-btn is-sm" href="{{ route('admin.workspace.pipelines.index', ['pipeline' => $pipeline->id]) }}">Manage pipelines</a><a class="ws-btn is-sm" href="{{ route('admin.workspace.pipelines.index') }}#new-pipeline">+ New pipeline</a>@endif
                <div class="ws-btn-group">
                    <a class="ws-btn is-sm" href="{{ route('admin.workspace.opportunities.index', \Illuminate\Support\Arr::except($filters, ['stage'])) }}">@include('workspace::partials.icon', ['name' => 'columns', 'size' => 14]) @lang('workspace::app.nav.pipeline')</a>
                    <a class="ws-btn is-sm is-active" href="{{ route('admin.workspace.opportunities.list', $filters) }}">@include('workspace::partials.icon', ['name' => 'list', 'size' => 14]) @lang('workspace::app.nav.list')</a>
                </div>
                @if (bouncer()->hasPermission('workspace.smart_views'))
                    <button type="button" class="ws-btn is-sm" data-ws-open="ws-save-view">@include('workspace::partials.icon', ['name' => 'pin', 'size' => 14]) @lang('workspace::app.leads.save-as')</button>
                @endif
            </div>
        </div>
    </div>

    @include('workspace::opportunities._filters', ['withStage' => true, 'keep' => array_filter(['sort' => request('sort'), 'direction' => request('direction')])])

    <div class="ws-summary">
        <div class="ws-summary-item"><span>@lang('workspace::app.opportunities.count')</span><strong>{{ number_format($summary['count']) }}</strong></div>
        <div class="ws-summary-item"><span>@lang('workspace::app.opportunities.total-value')</span><strong>{{ $presenter::money($summary['value']) }}</strong></div>
    </div>

    <div class="ws-page-body">
        <table class="ws-table">
            <thead>
                <tr>
                    <th style="padding-left: 24px;"><a href="{{ $sortLink('title') }}">@lang('workspace::app.opportunities.columns.opportunity') {!! $sortIcon('title') !!}</a></th>
                    <th>@lang('workspace::app.opportunities.columns.lead')</th>
                    <th>@lang('workspace::app.opportunities.columns.stage')</th>
                    <th class="is-num"><a href="{{ $sortLink('value') }}">@lang('workspace::app.opportunities.columns.value') {!! $sortIcon('value') !!}</a></th>
                    <th class="is-num">@lang('workspace::app.opportunities.columns.confidence')</th>
                    <th><a href="{{ $sortLink('close') }}">@lang('workspace::app.opportunities.columns.close') {!! $sortIcon('close') !!}</a></th>
                    <th>@lang('workspace::app.opportunities.columns.owner')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($leads as $lead)
                    @php $organization = $lead->person?->organization; @endphp
                    <tr>
                        <td style="padding-left: 24px;" class="ws-cell-truncate"><a class="ws-link" href="{{ route('admin.leads.view', $lead->id) }}">{{ $lead->title }}</a><br>@include('workspace::industries.badge', ['lead'=>$lead])</td>
                        <td class="ws-cell-truncate">
                            @if ($organization)
                                <a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}">{{ $organization->name }}</a>
                            @endif
                            <span class="ws-muted">{{ $organization ? '· ' : '' }}{{ $lead->person?->name }}</span>
                        </td>
                        <td><span class="ws-stage-label {{ $lead->stage?->code === 'won' ? 'is-won' : ($lead->stage?->code === 'lost' ? 'is-lost' : '') }}">{{ $lead->stage?->name }}</span></td>
                        <td class="is-num ws-strong">{{ $presenter::money($lead->lead_value) }}</td>
                        <td class="is-num ws-muted">{{ (int) ($lead->workspace_probability ?? $lead->stage?->probability) }}%</td>
                        <td class="ws-nowrap {{ $lead->expected_close_date && $lead->expected_close_date->isPast() && ! in_array($lead->stage?->code, ['won', 'lost']) ? 'ws-due is-overdue' : '' }}">{{ $lead->expected_close_date?->format('M j, Y') }}</td>
                        <td class="ws-nowrap">
                            @if ($lead->user)
                                <span class="ws-avatar is-sm" style="background: {{ $presenter::avatarColor($lead->user->name) }}">{{ $presenter::initials($lead->user->name) }}</span>
                                <span class="ws-muted">{{ $lead->user->name }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ws-empty"><p>@lang('workspace::app.opportunities.empty')</p></div></td></tr>
                @endforelse
            </tbody>
        </table>

        @include('workspace::partials.pagination', ['paginator' => $leads])
    </div>

    @include('workspace::partials.save-view', ['entity' => 'opportunities'])
@endsection
