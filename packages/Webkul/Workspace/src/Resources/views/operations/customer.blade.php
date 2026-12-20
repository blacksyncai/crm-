@extends('workspace::layouts.app')
@section('title',$organization->name.' · Customer')
@section('content')
@php
    $ledger = \Webkul\Workspace\Platform\CustomerLedger::class;
    $cur = $customer->currency ?: 'USD';
    $money = fn ($minor, $c = null) => $ledger::money($minor === null ? null : (int) $minor, $c ?: $cur);
    $tone = $customer->lifecycle === 'active' ? 'is-active' : (in_array($customer->lifecycle, $ledger::AT_RISK) ? 'is-risk' : (in_array($customer->lifecycle, ['trial', 'onboarding']) ? 'is-new' : 'is-muted'));
    $maxTrend = max(1, $trend->max('amount') ?? 0);
    $lifetimeMonths = $row->months;
    $avgMonthly = $lifetimeMonths && $row->cash_minor ? (int) round($row->cash_minor / $lifetimeMonths) : null;
@endphp
@include('workspace::operations._customers-style')
<div class="ws-page-head">
    <a class="ws-link" href="{{ route('admin.workspace.customers.index') }}">← Customers</a>
    <div class="ws-page-title-row">
        <h1 class="ws-page-title">{{ $organization->name }}</h1>
        <span class="cu-pill {{ $tone }}">{{ ucfirst(str_replace('_', ' ', $customer->lifecycle)) }}</span>
        <div class="ws-page-actions" style="display:flex;gap:8px;flex-wrap:wrap;margin-left:auto">
            <a class="ws-btn" href="{{ route('admin.workspace.leads.view', $organization->id) }}">Company profile</a>
            <a class="ws-btn" href="{{ route('admin.workspace.tasks.index', ['organization_id' => $organization->id]) }}">Tasks</a>
            @if($finance)<button class="ws-btn is-primary" type="button" data-cu-pay="{{ route('admin.workspace.customers.payments.store', $customer->id) }}" data-cu-name="{{ $organization->name }}" data-cu-amount="{{ $row->effective_mrr_minor ? number_format($row->effective_mrr_minor / 100, 2, '.', '') : '' }}">Log payment</button>@endif
        </div>
    </div>
    <p class="ws-muted">{{ str_replace('_', ' ', $customer->customer_type) }} · Owner: {{ $organization->user?->name ?? 'Unassigned' }}@if($row->started) · Customer since {{ $row->started->format('M j, Y') }} ({{ $row->months }} {{ \Illuminate\Support\Str::plural('month', $row->months) }})@endif</p>
</div>

@if($errors->any())<p class="cu-flash is-error" role="alert">{{ $errors->first() }}</p>@endif

@if($finance)
<div class="cu-stats">
    <div class="cu-stat"><small>MRR</small><b>{{ $money($row->effective_mrr_minor) }}</b><span>{{ $row->mrr_source === 'stripe' ? 'From Stripe' : ($row->mrr_source === 'manual' ? 'Entered by your team' : 'Not set yet') }}@if($row->effective_mrr_minor) · {{ $money($row->effective_mrr_minor * 12) }}/yr @endif</span></div>
    <div class="cu-stat"><small>Cash collected</small><b>{{ $money($row->cash_minor) }}</b><span>{{ $row->last_paid ? 'Last paid '.$row->last_paid->format('M j, Y').' ('.$row->last_paid->diffForHumans().')' : 'No payments yet' }}</span></div>
    <div class="cu-stat"><small>Average per month</small><b>{{ $money($avgMonthly) }}</b><span>Cash ÷ months as a customer</span></div>
    <div class="cu-stat"><small>Health</small><b style="font-size:18px"><span class="cu-health {{ $health === 'Healthy' ? 'is-ok' : ($health === 'Needs attention' ? 'is-warn' : '') }}">{{ $health }}</span></b><span>@if($customer->renews_at)Renews {{ $customer->renews_at->format('M j, Y') }}@else No renewal date @endif</span></div>
</div>
@endif

