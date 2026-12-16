@php
    $cwKind = request()->route('kind');
    $cwPrimary = [
        ['Dashboard', route('admin.dashboard.index'), 'chart', $is('admin.dashboard.*'), 'dashboard'],
        ['Leads', route('admin.workspace.leads.index'), 'users', $is('admin.workspace.leads.*'), 'workspace'],
        ['Dialer', route('admin.workspace.parallel.index'), 'phone', $is('admin.workspace.parallel.*'), 'workspace.edit'],
        ['Pipeline', route('admin.workspace.opportunities.index'), 'columns', $is('admin.workspace.opportunities.*'), 'workspace'],
        ['Inbox', route('admin.workspace.inbox.index'), 'inbox', $is('admin.workspace.inbox.*'), 'workspace'],
        ['Tasks', route('admin.workspace.tasks.index'), 'task', $is('admin.workspace.tasks.*'), 'workspace'],
        ['Intelligence', route('admin.workspace.blacksync.index'), 'sparkles', $is('admin.workspace.blacksync.*'), 'workspace'],
        ['Customers', route('admin.workspace.customers.index'), 'users', $is('admin.workspace.customers.*'), 'workspace'],
        ['Workflows', route('admin.workspace.platform.index', 'workflow'), 'bolt', $cwKind === 'workflow', 'workspace'],
        ['Voice agents', route('admin.workspace.native.index'), 'phone', $is('admin.workspace.native.*'), 'workspace'],
        ['Connections', route('admin.workspace.mailboxes.index'), 'plug', $is('admin.workspace.mailboxes.*'), 'workspace'],
    ];
    $cwExtra = [
        ['Industries', route('admin.workspace.industries.index'), 'layers', $is('admin.workspace.industries.*'), 'workspace'],
        ['Calendar', route('admin.workspace.calendar.index'), 'calendar', $is('admin.workspace.calendar.*'), 'workspace'],
        ['Revenue', route('admin.workspace.revenue.index'), 'chart', $is('admin.workspace.revenue.*'), 'workspace.finance'],
        ['Contacts', route('admin.workspace.contacts.index'), 'user', $is('admin.workspace.contacts.*'), 'workspace'],
        ['Activities', route('admin.workspace.activities.index'), 'calendar', $is('admin.workspace.activities.*'), 'workspace'],
        ['Conversations', route('admin.workspace.conversations.index'), 'chat', $is('admin.workspace.conversations.*'), 'workspace'],
        ['Client tickets', route('admin.workspace.platform.index', 'ticket'), 'chat', $cwKind === 'ticket', 'workspace'],
        ['Custom objects', route('admin.workspace.platform.index', 'object'), 'layers', in_array($cwKind, ['object','object_schema']), 'workspace'],
        ['Quotes', route('admin.quotes.index'), 'file', $is('admin.quotes.*'), 'quotes'],
        ['Resources', route('admin.products.index'), 'layers', $is('admin.products.*'), 'products'],
        ['Reports', route('admin.workspace.reports.index'), 'chart', $is('admin.workspace.reports.*'), 'workspace'],
        ['Team', route('admin.workspace.settings.team.index'), 'users', $is('admin.workspace.settings.team.*'), 'workspace.team'],
        ['ChatGPT & Claude', route('admin.workspace.mcp.index'), 'sparkles', $is('admin.workspace.mcp.*'), 'workspace'],
        ['Notifications', route('admin.workspace.notifications.index'), 'bell', $is('admin.workspace.notifications.*'), 'workspace'],
        ['Settings', route('admin.workspace.settings.index'), 'settings', $is('admin.workspace.settings.*'), 'workspace'],
    ];
    $cwPages = collect(array_merge($cwPrimary, $cwExtra))->keyBy(fn ($item) => $item[0]);
    $cwDock = collect(['Dialer', 'Tasks', 'Pipeline', 'Leads', 'Inbox', 'Customers', 'Reports', 'Settings'])->map(fn ($label) => $cwPages[$label])->all();
