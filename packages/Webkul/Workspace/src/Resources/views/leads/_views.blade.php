@php
    $lvPipeline = isset($pipeline) ? ['pipeline' => $pipeline->id] + request()->only(['owner', 'close', 'industry', 'channel', 'q']) : [];
    $lvTabs = [
        ['Board', route('admin.workspace.opportunities.index', $lvPipeline), request()->routeIs('admin.workspace.opportunities.index'), 'columns'],
        ['List', route('admin.workspace.opportunities.list', $lvPipeline), request()->routeIs('admin.workspace.opportunities.list'), 'list'],
        ['Leads', route('admin.workspace.leads.index'), request()->routeIs('admin.workspace.leads.index'), 'users'],
    ];
@endphp
<div style="display:flex;align-items:center;flex-wrap:wrap;gap:10px;max-width:100%">
@if(isset($pipeline))
    <details class="ws-menu" style="position:relative;max-width:100%" data-pipeline-picker>
        <summary class="ws-btn" aria-label="Switch pipeline, currently {{ $pipeline->name }}">
            @include('workspace::partials.icon', ['name'=>'columns','size'=>15])
            <strong style="max-width:min(54vw,280px);overflow:hidden;white-space:nowrap;text-overflow:ellipsis">{{ $pipeline->name }}</strong>
            @include('workspace::partials.icon', ['name'=>'chevron-down','size'=>14])
        </summary>
        <div class="ws-menu-list" style="display:block;position:absolute;left:0;top:calc(100% + 6px);z-index:45;min-width:min(260px,78vw);max-height:55vh;overflow:auto">
            @foreach($pipelines as $option)
                <a class="ws-menu-item" href="{{ route(request()->route()->getName(), ['pipeline'=>$option->id] + request()->only(['owner','close','industry','q'])) }}" @if($pipeline->id == $option->id) aria-current="true" @endif>
                    {{ $option->name }} {{ $pipeline->id == $option->id ? '✓' : '' }}
                </a>
            @endforeach
            @if(bouncer()->hasPermission('workspace.settings'))
                <a class="ws-menu-item" style="border-top:1px solid var(--ws-border)" href="{{ route('admin.workspace.pipelines.index', ['new'=>1]) }}">+ New pipeline</a>
                <a class="ws-menu-item" href="{{ route('admin.workspace.pipelines.index', ['pipeline'=>$pipeline->id]) }}">Manage pipeline</a>
            @endif
        </div>
    </details>
@endif
<nav style="margin:0" class="ws-lead-views" aria-label="Lead views">@foreach($lvTabs as [$label, $url, $active, $icon])<a href="{{ $url }}" @if($active) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => $icon, 'size' => 14]){{ $label }}</a>@endforeach</nav>
</div>