<div class="cu-detail-grid">
<div>
    @if($finance)
    <section class="cu-card">
        <header>Cash collected, last 12 months</header>
        <div><div class="cu-bars">@foreach($trend as $m)<div><i style="height:{{ max(2, round($m['amount'] / $maxTrend * 100)) }}%" class="{{ $loop->last ? 'is-now' : '' }}" data-tip="{{ $m['month'] }} · {{ $money((int) round($m['amount'] * 100)) }}"></i><small>{{ $m['month'] }}</small></div>@endforeach</div></div>
    </section>
    <section class="cu-card">
        <header>Payments <span class="ws-muted" style="font-weight:500;font-size:12px">{{ $payments->count() + $receipts->count() }} recorded</span></header>
        <div class="ws-table-wrap" style="border:0;border-radius:0">
        <table class="ws-table">
            <thead><tr><th>Date</th><th class="is-num" style="text-align:right">Amount</th><th>Method</th><th>Note</th><th></th></tr></thead>
            <tbody>
            @php
                $all = $payments->map(fn ($p) => (object) ['date' => \Carbon\Carbon::parse($p->paid_at), 'amount' => $p->amount_minor, 'currency' => $p->currency, 'method' => $p->method ? ucfirst(str_replace('_', ' ', $p->method)) : '—', 'note' => trim(($p->note ?? '').($p->user_name ? ' · logged by '.$p->user_name : ''), ' ·'), 'id' => $p->id])
                    ->concat($receipts->filter(fn ($r) => $r->paid_at)->map(fn ($r) => (object) ['date' => \Carbon\Carbon::parse($r->paid_at), 'amount' => $r->amount_minor - $r->refunded_minor, 'currency' => $r->currency, 'method' => 'Stripe', 'note' => $r->status.($r->refunded_minor ? ' · '.$ledger::money((int) $r->refunded_minor, strtoupper($r->currency)).' refunded' : ''), 'id' => null]))
                    ->sortByDesc('date');
            @endphp
            @forelse($all as $p)
                <tr>
                    <td>{{ $p->date->format('M j, Y') }}</td>
                    <td style="text-align:right;font-variant-numeric:tabular-nums;font-weight:600">{{ $money($p->amount, strtoupper($p->currency)) }}</td>
                    <td>{{ $p->method }}</td>
                    <td class="ws-muted">{{ $p->note }}</td>
                    <td style="text-align:right">@if($p->id)<form method="POST" action="{{ route('admin.workspace.customers.payments.delete', [$customer->id, $p->id]) }}" onsubmit="return confirm('Remove this payment?')">@csrf @method('DELETE')<button class="ws-btn is-sm is-ghost" title="Remove payment">Remove</button></form>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="cu-empty"><b>No payments yet.</b>Log one each time they pay, and cash collected adds up here and on Customers.</div></td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>
    @endif

    @if($subscriptions->isNotEmpty())
    <section class="cu-card">
        <header>Stripe subscriptions</header>
        <div>
            @foreach($subscriptions as $s)
                <p style="margin:0 0 6px"><b>{{ ucfirst(str_replace('_', ' ', $s->status)) }}</b>@if($finance) · {{ $s->mrr_minor !== null ? $ledger::money((int) $s->mrr_minor, strtoupper($s->currency)).'/mo' : 'variable pricing' }}@endif · next period ends {{ $s->period_end ? \Carbon\Carbon::parse($s->period_end)->format('M j, Y') : 'unknown' }}@if($s->cancel_at_period_end) · <span class="cu-pill is-risk">cancels at period end</span>@endif <span class="ws-muted" style="font-size:11px">{{ $s->external_id }}</span></p>
            @endforeach
            @if($finance && $customer->mrr_minor !== null)<p class="ws-muted" style="font-size:12px;margin:6px 0 0">Your MRR figure above overrides Stripe's. Clear it to use Stripe's again.</p>@endif
        </div>
    </section>
    @endif
</div>

