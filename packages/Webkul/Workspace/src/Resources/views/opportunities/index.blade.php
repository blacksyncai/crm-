@extends('workspace::layouts.app')
@section('page-class', 'ws-pipeline')

@php
    $canEdit = bouncer()->hasPermission('workspace.edit');
    $isInbound = (int) (\Webkul\Workspace\Platform\InboundBoard::pipeline()?->id) === (int) $pipeline->id;
    $inboundMain = $isInbound ? \Webkul\Workspace\Platform\InboundBoard::main() : null;
    $inboundStrays = $isInbound && $canEdit ? \Webkul\Workspace\Platform\InboundBoard::strays()->count() : 0;
@endphp

@section('title', trans('workspace::app.opportunities.title', ['pipeline' => $pipeline->name]))

@section('content')
    <div class="ws-page-head">
        {{-- One slim row: the views, the totals and the actions; the board starts right under the filters. --}}
        <div class="ws-page-title-row ws-pipe-head">
            <h1 class="sr-only">@lang('workspace::app.opportunities.title', ['pipeline' => $pipeline->name])</h1>
            @include('workspace::leads._views')
            <p class="ws-pipe-totals" aria-label="Pipeline totals"><span><b>{{ number_format($totals['count']) }}</b> @lang('workspace::app.opportunities.count')</span><span><b>{{ $presenter::money($totals['open_value']) }}</b> @lang('workspace::app.opportunities.open-value')</span><span><b>{{ $presenter::money($totals['weighted']) }}</b> @lang('workspace::app.opportunities.weighted')</span><span class="is-won"><b>{{ $presenter::money($totals['won_value']) }}</b> @lang('workspace::app.opportunities.won-value')</span></p>
            <div class="ws-page-actions">
                @php
                    $wsSuggestIds = bouncer()->getAuthorizedUserIds();
                    $wsSuggestions = \Illuminate\Support\Facades\DB::table('workspace_records as r')->join('organizations as o', 'o.id', '=', 'r.organization_id')->where('r.kind', 'email_memory')->where('r.status', 'suggested')->where('r.user_id', auth()->guard('user')->id())->when($wsSuggestIds !== null, fn ($q) => $q->whereIn('o.user_id', $wsSuggestIds))->count();
                @endphp
                <a class="ws-btn is-sm ws-sugg-link" href="{{ route('admin.workspace.opportunities.suggestions') }}">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 14]) Suggested moves @if($wsSuggestions)<span class="ws-sugg-badge">{{ $wsSuggestions }}</span>@endif</a>
                @if(bouncer()->hasPermission('workspace.edit'))
                <details class="ws-menu"><summary class="ws-btn is-sm">More</summary><div class="ws-menu-list is-right" style="display:block;min-width:220px">
                    @if(bouncer()->hasPermission('workspace.edit'))<a class="ws-menu-item" href="{{ route('admin.workspace.parallel.index', ['source' => 'csv', 'pipeline' => $pipeline->id]) }}">Upload leads CSV</a><a class="ws-menu-item" href="{{ route('admin.workspace.parallel.index', ['pipeline' => $pipeline->id]) }}">Call this pipeline</a>@endif
                    @if($canEdit)<form method="POST" action="{{ route('admin.workspace.assets.sync') }}">@csrf<input type="hidden" name="pipeline_id" value="{{ $pipeline->id }}"><button class="ws-menu-item" type="submit">Refresh company logos</button></form>@endif
                </div></details>
                @endif
                @if (bouncer()->hasPermission('leads.create'))
                    <a class="ws-btn is-primary is-sm" href="{{ route('admin.leads.create') }}">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) @lang('workspace::app.opportunities.columns.opportunity')</a>
                @endif
            </div>
        </div>
    </div>

    <div class="ws-pipe-filters">
        @include('workspace::opportunities._filters')
        <div class="ws-pipe-board-tools">
            <span class="ws-board-hidden" data-ws-hidden-note></span>
            <button type="button" class="ws-btn is-ghost is-sm" data-ws-expand-all>Show all stages</button>
            <button type="button" class="ws-btn is-ghost is-sm" data-ws-compact aria-pressed="false">Compact cards</button>
        </div>
    </div>
    @if($isInbound)
        <div class="ws-inbound-note">
            <p><strong>Website leads only.</strong> Every website form lands in New inbound lead. When a lead is ready, use <em>To pipeline</em> to move it into {{ $inboundMain?->name ?? 'the main pipeline' }}, or <em>Close</em> it.</p>
            @if($inboundStrays)
                <form method="POST" action="{{ route('admin.workspace.opportunities.inbound.bring') }}" onsubmit="return confirm('Move {{ $inboundStrays }} untouched website {{ $inboundStrays === 1 ? 'lead' : 'leads' }} from {{ $inboundMain?->name }} onto this board?')">@csrf<button type="submit" class="ws-btn is-sm">Bring in {{ $inboundStrays }} website {{ $inboundStrays === 1 ? 'lead' : 'leads' }} still in {{ $inboundMain?->name }}</button></form>
            @endif
        </div>
    @endif


    <div class="ws-page-body" style="border-top: 1px solid var(--ws-border);">
        <div class="ws-board-bar">
            <p class="ws-board-help">Swipe sideways for stages. Scroll inside a stage for more opportunities.</p>
        </div>
        @php
            $boardEmpty = collect($columns)->sum('count') === 0;
            // House photos for real estate deals (kept from Swarm listings), shown on top of their cards.
            $dealPhotos = \Webkul\Workspace\RealEstate\Swarm::photosForDeals(collect($columns)->flatMap(fn ($c) => collect($c['leads'])->pluck('id'))->all());
        @endphp
        <div class="ws-board" tabindex="0" aria-label="Sales pipeline stages">
            @foreach ($columns as $column)
                @php $stage = $column['stage']; @endphp
                @php
                    // Collapsed by default: empty stages and the closed ones (won, lost, churned, already has a solution).
                    $closedStage = in_array($stage->code, ['won', 'lost']) || preg_match('/\b(won|lost|churn|already has)/i', $stage->name);
                    // A brand-new pipeline shows its open stages, so the board reads as a board and not a row of bars.
                    $collapsed = $boardEmpty ? $closedStage : ($column['count'] === 0 || $closedStage);
                    $firstColumn = $loop->first;
                @endphp
                <section class="ws-col{{ $collapsed ? ' is-collapsed' : '' }}" data-default-collapsed="{{ $collapsed ? 1 : 0 }}" data-stage="{{ $stage->id }}" data-probability="{{ (int) $stage->probability }}" data-count="{{ $column['count'] }}" data-value="{{ (float) $column['value'] }}">
                    <header class="ws-col-head">
                        <button type="button" class="ws-col-toggle" data-ws-col-toggle aria-expanded="{{ $collapsed ? 'false' : 'true' }}" title="Collapse or expand {{ $stage->name }}">{{ $stage->name }} · {{ $column['count'] }}</button>
                        <div class="ws-col-title">
                            <span class="ws-stage-label {{ $stage->code === 'won' ? 'is-won' : ($stage->code === 'lost' ? 'is-lost' : '') }}">{{ $stage->name }}</span>
                            <span class="ws-col-count" data-ws-col-count>{{ $column['count'] }}</span>
                        </div>
                        <div class="ws-col-sum">
                            <span>@lang('workspace::app.opportunities.total-value')</span>
                            <strong data-ws-col-value>{{ $presenter::money($column['value'], true) }}</strong>
                        </div>
                    </header>

                    <div class="ws-col-body">
                        @forelse ($column['leads'] as $lead)
                            @php
                                $organization = $lead->person?->organization;
                                $heading = $organization?->name ?? $lead->title;
                                $rotten = $lead->rotten_days > 0 && ! in_array($stage->code, ['won', 'lost']);
                                $closeOverdue = $lead->expected_close_date && $lead->expected_close_date->isPast() && ! in_array($stage->code, ['won', 'lost']);
                            @endphp
                            @php
                                $prob = (int) ($lead->workspace_probability ?? $stage->probability);
                                $industryKey = $organization ? 'organization:'.$organization->id : ($lead->person_id ? 'person:'.$lead->person_id : 'lead:'.$lead->id);
                                $industryName = $industryAssignments->get($industryKey)?->name;
                                $subParts = array_values(array_filter([$lead->title !== $heading ? $lead->title : null, $lead->person && $lead->person->name !== $heading ? $lead->person->name : null]));
                            @endphp
                            <article class="ws-card ws-deal{{ $stage->code === 'won' ? ' is-won' : ($stage->code === 'lost' ? ' is-lost' : '') }}" style="--ws-prob: {{ $prob }}%" @if ($canEdit) draggable="true" @endif data-id="{{ $lead->id }}" data-value="{{ (float) $lead->lead_value }}" data-url="{{ route('admin.workspace.opportunities.stage', $lead->id) }}">
                                @if ($photo = $dealPhotos[$lead->id] ?? null)<div class="ws-deal-photo"><img src="{{ $photo }}" alt="Photo of {{ $heading }}" loading="lazy" referrerpolicy="no-referrer"></div>@endif
                                <div class="ws-deal-top">
                                    <a class="ws-card-title" href="{{ $organization ? route('admin.workspace.leads.view', [$organization->id,'opportunity'=>$lead->id]) : route('admin.leads.view', $lead->id) }}" draggable="false">
                                        @include('workspace::partials.record-avatar',['avatarType'=>$organization?'organization':'person','avatarId'=>$organization?->id??$lead->person_id,'avatarName'=>$heading,'avatarFallbackType'=>'person','avatarFallbackId'=>$lead->person_id])
                                        <span>{{ $heading }}</span>
                                    </a>
                                    <div class="ws-card-value">{{ $presenter::money($lead->lead_value) }}</div>
                                </div>
                                @if($subParts)<div class="ws-card-sub" title="{{ implode(' · ', $subParts) }}">{{ implode(' · ', $subParts) }}</div>@endif
                                @if($industryName || ($organization && $tagsByOrganization->get($organization->id, collect())->isNotEmpty()))
                                    <div class="ws-labels">@if($industryName)<span class="ws-label is-industry">{{ $industryName }}</span>@endif @if($organization)@foreach($tagsByOrganization->get($organization->id, collect()) as $tag)<span class="ws-label">{{ $tag->label }}</span>@endforeach @endif</div>
                                @endif
                                <div class="ws-deal-meta">
                                    @if ($lead->expected_close_date)
                                        <span class="ws-deal-chip{{ $closeOverdue ? ' is-danger' : '' }}" title="{{ $closeOverdue ? trans('workspace::app.opportunities.close.overdue') : 'Expected close' }}">@include('workspace::partials.icon', ['name' => 'calendar', 'size' => 12]){{ $lead->expected_close_date->format('M j') }}@if($closeOverdue) · overdue @endif</span>
                                    @endif
                                    @if ($rotten && ! $closeOverdue)
                                        <span class="ws-deal-chip is-warn" title="@lang('workspace::app.opportunities.rotten', ['days' => (int) floor($lead->rotten_days)])">@include('workspace::partials.icon', ['name' => 'clock', 'size' => 12]){{ (int) floor($lead->rotten_days) }}d quiet</span>
                                    @endif
                                    @if($lead->user?->image_url)<img class="ws-avatar is-sm is-outline ws-deal-owner" style="object-fit:cover" src="{{ $lead->user->image_url }}" alt="{{ $lead->user->name }}" title="Owner: {{ $lead->user->name }}" loading="lazy">@else<span class="ws-avatar is-sm is-outline ws-deal-owner" title="Owner: {{ $lead->user?->name }}">{{ $presenter::initials($lead->user?->name) }}</span>@endif
                                </div>
                                <div class="ws-deal-prob" title="Win probability"><i></i><span data-ws-prob data-probability-override="{{ $lead->workspace_probability }}">{{ $prob }}%</span></div>
                                <div class="ws-card-actions" aria-label="Actions for {{ $heading }}">
                                    @if($canEdit && $organization)
                                    @php $phone=\Webkul\Workspace\Services\Presenter::first($lead->person?->contact_numbers); @endphp
                                    @if($phone)<button type="button" class="ws-card-action is-call" data-ws-phone-dial="{{ $organization->id }}" data-number="{{ $phone }}" title="Call {{ $lead->person?->name }} at {{ $phone }}">@include('workspace::partials.icon',['name'=>'phone','size'=>15])<span>Call</span></button>@else<span class="ws-card-action is-disabled" title="Add a phone number to this contact">@include('workspace::partials.icon',['name'=>'phone','size'=>15])<span>Call</span></span>@endif
                                    @if(\Webkul\Workspace\Services\Presenter::first($lead->person?->emails))<a class="ws-card-action" title="Email {{ $lead->person?->name }}" href="{{ route('admin.workspace.leads.view',[$organization->id,'opportunity'=>$lead->id,'compose'=>'email']) }}">@include('workspace::partials.icon',['name'=>'mail','size'=>15])<span>Email</span></a>@endif
                                    @foreach(['meeting'=>['calendar','Schedule meeting'],'note'=>['note','Add note'],'lunch'=>['task','Create task']] as $action=>[$icon,$label])<a class="ws-card-action is-icon" aria-label="{{ $label }}" title="{{ $label }}" href="{{ $action==='meeting' ? route('admin.workspace.calendar.index',['organization_id'=>$organization->id]) : route('admin.workspace.leads.view',[$organization->id,'opportunity'=>$lead->id,'compose'=>$action]) }}">@include('workspace::partials.icon',['name'=>$icon,'size'=>15])</a>@endforeach
                                    @endif
                                    @if($canEdit && $isInbound && ! in_array($stage->code, ['won', 'lost']))
                                    <form method="POST" action="{{ route('admin.workspace.opportunities.inbound', $lead->id) }}" class="ws-inline-form">@csrf<input type="hidden" name="to" value="main"><button type="submit" class="ws-card-action" title="Move into {{ $inboundMain?->name ?? 'the main pipeline' }}">@include('workspace::partials.icon',['name'=>'chevrons-right','size'=>15])<span>To pipeline</span></button></form>
                                    <form method="POST" action="{{ route('admin.workspace.opportunities.inbound', $lead->id) }}" class="ws-inline-form" onsubmit="return confirm('Close this inbound lead?')">@csrf<input type="hidden" name="to" value="close"><button type="submit" class="ws-card-action" title="Close this lead"><span>Close</span></button></form>
                                    @endif
                                    @if($canEdit)
                                    <label class="ws-card-action is-icon ws-card-move" title="Move to another stage">@include('workspace::partials.icon',['name'=>'chevrons-right','size'=>15])<select data-ws-move aria-label="Move {{ $heading }} to stage">@foreach($columns as $option)<option value="{{ $option['stage']->id }}" @selected($option['stage']->id === $stage->id)>{{ $option['stage']->name }}</option>@endforeach</select></label>
                                    @endif
                                    @if(!$canEdit || !$organization)
                                    <a class="ws-card-action is-icon is-open" aria-label="Open {{ $heading }}" title="Open lead" href="{{ $organization ? route('admin.workspace.leads.view', [$organization->id,'opportunity'=>$lead->id]) : route('admin.leads.view', $lead->id) }}">@include('workspace::partials.icon', ['name' => 'external', 'size' => 15])</a>
                                    @endif
                                </div>
                            </article>
                        @empty
                            @if ($boardEmpty && $firstColumn && bouncer()->hasPermission('leads.create'))
                                <div class="ws-col-empty ws-board-start">
                                    <strong>Add your first deal</strong>
                                    <span>Deals move left to right as they progress. Drag a card to change its stage.</span>
                                    <a class="ws-btn is-sm" href="{{ route('admin.leads.create') }}">+ New deal</a>
                                </div>
                            @else
                                <div class="ws-col-empty ws-faint" style="text-align: center; padding: 24px 0; font-size: 12.5px;">@lang('workspace::app.opportunities.empty-column')</div>
                            @endif
                        @endforelse

                        @if ($column['count'] > $column['leads']->count())
                            <a class="ws-col-more ws-link" href="{{ route('admin.workspace.opportunities.list', array_merge($filters, ['stage' => $stage->id, 'pipeline' => $pipeline->id])) }}">
                                @lang('workspace::app.opportunities.more', ['count' => $column['count'] - $column['leads']->count()])
                            </a>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>
    </div>
