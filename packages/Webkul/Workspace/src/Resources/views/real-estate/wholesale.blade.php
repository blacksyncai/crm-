@extends('workspace::layouts.app')
@section('title', 'Wholesale deals')

@section('content')
@php
    $money = fn ($v) => $v === null || $v === '' ? '—' : '$'.number_format((float) $v);
@endphp
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <div>
            <h1 class="ws-page-title">Wholesale command center</h1>
            <p class="ws-muted" style="margin:4px 0 0">Contracts, due diligence, and the cash buyers who fit each deal in Dispositions. Nothing is sent from here: deal blasts become drafts for you to review.</p>
        </div>
    </div>
    @include('workspace::real-estate._tabs')
</div>

@if (! $pipeline)
    <section class="re-card re-ws-empty">
        <h2>Set up the wholesaling pipeline</h2>
        <p>New seller lead → Contacted → Appointment → Offer made → Under contract → Dispositions → Assigned → Closed / Lost. Your other pipelines and deals stay as they are.</p>
        @if ($canSettings)
            <form method="POST" action="{{ route('admin.workspace.real_estate.pipelines.install', 'wholesaling') }}">@csrf<button class="ws-btn is-primary">Add the Wholesaling pipeline</button></form>
        @else
            <p class="ws-muted">Ask an admin to add it under Real Estate settings.</p>
        @endif
    </section>