@endphp
<header class="cw-header">
    <a href="{{ bouncer()->hasPermission('dashboard') ? route('admin.dashboard.index') : route('admin.workspace.inbox.index') }}" class="cw-brand"><img src="{{ asset('branding/blacksync-icon.svg') }}" width="40" height="40" alt="BlackSync"><span><b>BlackSync</b><small>Your sales workspace</small></span></a>
    <nav class="cw-primary" aria-label="Primary">@foreach($cwPrimary as [$label,$url,$icon,$active,$permission])@if(bouncer()->hasPermission($permission))<a href="{{ $url }}" @if($active) aria-current="page" @endif>{{ $label }}</a>@endif
    @endforeach</nav>
    <div class="cw-header-actions">
        <button type="button" class="cw-icon-button" data-ws-search aria-label="Search CRM">@include('workspace::partials.icon',['name'=>'search','size'=>17])</button>
        @include('workspace::partials.corbel-phone')
        @include('workspace::partials.corbel-bell')
        @if(bouncer()->hasPermission('workspace.edit'))<button class="cw-icon-button" type="button" data-ws-open="ws-new-lead" aria-label="New lead">@include('workspace::partials.icon',['name'=>'plus','size'=>18])</button>@endif
        <div class="ws-menu"><button class="cw-avatar" type="button" data-ws-menu-toggle aria-label="Your account">{{ $presenter::initials($wsUser->name) }}</button><div class="ws-menu-list is-right"><div class="cw-account-name"><strong>{{ $wsUser->name }}</strong><small>{{ $wsUser->email }}</small></div><a class="ws-menu-item" href="{{ route('admin.workspace.settings.index') }}">Settings</a>@if(session('clerk.session_id'))<a class="ws-menu-item" href="{{ route('admin.workspace.clerk.account') }}">Sign-in & MFA</a>@endif
@if(bouncer()->hasPermission('workspace.team'))<a class="ws-menu-item" href="{{ route('admin.workspace.settings.team.index') }}">Team</a>@endif<form method="POST" action="{{ session('clerk.session_id') ? route('admin.workspace.clerk.logout') : route('admin.session.destroy') }}">@csrf @unless(session('clerk.session_id')) @method('DELETE') @endunless<button class="ws-menu-item" type="submit">Sign out</button></form></div></div>
    </div>
</header>
<nav class="cw-dock" aria-label="Workspace and tools">
    @foreach($cwDock as [$label,$url,$icon,$active,$permission])@if(bouncer()->hasPermission($permission))<a href="{{ $url }}" class="cw-dock-button" aria-label="{{ $label }}" @if($active) aria-current="page" @endif>@include('workspace::partials.icon',['name'=>$icon,'size'=>18])<span>{{ $label }}</span></a>@endif
    @endforeach
    <span class="cw-dock-rule"></span>
    <button class="cw-dock-button" type="button" data-corbel-more aria-label="Change appearance" aria-expanded="false" aria-controls="cw-more-panel">@include('workspace::partials.icon',['name'=>'more','size'=>18])<span>More & appearance</span></button>
    <button class="cw-dock-button" type="button" data-corbel-theme aria-label="Use dark theme"><span data-corbel-theme-icon>☾</span><span>Theme</span></button>
</nav>
<div class="cw-more-shade" data-corbel-close hidden></div>
<section class="cw-more-panel" id="cw-more-panel" role="dialog" aria-modal="true" aria-label="More pages and appearance" hidden>
    <header><div><h2>Your workspace</h2><p>Everything in one place.</p></div><button class="cw-icon-button" type="button" data-corbel-close aria-label="Close appearance">@include('workspace::partials.icon',['name'=>'x','size'=>18])</button></header>
    <nav aria-label="All workspace pages">@foreach(array_merge($cwPrimary,$cwExtra) as [$label,$url,$icon,$active,$permission])@if(bouncer()->hasPermission($permission))<a href="{{ $url }}" @if($active) aria-current="page" @endif>@include('workspace::partials.icon',['name'=>$icon,'size'=>15]){{ $label }}</a>@endif
    @endforeach</nav>
    @if($wsSmartViews->isNotEmpty())<h3>Pinned views</h3><div class="cw-pinned">@foreach($wsSmartViews as $smartView)<div><a href="{{ $smartView->url() }}">{{ $smartView->name }}</a><form method="POST" action="{{ route('admin.workspace.smart_views.delete',$smartView->id) }}">@csrf @method('DELETE')<button type="submit" class="ws-btn is-ghost is-icon" aria-label="Unpin {{ $smartView->name }}">×</button></form></div>@endforeach</div>@endif
    <a class="cw-more-help" href="https://www.blacksync.ai" target="_blank" rel="noopener noreferrer">Help & resources ↗</a>
    <h3>Appearance</h3><p class="cw-more-help">Your palette follows you across the CRM.</p><div class="cw-palettes">@foreach(['mono'=>'Mono','pastel'=>'Pastel','ocean'=>'Ocean','sage'=>'Sage'] as $palette=>$label)<button type="button" data-corbel-palette="{{ $palette }}" aria-pressed="false"><i class="is-{{ $palette }}"></i>{{ $label }}</button>@endforeach</div>
</section>
