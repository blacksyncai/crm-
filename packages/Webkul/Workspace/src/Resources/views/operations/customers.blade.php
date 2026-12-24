@extends('workspace::layouts.app')
@section('title','Customers')
@section('content')
@php
    $lifecycles = \Webkul\Workspace\Platform\CustomerLedger::LIFECYCLES;
    $methods = \Webkul\Workspace\Platform\CustomerLedger::METHODS;
    $tone = fn ($l) => $l === 'active' ? 'is-active' : (in_array($l, \Webkul\Workspace\Platform\CustomerLedger::AT_RISK) ? 'is-risk' : (in_array($l, ['trial', 'onboarding']) ? 'is-new' : 'is-muted'));
    $money = fn ($minor, $cur = 'USD') => \Webkul\Workspace\Platform\CustomerLedger::money($minor, $cur);
    $big = fn ($amount, $cur) => \Webkul\Workspace\Platform\CustomerLedger::money((int) round($amount * 100), $cur);
    $sortLink = function ($key, $label) use ($sort, $dir) {
        $next = $sort === $key && $dir === 'desc' ? 'asc' : 'desc';
        $arrow = $sort === $key ? ($dir === 'desc' ? ' ↓' : ' ↑') : '';

        return '<a href="'.e(request()->fullUrlWithQuery(['sort' => $key, 'dir' => $next, 'page' => null])).'">'.e($label).$arrow.'</a>';
    };
    $status = (string) request('status');
    $counts = $summary['by_lifecycle'] ?? [];
    $chips = ['' => 'All', 'live' => 'Live', 'risk' => 'At risk', 'active' => 'Active', 'onboarding' => 'Onboarding', 'trial' => 'Trial', 'paused' => 'Paused', 'churned' => 'Churned'];
    $chipCount = function ($key) use ($summary, $counts) {
        if (! $summary) {
            return null;
        }

        return match ($key) {
            '' => $summary['customers'],
            'live' => $summary['live'],
            'risk' => $summary['at_risk'],
            default => $counts[$key] ?? 0,
        };
    };
    $maxTrend = $summary ? max(1, collect($summary['trend'])->max('amount')) : 1;
@endphp
@include('workspace::operations._customers-style')
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <h1 class="ws-page-title">Customers</h1>
        <div class="ws-page-actions" style="display:flex;gap:8px;flex-wrap:wrap;margin-left:auto">
            @if($canExport)<a class="ws-btn" href="{{ route('admin.workspace.customers.export', request()->only('status')) }}">Export CSV</a>@endif
            @if($canEdit)<button class="ws-btn" type="button" data-cu-open="cu-import-dialog">Import CSV</button>
            <button class="ws-btn is-primary" type="button" data-cu-open="cu-add-dialog">Add customer</button>@endif
        </div>
    </div>
    <p class="ws-muted">Everyone paying you, what they pay each month and what you've collected. Type MRR straight into the table; it saves as you go.</p>
</div>


@if($errors->any())<p class="cu-flash is-error" role="alert">{{ $errors->first() }}</p>@endif