@else
    @if (! empty($command))@include('workspace::real-estate._command')@endif
    <div class="re-ws-stats">
        <div><span>Open deals</span><strong>{{ $totals['open'] }}</strong></div>
        <div><span>Fees under contract</span><strong>{{ $money($totals['pending_fees']) }}</strong><small>Under contract, Dispositions, Assigned</small></div>
        <div><span>Fees closed</span><strong>{{ $money($totals['closed_fees']) }}</strong></div>
        <div class="{{ $totals['urgent'] ? 'is-urgent' : '' }}"><span>Due diligence ending soon</span><strong>{{ $totals['urgent'] }}</strong><small>Under 12 hours left</small></div>
        <div><span>Active cash buyers</span><strong>{{ $buyerCount }}</strong><small><a href="{{ route('admin.workspace.real_estate.buyers') }}">Manage</a></small></div>
    </div>

    <nav class="re-ws-stages" aria-label="Stages">
        @foreach ($stages as $stage)
            @php $count = $deals->where('stage_id', $stage->id)->count(); @endphp
            <a href="#stage-{{ $stage->id }}" class="{{ $count ? '' : 'is-empty' }}">{{ $stage->name }} <b>{{ $count }}</b></a>
        @endforeach
    </nav>

    @if ($deals->isEmpty())
        <section class="re-card re-ws-empty">
            <h2>No wholesale deals yet</h2>
            <p>Add a deal to the Wholesaling pipeline from the <a href="{{ route('admin.workspace.opportunities.index', ['pipeline' => $pipeline->id]) }}">Pipeline</a>, or save a property to the CRM from Explore with an opportunity.</p>
        </section>
    @endif

    @foreach ($stages as $stage)
        @php $rows = $deals->where('stage_id', $stage->id); @endphp
        @continue($rows->isEmpty())
        <section class="re-ws-stage" id="stage-{{ $stage->id }}">
            <h2>{{ $stage->name }} <span>{{ $rows->count() }}</span></h2>
            @foreach ($rows as $deal)
                @php
                    $p = $deal->property;
                    $address = $p ? trim($p->address_line.', '.implode(' ', array_filter([$p->city ? $p->city.',' : null, $p->state, $p->zip])), ' ,') : null;
                @endphp
                <article class="re-card re-ws-deal">
                    @if ($photo = \Webkul\Workspace\RealEstate\Swarm::photo($p))<img class="re-ws-photo" src="{{ $photo }}" alt="Photo of {{ $address }}" loading="lazy" referrerpolicy="no-referrer">@endif
                    <header>
                        <div>
                            <h3><a href="{{ route('admin.leads.view', $deal->id) }}">{{ $deal->title }}</a></h3>
                            <p class="ws-muted">{{ $address ?? 'No property linked' }}@if ($deal->seller) · Seller: {{ $deal->seller }}@endif @if ($p) · <a href="{{ route('admin.workspace.real_estate.analyze', $p->id) }}">Deal analysis</a>@endif</p>
                        </div>
                        <div class="re-ws-figures">
                            <span>Contract <b>{{ $money($deal->contract_price) }}</b></span>
                            <span>Assignment fee <b>{{ $money($deal->assignment_fee) }}</b></span>
                            <span>To buyers <b>{{ $money($deal->price) }}</b></span>
                            @if ($deal->countdown && $deal->stage_code !== 'won' && $deal->stage_code !== 'lost')
                                <span class="re-ws-clock {{ $deal->countdown['ended'] ? 'is-ended' : ($deal->countdown['urgent'] ? 'is-urgent' : '') }}" title="Ends {{ $deal->countdown['ends_at']->format('M j, g:i A') }}">{{ $deal->countdown['label'] }}</span>
                            @elseif ($deal->under_contract)
                                <span class="re-ws-clock is-unset">Contract date not set</span>
                            @endif
                            @if ($deal->buyer_name)<span>Buyer <b>{{ $deal->buyer_name }}</b></span>@endif
                        </div>
                    </header>

                    @if ($canEdit)
                        <details class="re-ws-terms" @if ($deal->under_contract && ! $deal->contract_signed_at) open @endif>
                            <summary>Contract terms</summary>
                            <form method="POST" action="{{ route('admin.workspace.real_estate.wholesale.terms', $deal->id) }}" class="re-ws-form">@csrf
                                <label>Contract price<input name="contract_price" inputmode="decimal" value="{{ $deal->contract_price }}"></label>
                                <label>Assignment fee<input name="assignment_fee" inputmode="decimal" value="{{ $deal->assignment_fee }}"></label>
                                <label>Contract signed<input type="datetime-local" name="contract_signed_at" value="{{ $deal->contract_signed_at ? \Illuminate\Support\Carbon::parse($deal->contract_signed_at)->format('Y-m-d\TH:i') : '' }}"></label>
                                <label>Due diligence (hours)<input name="due_diligence_hours" inputmode="numeric" value="{{ $deal->due_diligence_hours ?: 48 }}"></label>
                                <label>Title company<input name="title_company" value="{{ $deal->title_company }}"></label>
                                <label>Closing date<input type="date" name="closing_date" value="{{ $deal->closing_date }}"></label>
                                <label class="is-wide">Notes<textarea name="notes" rows="2">{{ $deal->terms_notes }}</textarea></label>
                                <div class="is-wide"><button class="ws-btn is-primary is-sm">Save terms</button></div>
                            </form>
                        </details>
                    @endif

                    @if (mb_strtolower($deal->stage) === 'dispositions')
                        <div class="re-ws-matches">
                            <h4>Matched cash buyers <span class="ws-muted">{{ $deal->matches->count() }}</span></h4>
                            @if ($deal->matches->isEmpty())
                                <p class="ws-muted">No buyer's buy box fits this deal yet. @if (! $deal->price)Add a contract price and fee so price can match. @endif @if ($deal->property?->zip)<a href="{{ route('admin.workspace.real_estate.buyers.find', ['zip' => $deal->property->zip]) }}">Find investors buying in {{ $deal->property->zip }}</a>@else<a href="{{ route('admin.workspace.real_estate.buyers') }}">Add cash buyers</a>@endif</p>
                            @else
                                <form method="POST" action="{{ route('admin.workspace.real_estate.wholesale.blast', $deal->id) }}" data-re-blast>@csrf
                                    <table class="re-ws-table">
                                        <thead><tr>@if ($canEdit)<th><input type="checkbox" data-re-blast-all aria-label="Select all buyers"></th>@endif<th>Buyer</th><th>Match</th><th>Why</th><th>Reliability</th><th>Status</th></tr></thead>
                                        <tbody>
                                        @foreach ($deal->matches as $m)
                                            @php $b = $m['buyer']; @endphp
                                            <tr>
                                                @if ($canEdit)<td><input type="checkbox" name="buyer_ids[]" value="{{ $b->id }}" @disabled(! $b->email) aria-label="Select {{ $b->name }}"></td>@endif
                                                <td><strong>{{ $b->name }}</strong>@if ($b->company)<small>{{ $b->company }}</small>@endif<small>{{ $b->email ?: 'No email' }}</small></td>
                                                <td><span class="re-ws-score">{{ $m['score'] }}</span></td>
                                                <td>{{ implode(' · ', $m['reasons']) }}</td>
                                                <td>{{ $b->reliability }}%<small>{{ $b->closed_count }} closed · {{ $b->backed_out_count }} backed out</small></td>
                                                <td>{{ $m['status'] ? $statuses[$m['status']] : '—' }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                    @if ($canEdit)
                                        <div class="re-ws-actions"><button class="ws-btn is-primary is-sm">Draft deal blast to selected</button><small class="ws-muted">Jarvis writes one email per buyer and puts it in Inbox › Jarvis drafts. Nothing is sent until you send it there.</small></div>
                                    @endif
                                </form>
                                @if ($canEdit)
                                    <details class="re-ws-terms"><summary>Update a buyer's status</summary>
                                        <form method="POST" class="re-ws-form" data-re-status-form data-action="{{ route('admin.workspace.real_estate.wholesale.buyer_status', [$deal->id, '__B__']) }}">@csrf
                                            <label>Buyer<select data-re-status-buyer>@foreach ($deal->matches as $m)<option value="{{ $m['buyer']->id }}">{{ $m['buyer']->name }}</option>@endforeach</select></label>
                                            <label>Status<select name="status">@foreach ($statuses as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                                            <div><button class="ws-btn is-sm">Save</button></div>
                                        </form>
                                        <p class="ws-muted" style="margin:6px 0 0;font-size:12px">"Backed out" lowers the buyer's reliability by 20 points; "Assigned" records them as this deal's buyer and adds 5.</p>
                                    </details>
                                @endif
                            @endif
                        </div>
                    @endif
                </article>
            @endforeach
        </section>
    @endforeach
    <p class="ws-muted re-ws-credit">Buyer matching and seller motivation follow ideas from <a href="https://github.com/InsulaCRM/InsulaCRM" target="_blank" rel="noopener noreferrer">InsulaCRM</a> (MIT license).</p>
@endif

<script>
document.querySelectorAll('[data-re-blast-all]').forEach((all) => all.addEventListener('change', () => {
    all.closest('form').querySelectorAll('input[name="buyer_ids[]"]:not(:disabled)').forEach((cb) => { cb.checked = all.checked; });
}));
document.querySelectorAll('[data-re-blast]').forEach((form) => form.addEventListener('submit', (e) => {
    const n = form.querySelectorAll('input[name="buyer_ids[]"]:checked').length;
    if (!n) { e.preventDefault(); alert('Tick at least one buyer with an email.'); return; }
    if (!confirm('Draft ' + n + ' deal blast email' + (n === 1 ? '' : 's') + '? They wait in Inbox › Jarvis drafts. Nothing is sent.')) e.preventDefault();
}));
document.querySelectorAll('[data-re-status-form]').forEach((form) => form.addEventListener('submit', () => {
    form.action = form.dataset.action.replace('__B__', form.querySelector('[data-re-status-buyer]').value);
}));
</script>
@endsection

@push('styles')
@vite(['resources/css/real-estate.css'], 'build')
@endpush
