{{-- One "Leads" area: every lead, the pipeline board and the deals table. --}}
@php
    $lvPipeline = isset($pipeline) && $pipeline ? ['pipeline' => $pipeline->id] : [];
    $lvTabs = [
        ['All leads', route('admin.workspace.leads.index'), request()->routeIs('admin.workspace.leads.index'), 'users'],
        ['Pipeline', route('admin.workspace.opportunities.index', $lvPipeline), request()->routeIs('admin.workspace.opportunities.index'), 'columns'],
        ['Opportunities', route('admin.workspace.opportunities.list', $lvPipeline), request()->routeIs('admin.workspace.opportunities.list'), 'list'],
    ];
@endphp
<nav class="ws-lead-views" aria-label="Lead views">@foreach($lvTabs as [$label, $url, $active, $icon])<a href="{{ $url }}" @if($active) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => $icon, 'size' => 14]){{ $label }}</a>@endforeach</nav>
