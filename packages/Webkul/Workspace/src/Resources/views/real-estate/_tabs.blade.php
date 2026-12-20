<nav class="ws-lead-views re-tabs" aria-label="Real Estate">
    <a href="{{ route('admin.workspace.real_estate.index') }}" @if(request()->routeIs('admin.workspace.real_estate.index')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'globe', 'size' => 14])Explore</a>
    @if(request()->routeIs('admin.workspace.real_estate.analyze'))<a href="{{ url()->current() }}" aria-current="page">@include('workspace::partials.icon', ['name' => 'dollar', 'size' => 14])Deal analysis</a>@endif
    @if(bouncer()->hasPermission('workspace.real_estate.settings'))<a href="{{ route('admin.workspace.real_estate.settings') }}" @if(request()->routeIs('admin.workspace.real_estate.settings')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'plug', 'size' => 14])Data sources</a>@endif
</nav>