@if($import && request('import'))
    @php
        $actions = collect($import['rows'])->countBy('action');
        $newCompanies = $actions['create_company'] ?? 0;
    @endphp
    <section class="cu-import" aria-label="Import preview">
        <h2>Check the import: {{ $import['file'] }}</h2>
        <p class="ws-muted">{{ count($import['rows']) }} rows · {{ $actions['update'] ?? 0 }} customers to update · {{ $actions['add_customer'] ?? 0 }} existing companies to add as customers · {{ $newCompanies }} not in the CRM yet · {{ $actions['unchanged'] ?? 0 }} unchanged. Nothing has been saved yet.</p>
        <div class="ws-table-wrap" style="max-height:340px;overflow:auto">
            <table class="ws-table">
                <thead><tr><th>Row</th><th>Customer</th><th>What happens</th><th>Changes</th></tr></thead>
                <tbody>
                @foreach(array_slice($import['rows'], 0, 200) as $row)
                    <tr>
                        <td>{{ $row['line'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ ['update' => 'Update', 'add_customer' => 'Add as customer', 'create_company' => 'New company', 'unchanged' => 'No change'][$row['action']] }}</td>
                        <td>
                            @foreach($row['changes'] as $field => $value)
                                <span class="cu-pill" style="margin:1px">{{ ['mrr_minor' => 'MRR', 'payment_minor' => 'Payment', 'started_at' => 'Since', 'renews_at' => 'Renews', 'customer_type' => 'Type'][$field] ?? ucfirst($field) }}: {{ in_array($field, ['mrr_minor', 'payment_minor']) ? $money($value) : \Illuminate\Support\Str::limit((string) $value, 30) }}</span>
                            @endforeach
                            @foreach($row['warnings'] as $warning)<div class="is-warn">{{ $warning }}</div>@endforeach
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('admin.workspace.customers.import.apply') }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            @csrf
            <input type="hidden" name="token" value="{{ $import['token'] }}">
            @if($newCompanies)<label style="display:flex;gap:6px;align-items:center;font-size:12.5px"><input type="checkbox" name="create_companies" value="1" checked> Create the {{ $newCompanies }} {{ \Illuminate\Support\Str::plural('company', $newCompanies) }} that aren't in the CRM yet</label>@endif
            <span style="flex:1"></span>
            <button class="ws-btn" name="cancel" value="1">Cancel</button>
            <button class="ws-btn is-primary">Import {{ count($import['rows']) - ($actions['unchanged'] ?? 0) }} rows</button>
        </form>
        @if($finance)<p class="ws-muted" style="font-size:11.5px;margin:8px 0 0">"Cash collected" is read as the customer's total. When it's higher than what's recorded, the difference is logged as one payment dated today; lower totals are never removed.</p>@endif
    </section>
@endif

@if($summary)
    <div class="cu-stats">
        <div class="cu-stat"><small>MRR</small><b>{{ $big($summary['mrr'], $summary['currency']) }}</b><span>{{ $big($summary['arr'], $summary['currency']) }} a year · {{ $summary['paying'] }} paying</span></div>
        <div class="cu-stat"><small>Collected this month</small><b>{{ $big($summary['cash_month'], $summary['currency']) }}</b>
            <div class="cu-spark" aria-label="Cash collected, last 6 months">@foreach($summary['trend'] as $i => $m)<i style="height:{{ max(3, round($m['amount'] / $maxTrend * 100)) }}%" class="{{ $loop->last ? 'is-now' : '' }}" data-tip="{{ $m['month'] }} · {{ $big($m['amount'], $summary['currency']) }}"></i>@endforeach</div></div>
        <div class="cu-stat"><small>Cash collected, all time</small><b>{{ $big($summary['cash_total'], $summary['currency']) }}</b><span>Logged payments plus Stripe</span></div>
        <div class="cu-stat"><small>Average per customer</small><b>{{ $summary['arpa'] === null ? '—' : $big($summary['arpa'], $summary['currency']) }}</b><span>MRR ÷ paying customers</span></div>
        <div class="cu-stat {{ $summary['at_risk'] ? 'is-warn' : '' }}"><small>At risk</small><b>{{ $summary['at_risk'] }}</b><span>{{ $summary['at_risk_mrr'] ? $big($summary['at_risk_mrr'], $summary['currency']).' MRR' : 'No MRR at risk' }}@if($summary['renewing']) · {{ $summary['renewing'] }} renewing in 30 days @endif</span></div>
        @if($summary['top']->isNotEmpty())
            <div class="cu-stat"><small>Top accounts</small><div class="cu-top">@foreach($summary['top']->take(3) as $top)<a href="{{ route('admin.workspace.customers.show', $top->id) }}">{{ \Illuminate\Support\Str::limit($top->name, 16) }} <span>{{ $money($top->effective_mrr_minor, $top->currency) }}</span></a>@endforeach</div></div>
        @endif
    </div>
    @if($summary['no_mrr'])<p class="ws-muted" style="font-size:12px;margin:-6px 0 12px">{{ $summary['no_mrr'] }} live {{ \Illuminate\Support\Str::plural('customer', $summary['no_mrr']) }} with no MRR yet. Type it into the MRR column.@if($summary['other_currencies']) Totals are in {{ $summary['currency'] }}; customers billed in {{ implode(', ', $summary['other_currencies']) }} aren't included. @endif</p>@endif
