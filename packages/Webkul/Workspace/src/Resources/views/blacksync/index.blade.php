@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $bandTotal = $counts->sum();
@endphp

@section('title', trans('workspace::app.blacksync.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.blacksync.title')</h1>
            <div class="ws-page-actions">
                @if (bouncer()->hasPermission('workspace.edit'))
                    <button type="button" class="ws-btn is-ai is-sm" data-ws-post="{{ route('admin.workspace.blacksync.scan') }}">
                        @include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 14]) @lang('workspace::app.blacksync.scan')
                    </button>
                @endif
            </div>
        </div>
        <p class="ws-muted" style="margin: 6px 0 0; max-width: 760px;">@lang('workspace::app.blacksync.subtitle')</p>
        @unless ($aiReady)
            <p class="ws-faint" style="margin: 6px 0 0; font-size: 12px;">@lang('workspace::app.blacksync.ai-off')</p>
        @endunless
    </div>

    <nav class="ws-tabs">
        <a href="{{ request()->fullUrlWithQuery(['fit' => null, 'page' => null]) }}" class="ws-tab {{ $band ? '' : 'is-active' }}">@lang('workspace::app.blacksync.bands.all') <span class="ws-tab-count">{{ $bandTotal }}</span></a>
        @foreach (['hot', 'warm', 'cold', 'none', 'pending'] as $key)
            <a href="{{ request()->fullUrlWithQuery(['fit' => $key, 'page' => null]) }}" class="ws-tab {{ $band === $key ? 'is-active' : '' }}">@lang('workspace::app.blacksync.bands.'.$key) <span class="ws-tab-count">{{ $counts[$key] ?? 0 }}</span></a>
        @endforeach
    </nav>

    <form method="GET" class="ws-toolbar" data-ws-autosubmit>
        @if ($band)<input type="hidden" name="fit" value="{{ $band }}">@endif
        <div class="ws-search-inline">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 14])
            <input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="@lang('workspace::app.common.search')">
        </div>
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'users', 'size' => 14])
            <select name="owner">
                <option value="">@lang('workspace::app.common.all-users')</option>
                <option value="me" @selected(($filters['owner'] ?? '') === 'me')>@lang('workspace::app.common.me')</option>
            </select>
        </label>
    </form>

    <div class="ws-page-body" style="border-top: 1px solid var(--ws-border);">
        <table class="ws-table ws-fit-table">
            <thead>
                <tr>
                    <th style="width: 84px;">@lang('workspace::app.blacksync.score')</th>
                    <th>@lang('workspace::app.blacksync.company')</th>
                    <th>@lang('workspace::app.blacksync.angle')</th>
                    <th>@lang('workspace::app.blacksync.stack')</th>
                    <th>@lang('workspace::app.blacksync.owner')</th>
                    <th>@lang('workspace::app.blacksync.analyzed-at')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($organizations as $organization)
                    @php
                        $analysis = is_string($organization->fit_analysis) ? json_decode($organization->fit_analysis, true) : ($organization->fit_analysis ?? []);
                        $signals = is_string($organization->fit_signals) ? json_decode($organization->fit_signals, true) : ($organization->fit_signals ?? []);
                        $useCases = collect($analysis['use_cases'] ?? [])->pluck('title');
                    @endphp
                    <tr>
                        <td>
                            @if ($organization->fit_score !== null)
                                <span class="ws-fit-score is-{{ $organization->fit_band }}">{{ $organization->fit_score }}</span>
                            @else
                                <span class="ws-faint">—</span>
                            @endif
                        </td>
                        <td>
                            <a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}"><strong>{{ $organization->name }}</strong></a>
                            @if ($organization->fit_website)<div class="ws-faint" style="font-size: 12px;">{{ $organization->fit_website }}</div>@endif
                        </td>
                        <td style="max-width: 420px;">
                            @if ($useCases->isNotEmpty())
                                <div>{{ $useCases->take(3)->implode(' · ') }}</div>
                            @endif
                            @if (! empty($analysis['first_step']))
                                <div class="ws-faint" style="font-size: 12px;">{{ \Illuminate\Support\Str::limit($analysis['first_step'], 140) }}</div>
                            @endif
                            @if ($organization->fit_score === null && bouncer()->hasPermission('workspace.edit'))
                                <button type="button" class="ws-btn is-ghost is-sm" data-ws-post="{{ route('admin.workspace.blacksync.analyze', $organization->id) }}">@lang('workspace::app.blacksync.analyze')</button>
                            @endif
                        </td>
                        <td class="ws-muted" style="font-size: 12.5px;">{{ collect($signals['tools'] ?? [])->pluck('label')->take(3)->implode(', ') ?: '—' }}</td>
                        <td class="ws-muted">{{ $organization->user?->name ?? '—' }}</td>
                        <td class="ws-muted">{{ $organization->fit_analyzed_at ? $presenter::ago(\Illuminate\Support\Carbon::parse($organization->fit_analyzed_at)) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="ws-muted" style="text-align: center; padding: 32px;">@lang('workspace::app.blacksync.empty')</td></tr>
                @endforelse
            </tbody>
        </table>

        @include('workspace::partials.pagination', ['paginator' => $organizations])
    </div>
@endsection
