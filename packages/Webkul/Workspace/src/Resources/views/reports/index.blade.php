@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $delta = function ($now, $before) {
        if ($now === null || $before === null || (float) $before == 0.0) {
            return null;
        }

        return round((($now - $before) / abs($before)) * 100);
    };
    $kpis = [
        ['label' => trans('workspace::app.reports.won-value'), 'value' => $presenter::money($current['won_value'], true), 'delta' => $delta($current['won_value'], $previous['won_value'])],
        ['label' => trans('workspace::app.reports.won-deals'), 'value' => number_format($current['won_count']), 'delta' => $delta($current['won_count'], $previous['won_count'])],
        ['label' => trans('workspace::app.reports.win-rate'), 'value' => $current['win_rate'] === null ? '—' : $current['win_rate'].'%', 'delta' => $delta($current['win_rate'], $previous['win_rate'])],
        ['label' => trans('workspace::app.reports.avg-deal'), 'value' => $presenter::money($current['avg_deal'], true), 'delta' => null],
        ['label' => trans('workspace::app.reports.new-opportunities'), 'value' => number_format($current['created']), 'delta' => $delta($current['created'], $previous['created'])],
    ];
    $funnelMax = max(1, $funnel->max('value') ?: 0);
    $monthMax = max(1, $wonByMonth->max('value') ?: 0);
    $activityMax = max(1, $activityByType ? max($activityByType) : 0);
    $statusTotal = array_sum($statusMix);
@endphp