@endsection

@push('styles')
<style>
    .ws-board-start { display: flex; flex-direction: column; gap: 6px; align-items: flex-start; margin: 4px; padding: 14px; border: 1px dashed var(--ws-border-strong, #d0d5dd); border-radius: 12px; font-size: 12.5px; color: var(--ws-muted); }
    .ws-board-start strong { color: var(--ws-text, #14202a); font-size: 13px; }
    .ws-board-start .ws-btn { margin-top: 4px; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    const board = document.querySelector('.ws-board');
    if (!board) return;
    const key = 'ws-cols:{{ $pipeline->id }}';
    const saved = JSON.parse(localStorage.getItem(key) || '{}');
    const cols = [...board.querySelectorAll('.ws-col')];
    const note = document.querySelector('[data-ws-hidden-note]');
    function set(col, collapsed) {
        col.classList.toggle('is-collapsed', collapsed);
        col.querySelector('[data-ws-col-toggle]')?.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }
    function summary() {
        const n = cols.filter((c) => c.classList.contains('is-collapsed')).length;
        if (note) note.textContent = n ? n + ' of ' + cols.length + ' stages folded' : '';
    }
    cols.forEach((col) => { if (col.dataset.stage in saved) set(col, saved[col.dataset.stage]); });
    // Click a stage's name to fold it; click a folded stage to open it again. Remembered per pipeline.
    board.addEventListener('click', (e) => {
        const hit = e.target.closest('[data-ws-col-toggle], .ws-col-head .ws-stage-label');
        const col = hit?.closest('.ws-col');
        if (!col) return;
        set(col, !col.classList.contains('is-collapsed'));
        saved[col.dataset.stage] = col.classList.contains('is-collapsed');
        localStorage.setItem(key, JSON.stringify(saved));
        summary();
    });
    document.querySelector('[data-ws-expand-all]')?.addEventListener('click', () => { cols.forEach((c) => { set(c, false); saved[c.dataset.stage] = false; }); localStorage.setItem(key, JSON.stringify(saved)); summary(); });
    const compact = document.querySelector('[data-ws-compact]');
    const applyCompact = (on) => { board.classList.toggle('is-compact', on); compact?.setAttribute('aria-pressed', on ? 'true' : 'false'); };
    applyCompact(localStorage.getItem('ws-board-compact') === '1');
    compact?.addEventListener('click', () => { const on = !board.classList.contains('is-compact'); localStorage.setItem('ws-board-compact', on ? '1' : '0'); applyCompact(on); });
    summary();
})();
</script>
@endpush

