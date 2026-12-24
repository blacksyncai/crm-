@extends('workspace::layouts.app')

@section('title', 'Revenue')

@php
    $currency = $metrics['currency'] ?? 'USD';
    $symbol = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CAD' => 'CA$', 'AUD' => 'A$'][$currency] ?? null;
    $money = function ($value, bool $cents = false) use ($symbol, $currency) {
        if ($value === null) {
            return null;
        }
        $text = number_format((float) $value, $cents || fmod((float) $value, 1.0) !== 0.0 ? 2 : 0);

        return $symbol ? $symbol.$text : $text.' '.$currency;
    };
    $from = request('from', now()->startOfMonth()->toDateString());
    $to = request('to', now()->toDateString());
    $range = \Illuminate\Support\Carbon::parse($from)->format('M j').' to '.\Illuminate\Support\Carbon::parse($to)->format('M j, Y');
    $tiles = [
        ['MRR', $money($metrics['mrr']), 'Monthly recurring revenue today'],
        ['ARR', $money($metrics['arr']), 'MRR × 12'],
        ['Collected', $money($metrics['collected']), $range],
        ['Refunds', $money($metrics['refunds']), $range],
        ['Paying customers', $metrics['active_customers'] === null ? null : number_format($metrics['active_customers']), 'With an active subscription'],
        ['Trials', $metrics['active_trials'] === null ? null : number_format($metrics['active_trials']), 'Active now'],
        ['New MRR', $money($metrics['net_new_mrr']), $range],
        ['Churned MRR', $money($metrics['churned_mrr']), $range],
    ];
@endphp

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">Revenue</h1>
            <form class="ws-rev-range" method="GET">
                <input class="ws-input" name="from" type="date" value="{{ $from }}" aria-label="From">
                <span class="ws-faint">to</span>
                <input class="ws-input" name="to" type="date" value="{{ $to }}" aria-label="To">
                <select class="ws-select" name="currency" aria-label="Currency">@foreach (array_unique(['USD', 'EUR', 'GBP', 'CAD', 'AUD', $currency]) as $code)<option @selected($code === $currency)>{{ $code }}</option>@endforeach</select>
                <button class="ws-btn">Update</button>
            </form>
        </div>
        <p class="ws-muted">Recurring revenue and cash collected, from Stripe and the payments your team logs on Customers. Pipeline estimates are never counted.</p>
    </div>

    <div class="ws-page-body is-padded">
        @if ($metrics['reason'])<div class="ws-callout" role="status">{{ $metrics['reason'] }}</div>@endif

        <div class="ws-rev-grid">
            @foreach ($tiles as [$label, $value, $hint])
                <section class="ws-rev-tile">
                    <span class="ws-rev-label">{{ $label }}</span>
                    @if ($value === null)
                        <strong class="ws-rev-value is-empty">{{ $metrics['reason'] ? 'Connect billing' : 'Not enough history' }}</strong>
                    @else
                        <strong class="ws-rev-value">{{ $value }}</strong>
                    @endif
                    <span class="ws-faint">{{ $hint }}</span>
                </section>
            @endforeach
        </div>

        @if (($metrics['manual_mrr'] ?? 0) || ($metrics['manual_collected'] ?? 0))
            <p class="ws-muted" style="margin-top: 16px;">Includes {{ $money($metrics['manual_mrr']) }} MRR and {{ $money($metrics['manual_collected']) }} collected that your team entered on <a class="ws-link" href="{{ route('admin.workspace.customers.index') }}">Customers</a>.</p>
        @endif

        <details class="ws-quiet-details" style="margin-top: 14px;">
            <summary>How these numbers are calculated</summary>
            <p class="ws-muted" style="margin-top: 8px; max-width: 760px;">{{ $metrics['definition'] ?? 'Billing is not connected yet, so nothing is counted. Revenue is never guessed from pipeline estimates.' }} New and churned MRR need a few months of history before they can be shown.</p>
        </details>
    </div>
@endsection

@push('styles')
    <style>
        .ws-rev-range { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-left: auto; }
        .ws-rev-range .ws-input, .ws-rev-range .ws-select { width: auto; }
        .ws-rev-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; }
        .ws-rev-tile { background: var(--cb-glass, #fff); border: 1px solid var(--cb-rim, #e5e7eb); border-radius: 18px; padding: 16px 18px; display: flex; flex-direction: column; gap: 4px; box-shadow: var(--cb-shadow); }
        .ws-rev-label { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--cb-muted, #64748b); }
        .ws-rev-value { font-size: 28px; font-weight: 600; letter-spacing: -.02em; }
        .ws-rev-value.is-empty { font-size: 15px; font-weight: 500; color: var(--cb-muted, #64748b); padding: 9px 0 7px; }
        .ws-rev-tile .ws-faint { font-size: 12px; }
    </style>
@endpush