<div>
    <section class="cu-card">
        <header>Health</header>
        <div>
            @if($reasons)<ul class="cu-reasons">@foreach($reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
            @else<p style="margin:0">{{ $health === 'Healthy' ? 'Paying and nothing flagged.' : 'Add MRR and log payments to track health.' }}</p>@endif
        </div>
    </section>
    @if($canEdit)
    <section class="cu-card">
        <header>Details</header>
        <form method="POST" action="{{ route('admin.workspace.customers.save', $customer->id) }}">
            @csrf
            <div class="cu-fields">
                @if($finance)
                    <label>MRR<input class="ws-input" name="mrr" inputmode="decimal" value="{{ $customer->mrr_minor !== null ? number_format($customer->mrr_minor / 100, 2, '.', '') : '' }}" placeholder="{{ $row->stripe_mrr_minor !== null ? number_format($row->stripe_mrr_minor / 100, 2, '.', '').' (Stripe)' : 'e.g. 1500' }}"></label>
                    <label>Currency<input class="ws-input" name="currency" value="{{ $cur }}" maxlength="3" pattern="[A-Z]{3}" required></label>
                @endif
                <label>Lifecycle<select class="ws-select" name="lifecycle">@foreach($ledger::LIFECYCLES as $l)<option value="{{ $l }}" @selected($customer->lifecycle === $l)>{{ ucfirst(str_replace('_', ' ', $l)) }}</option>@endforeach</select></label>
                <label>Type<select class="ws-select" name="customer_type">@foreach($ledger::TYPES as $t)<option value="{{ $t }}" @selected($customer->customer_type === $t)>{{ ucfirst(str_replace('_', ' ', $t)) }}</option>@endforeach</select></label>
                <label>Customer since<input class="ws-input" type="date" name="started_at" value="{{ $customer->started_at?->format('Y-m-d') }}"></label>
                <label>Renews<input class="ws-input" type="date" name="renews_at" value="{{ $customer->renews_at?->format('Y-m-d') }}"></label>
                <label class="is-wide">Notes<textarea class="ws-textarea" name="notes" rows="4" maxlength="5000" placeholder="Plan, terms, who to talk to…">{{ $customer->notes }}</textarea></label>
                <div class="is-wide"><button class="ws-btn is-primary">Save</button></div>
            </div>
        </form>
    </section>
    @elseif($customer->notes)
    <section class="cu-card"><header>Notes</header><div style="white-space:pre-line">{{ $customer->notes }}</div></section>
    @endif
    <section class="cu-card">
        <header>People</header>
        <div>
            @forelse($organization->persons->take(6) as $person)
                <p style="margin:0 0 6px"><b>{{ $person->name }}</b>@if($person->job_title) · <span class="ws-muted">{{ $person->job_title }}</span>@endif</p>
            @empty
                <p class="ws-muted" style="margin:0">No contacts yet.</p>
            @endforelse
        </div>
    </section>
</div>
</div>

@if($finance)
<dialog class="cu-dialog" id="cu-pay-dialog">
    <form method="POST" action="">
        @csrf
        <h2>Log payment</h2>
        <p data-cu-pay-name></p>
        <div class="cu-row">
            <label>Amount<input class="ws-input" name="amount" inputmode="decimal" required placeholder="1,500.00"></label>
            <label>Paid on<input class="ws-input" type="date" name="paid_at" required value="{{ now()->toDateString() }}" max="{{ now()->addDay()->toDateString() }}"></label>
        </div>
        <label>Method<select class="ws-select" name="method"><option value="">—</option>@foreach($ledger::METHODS as $m)<option value="{{ $m }}">{{ $m === 'ach' ? 'ACH' : ucfirst(str_replace('_', ' ', $m)) }}</option>@endforeach</select></label>
        <label>Note<input class="ws-input" name="note" maxlength="255" placeholder="Invoice #, period, anything useful"></label>
        <footer><button class="ws-btn" type="button" data-cu-close>Cancel</button><button class="ws-btn is-primary">Log payment</button></footer>
    </form>
</dialog>
@endif
@include('workspace::operations._customers-script')
@endsection
