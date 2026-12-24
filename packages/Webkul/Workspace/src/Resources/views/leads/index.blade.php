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
            <div class="ws-page-actions"><details class="ws-menu ws-desk-only"><summary class="ws-btn is-sm">Columns</summary><div class="ws-menu-list" style="display:block;min-width:220px" data-lead-column-controls></div></details>@if(bouncer()->hasPermission('workspace.export'))<a class="ws-btn is-sm ws-desk-only" href="{{ route('admin.workspace.leads.export',request()->query()) }}">Export filtered CSV</a>@endif
                @if (bouncer()->hasPermission('workspace.smart_views'))
                    <button type="button" class="ws-btn is-sm ws-desk-only" data-ws-open="ws-save-view">@include('workspace::partials.icon', ['name' => 'pin', 'size' => 14]) @lang('workspace::app.leads.save-as')</button>
                @endif
                @if ($canEdit)
                    <button type="button" class="ws-btn is-primary is-sm" data-ws-open="ws-new-lead">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) @lang('workspace::app.nav.new-lead')</button>
                @endif
            </div>
        </div>
        @unless($smartView)@include('workspace::leads._views')@endunless
    </div>

    @php
        $wsActiveFilters = collect(request()->except(['page', 'sort', 'direction', 'view', 'q']))->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])->count();
    @endphp
    <button type="button" class="ws-btn is-sm ws-mobile-filters" aria-expanded="false" onclick="const open=this.getAttribute('aria-expanded')!=='true';this.setAttribute('aria-expanded',open);document.querySelectorAll('[data-ws-lead-filters]').forEach(el=>el.classList.toggle('is-open',open))">@include('workspace::partials.icon', ['name' => 'filter', 'size' => 14]) Filters{{ $wsActiveFilters ? ' ('.$wsActiveFilters.')' : '' }}</button>
    <form method="GET" class="ws-toolbar ws-lead-toolbar" data-ws-autosubmit data-ws-lead-filters>
        <select class="ws-select" name="industry" aria-label="Industry"><option value="">All industries</option><option value="unclassified" @selected(request('industry')==='unclassified')>Unclassified</option>@foreach($industries as $item)<option value="{{ $item->id }}" @selected(request('industry')==$item->id)>{{ $item->name }}</option>@endforeach</select>
        @if (request('channel'))<input type="hidden" name="channel" value="{{ request('channel') }}">@endif
        @if (request('view'))<input type="hidden" name="view" value="{{ request('view') }}">@endif
        @if (request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="direction" value="{{ $direction }}">@endif

        <select class="ws-select" name="tag" aria-label="Filter by tag"><option value="">All tags</option>@foreach($labelOptions as $label)<option value="{{ $label }}" @selected(($filters['tag']??'')===$label)>{{ $label }}</option>@endforeach</select>
        <details class="ws-menu"><summary class="ws-btn is-sm">@include('workspace::partials.icon', ['name' => 'filter', 'size' => 13]) {{ count((array)request('source',[])) ? 'Source: '.count((array)request('source',[])).' selected' : 'Any source' }}</summary><div class="ws-menu-list" style="display:block;max-height:320px;overflow:auto;min-width:260px">@foreach($acquisitionSources as $source)<label class="ws-menu-item"><input type="checkbox" name="source[]" value="{{ $source->id }}" data-ws-defer @checked(in_array((string)$source->id,array_map('strval',(array)request('source',[]))))> {{ $source->label }}</label>@endforeach<button class="ws-btn is-primary is-sm" type="submit">Apply sources</button><a class="ws-btn is-sm" href="{{ request()->fullUrlWithQuery(['source'=>null,'page'=>null]) }}">Clear sources</a></div></details>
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

    <details class="ws-section ws-lead-more" data-ws-lead-filters style="margin:0 0 12px"><summary class="ws-lead-more-toggle">@include('workspace::partials.icon', ['name' => 'filter', 'size' => 13]) More filters</summary><form class="ws-toolbar" method="GET">@foreach(request()->except(['page','acquired_from','acquired_to','contacted_before','followup_before','score_min','product_interest','lifecycle']) as $key=>$value)@foreach(is_array($value)?$value:[$value] as $part)<input type="hidden" name="{{ $key }}{{ is_array($value)?'[]':'' }}" value="{{ $part }}">@endforeach @endforeach
    @foreach(['acquired_from'=>'Acquired from','acquired_to'=>'Acquired through','contacted_before'=>'Last contacted before','followup_before'=>'Follow-up due before'] as $key=>$label)<label class="ws-field">{{ $label }}<input class="ws-input" type="date" name="{{ $key }}" value="{{ request($key) }}"></label>@endforeach
    <label class="ws-field">Minimum score<input class="ws-input" type="number" min="0" max="100" name="score_min" value="{{ request('score_min') }}"></label><label class="ws-field">Product interest<input class="ws-input" name="product_interest" value="{{ request('product_interest') }}"></label><label class="ws-field">Lifecycle<select class="ws-select" name="lifecycle"><option value="">All lifecycle states</option>@foreach(['prospect','qualified','customer','nurture','lost','trial','onboarding'] as $state)<option @selected(request('lifecycle')===$state)>{{ $state }}</option>@endforeach</select></label><button class="ws-btn" type="submit">Apply filters</button></form></details>
    <nav class="ws-channel-tabs" aria-label="Inbound or outbound">
        @php $wsChannel = request('channel'); @endphp
        <a href="{{ request()->fullUrlWithQuery(['channel' => null, 'page' => null]) }}" @class(['is-active' => ! $wsChannel])>All <b>{{ number_format($channelCounts->sum()) }}</b></a>
        @foreach (\Webkul\Workspace\Services\LeadInsights::CHANNELS as $key => $label)
            <a href="{{ request()->fullUrlWithQuery(['channel' => $key, 'page' => null]) }}" @class(['is-active' => $wsChannel === $key]) title="{{ $key === 'unknown' ? 'No first touch found yet in calls, emails or forms' : ($key === 'inbound' ? 'They came to us first: website form, booking, inbound call or their email' : 'We reached out first: AI or dialer call, or our email') }}">{{ $label }} <b>{{ number_format($channelCounts->get($key, 0)) }}</b></a>
        @endforeach
    </nav>

    <div class="ws-page-body">
        @if ($canEdit)
            <div class="ws-select-bar" data-ws-select-bar style="border-top: 1px solid var(--ws-border);">
                <span data-ws-selected-label data-default="{{ trans('workspace::app.leads.count', ['count' => number_format($organizations->total())]) }}">@lang('workspace::app.leads.count', ['count' => number_format($organizations->total())])</span>
                <div class="ws-bulk"><button type="button" class="ws-btn is-sm" data-ws-open="ws-bulk-leads">Edit selected leads</button>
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
                    <th>Lead Source</th><th>@lang('workspace::app.leads.columns.contacts')</th>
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
                            @include('workspace::partials.record-avatar',['avatarType'=>'organization','avatarId'=>$organization->id,'avatarName'=>$organization->name])<a class="ws-link" href="{{ route('admin.workspace.leads.view', $organization->id) }}">{{ $organization->name }}</a><br><a class="ws-muted ws-lead-industry" href="{{ route('admin.workspace.industries.show', $industryMap->get($organization->id)?->id ?? 'unclassified') }}">{{ $industryMap->get($organization->id)?->name ?? 'Unclassified' }}</a>
                        </td>
                        <td class="ws-nowrap">
                            @if ($phone)<a href="tel:{{ $phone }}" class="ws-btn is-ghost is-sm is-icon" title="{{ $phone }}">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 14])</a>@endif
                            @if ($email)<a href="mailto:{{ $email }}" class="ws-btn is-ghost is-sm is-icon" title="{{ $email }}">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14])</a>@endif
                        </td>
                        @php $wsProfile = $leadProfiles->get($organization->id); @endphp
                        <td class="ws-channel-cell">@if (in_array($wsProfile?->channel, ['inbound', 'outbound']))<span class="ws-channel is-{{ $wsProfile->channel }}" title="{{ $wsProfile->channel_reason }}">{{ ucfirst($wsProfile->channel) }}</span>@endif<span class="ws-muted">{{ $acquisitionSources->firstWhere('id', $wsProfile?->original_source_id)?->label ?? 'Unknown' }}</span></td>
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
                    @if (! request()->filled('q') && ! $wsActiveFilters && ! \Webkul\Contact\Models\Organization::query()->exists())
                        <tr><td colspan="8"><div class="ws-empty ws-first-run">
                            <h3>No leads yet</h3>
                            <p>Leads are the companies you sell to. Add one by hand, import a spreadsheet, or connect your email and BlackSync calls so they arrive on their own.</p>
                            <div class="ws-first-run-actions">
                                @if (bouncer()->hasPermission('workspace.edit'))<button type="button" class="ws-btn is-primary is-sm" data-ws-open="ws-new-lead">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) New lead</button>@endif
                                @if (bouncer()->hasPermission('settings.data_transfer.imports.create'))<a class="ws-btn is-sm" href="{{ route('admin.settings.data_transfer.imports.create') }}">Import CSV</a>@endif
                                <a class="ws-btn is-sm" href="{{ route('admin.workspace.mailboxes.index') }}">Connect email</a>
                            </div>
                        </div></td></tr>
                    @else
                        <tr><td colspan="8"><div class="ws-empty"><p>@lang('workspace::app.leads.empty')</p>@if ($wsActiveFilters || request()->filled('q'))<p><a href="{{ route('admin.workspace.leads.index') }}">Clear filters</a></p>@endif</div></td></tr>
                    @endif
                @endforelse
            </tbody>
        </table>

        @include('workspace::partials.pagination', ['paginator' => $organizations])
    </div>

    @include('workspace::partials.save-view', ['entity' => 'leads'])