@section('title', trans('workspace::app.reports.title'))

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">@lang('workspace::app.reports.title')</h1>
            <form method="GET" class="ws-page-actions" data-ws-autosubmit>
                @if ($pipeline)
                    <label class="ws-filter-chip">
                        @include('workspace::partials.icon', ['name' => 'trophy', 'size' => 14])
                        <select name="pipeline">
                            @foreach ($pipelines as $option)
                                <option value="{{ $option->id }}" @selected($option->id === $pipeline->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div class="ws-btn-group">
                    @foreach ([7, 30, 90, 365] as $option)
                        <a class="ws-btn is-sm {{ $days === $option ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['days' => $option]) }}">{{ $option === 365 ? '12M' : $option.'D' }}</a>
                    @endforeach
                </div>
            </form>
        </div>
        <p class="ws-muted" style="margin: 4px 0 0;">@lang('workspace::app.reports.range', ['days' => $days])</p>
    </div>

    <div class="ws-page-body is-padded">
        <div class="ws-kpis">
            @foreach ($kpis as $kpi)
                <div class="ws-kpi">
                    <div class="ws-kpi-label">{{ $kpi['label'] }}</div>
                    <div class="ws-kpi-value">{{ $kpi['value'] }}</div>
                    @if ($kpi['delta'] !== null)
                        <div class="ws-kpi-delta {{ $kpi['delta'] >= 0 ? 'is-up' : 'is-down' }}">
                            @include('workspace::partials.icon', ['name' => $kpi['delta'] >= 0 ? 'arrow-up' : 'arrow-down', 'size' => 12])
                            {{ abs($kpi['delta']) }}% <span class="ws-faint" style="font-weight: 400;">@lang('workspace::app.reports.vs-previous')</span>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="ws-grid-2">
            <section class="ws-chart-card">
                <h3>@lang('workspace::app.reports.funnel')</h3>
                @forelse ($funnel as $row)
                    <div class="ws-hbar">
                        <span class="ws-hbar-label" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                        <div class="ws-hbar-track"><div class="ws-hbar-fill" style="width: {{ $row['value'] / $funnelMax * 100 }}%; {{ $row['code'] === 'won' ? 'background: var(--ws-success);' : ($row['code'] === 'lost' ? 'background: var(--ws-danger);' : '') }}"></div></div>
                        <span class="ws-hbar-value">{{ $presenter::money($row['value'], true) }} <span class="ws-faint" style="font-weight: 400;">· {{ $row['count'] }}</span></span>
                    </div>
                @empty
                    <p class="ws-muted">@lang('workspace::app.reports.no-data')</p>
                @endforelse
            </section>

            <section class="ws-chart-card">
                <h3>@lang('workspace::app.reports.won-by-month')</h3>
                <div class="ws-columns-chart">
                    @foreach ($wonByMonth as $month)
                        <div class="ws-colbar">
                            <strong>{{ $month['value'] > 0 ? $presenter::money($month['value'], true) : '' }}</strong>
                            <div class="ws-colbar-fill" style="height: {{ $month['value'] / $monthMax * 140 }}px; background: var(--ws-success);"></div>
                            <span>{{ $month['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="ws-chart-card">
                <h3>@lang('workspace::app.reports.activity-mix')</h3>
                @forelse ($activityByType as $type => $total)
                    <div class="ws-hbar">
                        <span class="ws-hbar-label">@lang('workspace::app.types.'.$type)</span>
                        <div class="ws-hbar-track"><div class="ws-hbar-fill" style="width: {{ $total / $activityMax * 100 }}%; background: #7c3aed;"></div></div>
                        <span class="ws-hbar-value">{{ number_format($total) }}</span>
                    </div>
                @empty
                    <p class="ws-muted">@lang('workspace::app.reports.no-data')</p>
                @endforelse
            </section>

            <section class="ws-chart-card">
                <h3>@lang('workspace::app.reports.status-mix')</h3>
                @if ($statusTotal)
                    <div class="ws-stack">
                        @foreach ($statuses as $status)
                            @if (! empty($statusMix[$status->id]))
                                <div style="width: {{ $statusMix[$status->id] / $statusTotal * 100 }}%; background: {{ $status->color }};" title="{{ $status->name }}: {{ $statusMix[$status->id] }}"></div>
                            @endif
                        @endforeach
                    </div>
                    <div class="ws-legend">
                        @foreach ($statuses as $status)
                            <span><i style="background: {{ $status->color }}"></i>{{ $status->name }} <strong>{{ $statusMix[$status->id] ?? 0 }}</strong></span>
                        @endforeach
                    </div>
                @else
                    <p class="ws-muted">@lang('workspace::app.reports.no-data')</p>
                @endif

                @if ($lostReasons->isNotEmpty())
                    <h3 style="margin-top: 20px;">@lang('workspace::app.reports.lost-reasons')</h3>
                    @foreach ($lostReasons as $reason)
                        <div class="ws-hbar">
                            <span class="ws-hbar-label" title="{{ $reason->reason }}">{{ $reason->reason }}</span>
                            <div class="ws-hbar-track"><div class="ws-hbar-fill" style="width: {{ $reason->total / max(1, $lostReasons->max('total')) * 100 }}%; background: var(--ws-danger);"></div></div>
                            <span class="ws-hbar-value">{{ $reason->total }}</span>
                        </div>
                    @endforeach
                @endif
            </section>
        </div>

        <section class="ws-chart-card" style="margin-top: 16px;">
            <h3>Call outcomes</h3>
            @if ($callStats['total'])
                <p class="ws-muted" style="margin: 0 0 12px;">{{ number_format($callStats['total']) }} calls · {{ number_format($callStats['reached']) }} conversations ({{ round($callStats['reached'] * 100 / $callStats['total']) }}%) · {{ number_format($callStats['positive']) }} good {{ $callStats['positive'] === 1 ? 'outcome' : 'outcomes' }} · {{ number_format($callStats['booked']) }} {{ $callStats['booked'] === 1 ? 'meeting' : 'meetings' }} booked @if ($callStats['unset']) · {{ number_format($callStats['unset']) }} without an outcome @endif</p>
                @foreach ($callOutcomes as $code => $total)
                    @php
                        $barColor = ['good' => 'var(--ws-success, #16a34a)', 'bad' => 'var(--ws-danger, #dc2626)', 'warn' => '#d97706', 'info' => '#2563eb'][\Webkul\Workspace\Platform\CallOutcomes::tone($code)] ?? '#94a3b8';
                    @endphp
                    <div class="ws-hbar">
                        <span class="ws-hbar-label">{{ \Webkul\Workspace\Platform\CallOutcomes::label($code) }}</span>
                        <div class="ws-hbar-track"><div class="ws-hbar-fill" style="width: {{ $total / max(1, $callOutcomes->max()) * 100 }}%; background: {{ $barColor }};"></div></div>
                        <span class="ws-hbar-value">{{ number_format($total) }}</span>
                    </div>
                @endforeach
            @else
                <p class="ws-muted">No calls in this period.</p>
            @endif
        </section>

        <section class="ws-chart-card" style="margin-top: 16px; padding: 0;">
            <h3 style="padding: 16px 16px 0;">@lang('workspace::app.reports.leaderboard')</h3>
            <table class="ws-table">
                <thead>
                    <tr>
                        <th style="padding-left: 16px;">@lang('workspace::app.reports.user')</th>
                        <th class="is-num">@lang('workspace::app.reports.calls')</th>
                        <th class="is-num">@lang('workspace::app.reports.meetings')</th>
                        <th class="is-num">@lang('workspace::app.reports.completed')</th>
                        <th class="is-num" style="padding-right: 16px;">@lang('workspace::app.reports.total')</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($leaderboard as $row)
                        <tr>
                            <td style="padding-left: 16px;"><span class="ws-avatar is-sm" style="background: {{ $presenter::avatarColor($row->name) }}; margin-right: 8px;">{{ $presenter::initials($row->name) }}</span>{{ $row->name }}</td>
                            <td class="is-num">{{ $row->calls }}</td>
                            <td class="is-num">{{ $row->meetings }}</td>
                            <td class="is-num">{{ $row->done }}</td>
                            <td class="is-num ws-strong" style="padding-right: 16px;">{{ $row->total }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ws-muted" style="padding: 16px;">@lang('workspace::app.reports.no-data')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
@endsection