@endif

<div class="cu-chips" role="navigation" aria-label="Filter by lifecycle">
    @foreach($chips as $key => $label)
        <a class="cu-chip {{ $status === $key ? 'is-on' : '' }}" href="{{ request()->fullUrlWithQuery(['status' => $key ?: null, 'page' => null]) }}">{{ $label }}@if(($n = $chipCount($key)) !== null)<em>{{ $n }}</em>@endif</a>
    @endforeach
    <form method="GET" style="margin-left:auto;display:flex;gap:6px">
        @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <input class="ws-input" name="q" value="{{ request('q') }}" placeholder="Search customers" style="height:32px;min-width:200px">
    </form>
</div>

<div class="ws-page-body">
    <div class="ws-table-wrap">
    <table class="ws-table cu-table">
        <thead><tr>
            <th>{!! $sortLink('name', 'Customer') !!}</th>
            <th>{!! $sortLink('lifecycle', 'Lifecycle') !!}</th>
            @if($finance)<th class="is-num">{!! $sortLink('mrr', 'MRR') !!}</th><th class="is-num">{!! $sortLink('cash', 'Cash collected') !!}</th>@endif
            <th class="cu-hide-sm">{!! $sortLink('since', 'Customer since') !!}</th>
            @if($finance)<th></th>@endif
        </tr></thead>
        <tbody>
        @forelse($customers as $c)
            <tr data-cu-row="{{ $c->id }}" data-cu-url="{{ route('admin.workspace.customers.save', $c->id) }}">
                <td><div class="cu-name"><a class="ws-link" href="{{ route('admin.workspace.customers.show', $c->id) }}">{{ $c->name }}</a><small>{{ ucfirst(str_replace('_', ' ', (string) $c->customer_type)) }} · {{ $c->owner_name ?? 'No owner' }}@if($c->renews && $c->renews->isFuture() && $c->renews->lte(now()->addDays(30))) · renews {{ $c->renews->format('M j') }}@endif</small></div></td>
                <td>
                    @if($canEdit)
                        <select class="cu-inline {{ $tone($c->lifecycle) }}" name="lifecycle" data-cu-field aria-label="Lifecycle for {{ $c->name }}">@foreach($lifecycles as $l)<option value="{{ $l }}" @selected($c->lifecycle === $l)>{{ ucfirst(str_replace('_', ' ', $l)) }}</option>@endforeach</select>
                    @else
                        <span class="cu-pill {{ $tone($c->lifecycle) }}">{{ ucfirst(str_replace('_', ' ', $c->lifecycle)) }}</span>
                    @endif
                </td>
                @if($finance)
                    <td class="is-num">
                        @if($canEdit)
                            <span class="cu-cur">{{ ["USD" => "$", "EUR" => "€", "GBP" => "£"][$c->currency] ?? "" }}</span><input class="cu-inline cu-money" name="mrr" data-cu-field inputmode="decimal" value="{{ $c->mrr_minor !== null ? number_format($c->mrr_minor / 100, $c->mrr_minor % 100 ? 2 : 0) : '' }}" placeholder="{{ $c->stripe_mrr_minor !== null ? number_format($c->stripe_mrr_minor / 100, 0) : 'Add MRR' }}" aria-label="MRR for {{ $c->name }}" title="{{ $c->mrr_source === 'stripe' ? 'From Stripe. Type a number to override it.' : 'Monthly recurring revenue' }}">
                        @else
                            {{ $money($c->effective_mrr_minor, $c->currency) }}
                        @endif
                        @if($c->mrr_source === 'stripe')<span class="cu-src">Stripe</span>@endif
                    </td>
                    <td class="is-num">{{ $money($c->cash_minor, $c->currency) }}<span class="cu-sub">{{ $c->last_paid ? 'Last paid '.$c->last_paid->format('M j, Y') : 'No payments yet' }}</span></td>
                @endif
                <td class="cu-hide-sm">
                    @if($canEdit)
                        <input class="cu-inline cu-date" type="{{ $c->started ? 'date' : 'text' }}" placeholder="Add date" onfocus="this.type = 'date'" onblur="if (! this.value) this.type = 'text'" name="started_at" data-cu-field value="{{ $c->started?->format('Y-m-d') }}" aria-label="Customer since for {{ $c->name }}">
                    @else
                        {{ $c->started?->format('M j, Y') ?? '—' }}
                    @endif
                    @if($c->months)<span class="cu-sub">{{ $c->months }} {{ \Illuminate\Support\Str::plural('month', $c->months) }}</span>@endif
                </td>
                @if($finance)<td><div class="cu-actions"><button class="ws-btn is-sm" type="button" data-cu-pay="{{ route('admin.workspace.customers.payments.store', $c->id) }}" data-cu-name="{{ $c->name }}" data-cu-amount="{{ $c->effective_mrr_minor ? number_format($c->effective_mrr_minor / 100, 2, '.', '') : '' }}">Log payment</button></div></td>@endif
            </tr>
        @empty
            <tr><td colspan="{{ $finance ? 6 : 3 }}"><div class="cu-empty"><b>{{ request('q') || $status ? 'No customers match.' : 'No customers yet.' }}</b>@if(! request('q') && ! $status)Add one, import a CSV, or win a deal: won companies show up here automatically.@endif</div></td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @include('workspace::partials.pagination', ['paginator' => $customers])
