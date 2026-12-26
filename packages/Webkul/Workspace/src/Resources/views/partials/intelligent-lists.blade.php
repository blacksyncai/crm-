@php
    $savedLists = app(\Webkul\Workspace\Repositories\SmartViewRepository::class)
        ->forUser(auth()->guard('user')->id())->where('entity', $entity);
    $currentList = (int) request('view');
    $baseList = $entity === 'opportunities' ? ['pipeline' => $pipeline->id] : [];
@endphp
<nav class="ws-channel-tabs" aria-label="Intelligent Lists" style="max-width:100%;align-items:center;flex-wrap:nowrap;overflow:auto;white-space:nowrap">
    <a href="{{ route('admin.workspace.intelligent.index') }}"><strong>Intelligent Lists ↗</strong></a>
    <a href="{{ route(request()->route()->getName(), $baseList) }}" @class(['is-active'=>!$currentList && !request('focus')])>All {{ $entity }}</a>
    @if($entity === 'leads')
        @foreach(['due'=>'Follow-up due', 'hot'=>'Score 80+', 'untouched'=>'No profile contact · 24h+'] as $key=>$label)
            <a href="{{ route('admin.workspace.leads.index', ['focus'=>$key]) }}" @class(['is-active'=>!$currentList && request('focus')===$key])>{{ $label }}</a>
        @endforeach
    @endif
    @foreach($savedLists as $saved)
        <a href="{{ $saved->url() }}" @class(['is-active'=>$currentList === (int) $saved->id])>{{ $saved->name }}</a>
    @endforeach
    @if(bouncer()->hasPermission('workspace.smart_views'))
        <button type="button" class="ws-btn is-sm" data-ws-open="ws-save-view">+ Save list</button>
    @endif
    <button type="button" class="ws-btn is-sm is-ghost" data-copy-filters title="Share these filters with a teammate. Their access permissions still apply.">Copy filter link</button>
</nav>