@if($canEdit)<div class="ws-modal-backdrop" id="ws-bulk-leads" hidden><form class="ws-modal" method="POST" action="{{ route('admin.workspace.leads.bulk') }}" data-lead-bulk>@csrf<div class="ws-modal-head"><h2 data-lead-bulk-title>Edit selected leads</h2><button class="ws-btn" type="button" data-ws-close>Close</button></div><div class="ws-modal-body"><div data-lead-bulk-ids hidden></div><p class="ws-muted">Applies to selected companies. Pipeline changes move their visible open opportunities to the first stage; won and lost opportunities stay intact.</p><label class="ws-field">Owner<select class="ws-select" name="owner_id"><option value="">Keep owner</option>@foreach($bulkOwners as $owner)<option value="{{ $owner->id }}">{{ $owner->name }}</option>@endforeach</select></label><label class="ws-field">Add tags<input class="ws-input" name="tags" placeholder="Comma separated"></label><label class="ws-field">Pipeline<select class="ws-select" name="pipeline_id"><option value="">Keep pipeline</option>@foreach($bulkPipelines as $pipeline)<option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>@endforeach</select></label></div><div class="ws-modal-foot"><button class="ws-btn is-primary" type="submit" data-lead-bulk-apply>Apply to selected</button></div></form></div>
<script>document.addEventListener('click',e=>{if(!e.target.closest('[data-ws-open="ws-bulk-leads"]'))return;const n=document.querySelectorAll('[data-ws-check]:checked').length,w=n===1?'lead':'leads';const t=document.querySelector('[data-lead-bulk-title]'),b=document.querySelector('[data-lead-bulk-apply]');if(t)t.textContent=n?`Edit ${n} selected ${w}`:'Edit selected leads';if(b)b.textContent=n?`Apply to ${n} ${w}`:'Apply to selected'},true);</script>@endif
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{const table=document.querySelector('.ws-page-body .ws-table'),controls=document.querySelector('[data-lead-column-controls]');if(table&&controls){const key='crm-lead-columns-{{ auth()->guard('user')->id() }}';let hidden=[];try{hidden=JSON.parse(localStorage.getItem(key)||'[]')}catch{}const set=(index,on)=>table.querySelectorAll('tr').forEach(row=>{if(row.children.length>1&&row.children[index])row.children[index].style.display=on?'':'none'});[...table.querySelectorAll('thead th')].forEach((th,index)=>{const name=th.textContent.trim();if(!name)return;const label=document.createElement('label');label.className='ws-menu-item';const check=document.createElement('input');check.type='checkbox';check.checked=!hidden.includes(index);set(index,check.checked);check.addEventListener('change',()=>{set(index,check.checked);hidden=hidden.filter(x=>x!==index);if(!check.checked)hidden.push(index);localStorage.setItem(key,JSON.stringify(hidden))});label.append(check,document.createTextNode(' '+name));controls.append(label)})}document.querySelector('[data-lead-bulk]')?.addEventListener('submit',e=>{const ids=[...document.querySelectorAll('[data-ws-check]:checked')].map(x=>x.value);if(!ids.length){e.preventDefault();window.ws?.toast?.('Select at least one lead.','error');return}const box=e.target.querySelector('[data-lead-bulk-ids]');box.replaceChildren();ids.forEach(id=>{const input=document.createElement('input');input.type='hidden';input.name='ids[]';input.value=id;box.append(input)})})});
</script>
@endpush