</div>

@if($canEdit)
<dialog class="cu-dialog" id="cu-add-dialog">
    <form method="POST" action="{{ route('admin.workspace.customers.create') }}">
        @csrf
        <input type="hidden" name="stay" value="1">
        <h2>Add customer</h2>
        <label>Company<input class="ws-input" name="name" list="cu-orgs" required maxlength="255" placeholder="Start typing a company"></label>
        <datalist id="cu-orgs">@foreach($organizations as $o)<option value="{{ $o->name }}"></option>@endforeach</datalist>
        <p>Picks an existing company in the CRM, or creates it.</p>
        <div class="cu-row">
            @if($finance)<label>MRR<input class="ws-input" name="mrr" inputmode="decimal" placeholder="1,500"></label>@endif
            <label>Customer since<input class="ws-input" type="date" name="started_at" value="{{ now()->toDateString() }}"></label>
        </div>
        <label>Lifecycle<select class="ws-select" name="lifecycle">@foreach($lifecycles as $l)<option value="{{ $l }}" @selected($l === 'active')>{{ ucfirst(str_replace('_', ' ', $l)) }}</option>@endforeach</select></label>
        <footer><button class="ws-btn" type="button" data-cu-close>Cancel</button><button class="ws-btn is-primary">Add customer</button></footer>
    </form>
</dialog>
<dialog class="cu-dialog" id="cu-import-dialog">
    <form method="POST" action="{{ route('admin.workspace.customers.import') }}" enctype="multipart/form-data">
        @csrf
        <h2>Import customers from CSV</h2>
        <p>One row per customer. Columns: <b>Customer</b> (required){{ $finance ? ', MRR, Cash collected' : '' }}, Lifecycle, Customer since, Renews, Type, Notes. The same columns Export CSV gives you, so you can export, edit in a spreadsheet and import it back.</p>
        <label>CSV file<input class="ws-input" type="file" name="file" accept=".csv,text/csv" required style="padding:7px"></label>
        <p>You'll see a preview before anything is saved. @if($canExport)<a class="ws-link" href="{{ route('admin.workspace.customers.export', ['template' => 1]) }}">Download a template</a>@endif</p>
        <footer><button class="ws-btn" type="button" data-cu-close>Cancel</button><button class="ws-btn is-primary">Preview import</button></footer>
    </form>
</dialog>
@endif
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
        <label>Method<select class="ws-select" name="method"><option value="">—</option>@foreach($methods as $m)<option value="{{ $m }}">{{ $m === 'ach' ? 'ACH' : ucfirst(str_replace('_', ' ', $m)) }}</option>@endforeach</select></label>
        <label>Note<input class="ws-input" name="note" maxlength="255" placeholder="Invoice #, period, anything useful"></label>
        <footer><button class="ws-btn" type="button" data-cu-close>Cancel</button><button class="ws-btn is-primary">Log payment</button></footer>
    </form>
</dialog>
@endif
@include('workspace::operations._customers-script')
@endsection
