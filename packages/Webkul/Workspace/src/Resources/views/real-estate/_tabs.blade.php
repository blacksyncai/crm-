<nav class="ws-lead-views re-tabs" aria-label="Real Estate">
    <a href="{{ route('admin.workspace.real_estate.index') }}" @if(request()->routeIs('admin.workspace.real_estate.index')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'globe', 'size' => 14])Explore</a>
    @if(\Webkul\Workspace\RealEstate\Wholesaling::enabled())
        <a href="{{ route('admin.workspace.real_estate.swarm') }}" @if(request()->routeIs('admin.workspace.real_estate.swarm')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'bolt', 'size' => 14])Swarm</a>
        <a href="{{ route('admin.workspace.real_estate.land') }}" @if(request()->routeIs('admin.workspace.real_estate.land*')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'layers', 'size' => 14])Land</a>
        <a href="{{ route('admin.workspace.real_estate.wholesale') }}" @if(request()->routeIs('admin.workspace.real_estate.wholesale')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'dollar', 'size' => 14])Wholesale deals</a>
        <a href="{{ route('admin.workspace.real_estate.buyers') }}" @if(request()->routeIs('admin.workspace.real_estate.buyers')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'users', 'size' => 14])Cash buyers</a>
        <a href="{{ route('admin.workspace.real_estate.scout') }}" @if(request()->routeIs('admin.workspace.real_estate.scout')) aria-current="page" @endif>@include('workspace::partials.icon', ['name' => 'pin', 'size' => 14])Field Scout</a>
    @endif
    @if(request()->routeIs('admin.workspace.real_estate.analyze'))<a href="{{ url()->current() }}" aria-current="page">@include('workspace::partials.icon', ['name' => 'dollar', 'size' => 14])Deal analysis</a>@endif
</nav>
