@php
    $cwKind = request()->route('kind');
    $cwLeadsActive = $is('admin.workspace.leads.*') || $is('admin.workspace.opportunities.*');
    // One navigation: these are the sidebar (and, on phones, the bottom bar). Everything else lives under More.
    // [label, url, icon, active, permission, shown on phones]
    $cwPrimary = [
        ['Home', route('admin.dashboard.index'), 'panel', $is('admin.dashboard.*'), 'dashboard', true],
        ['Inbox', route('admin.workspace.inbox.index'), 'inbox', $is('admin.workspace.inbox.*'), 'workspace', true],
        ['Opportunities', route('admin.workspace.opportunities.index'), 'columns', $cwLeadsActive, 'workspace', true, 'Deals'],
        ['Conversations', route('admin.workspace.conversations.index'), 'chat', $is('admin.workspace.conversations.*'), 'workspace', false],
        ...(config('workspace.real_estate.enabled') ? [['Real Estate', route('admin.workspace.real_estate.index'), 'globe', $is('admin.workspace.real_estate.*'), 'workspace.real_estate', false]] : []),
        ['Tasks', route('admin.workspace.tasks.index'), 'task', $is('admin.workspace.tasks.*'), 'workspace', true],
        ['Follow-ups', route('admin.workspace.sequences.index'), 'bolt', $is('admin.workspace.sequences.*'), 'workspace', false],
        ['Dialer', route('admin.workspace.parallel.index'), 'phone', $is('admin.workspace.parallel.*'), 'workspace.edit', true],
        ['Customers', route('admin.workspace.customers.index'), 'users', $is('admin.workspace.customers.*'), 'workspace', false],
        ['Calendar', route('admin.workspace.calendar.index'), 'calendar', $is('admin.workspace.calendar.*'), 'workspace', false],
        ['Reports', route('admin.workspace.reports.index'), 'chart', $is('admin.workspace.reports.*'), 'workspace', false],
    ];
    $cwExtra = [
        ['Voice agents', route('admin.workspace.native.index'), 'phone', $is('admin.workspace.native.*'), 'workspace'],
        ['Intelligence', route('admin.workspace.blacksync.index'), 'sparkles', $is('admin.workspace.blacksync.*'), 'workspace'],
        ['Workflows', route('admin.workspace.platform.index', 'workflow'), 'bolt', $cwKind === 'workflow', 'workspace'],
        ['Email & calling', route('admin.workspace.mailboxes.index'), 'plug', $is('admin.workspace.mailboxes.*'), 'workspace'],
        ['Industries', route('admin.workspace.industries.index'), 'layers', $is('admin.workspace.industries.*'), 'workspace'],
        ['Revenue', route('admin.workspace.revenue.index'), 'chart', $is('admin.workspace.revenue.*'), 'workspace.finance'],
        ['Contacts', route('admin.workspace.contacts.index'), 'user', $is('admin.workspace.contacts.*'), 'workspace'],
        ['Activities', route('admin.workspace.activities.index'), 'calendar', $is('admin.workspace.activities.*'), 'workspace'],
        ['Client tickets', route('admin.workspace.platform.index', 'ticket'), 'chat', $cwKind === 'ticket', 'workspace'],
        ['Custom objects', route('admin.workspace.platform.index', 'object'), 'layers', in_array($cwKind, ['object','object_schema']), 'workspace'],
        ['Quotes', route('admin.quotes.index'), 'file', $is('admin.quotes.*'), 'quotes'],
        ['Resources', route('admin.products.index'), 'layers', $is('admin.products.*'), 'products'],
        ['Team', route('admin.workspace.settings.team.index'), 'users', $is('admin.workspace.settings.team.*'), 'workspace.team'],
        ['ChatGPT & Claude', route('admin.workspace.mcp.index'), 'sparkles', $is('admin.workspace.mcp.*'), 'workspace'],
        ['Notifications', route('admin.workspace.notifications.index'), 'bell', $is('admin.workspace.notifications.*'), 'workspace'],
    ];
    // Every pipeline, listed under Opportunities in the sidebar so one click opens its board.
    $cwPipelines = bouncer()->hasPermission('workspace') ? \Webkul\Lead\Models\Pipeline::query()->orderBy('name')->get(['id', 'name']) : collect();
    $cwPipelineCounts = $cwPipelines->isNotEmpty() ? \Illuminate\Support\Facades\DB::table('leads')->join('lead_pipeline_stages as st', 'st.id', '=', 'leads.lead_pipeline_stage_id')->whereNotIn('st.code', ['won', 'lost'])->whereIn('leads.lead_pipeline_id', $cwPipelines->pluck('id'))->selectRaw('leads.lead_pipeline_id as p, count(*) as n')->groupBy('leads.lead_pipeline_id')->pluck('n', 'p') : collect();
    $cwPipelineNow = (int) (isset($pipeline) && is_object($pipeline) && isset($pipeline->id) ? $pipeline->id : request('pipeline'));
    $cwSettings = ['Settings', route('admin.workspace.settings.index'), 'settings', $is('admin.workspace.settings.*'), 'workspace'];
@endphp
<header class="cw-header">
    <a href="{{ bouncer()->hasPermission('dashboard') ? route('admin.dashboard.index') : route('admin.workspace.inbox.index') }}" class="cw-brand"><img src="{{ asset('branding/blacksync-icon.svg') }}" width="40" height="40" alt="BlackSync"><span><b>BlackSync</b><small>Your sales workspace</small></span></a>
    <button type="button" class="cw-search" data-ws-search>@include('workspace::partials.icon',['name'=>'search','size'=>16])<span>Search leads, people and deals</span><kbd>/</kbd></button>
    <div class="cw-header-actions">
        <button type="button" class="cw-icon-button cw-search-icon" data-ws-search aria-label="Search CRM">@include('workspace::partials.icon',['name'=>'search','size'=>17])</button>
        <button type="button" class="cw-icon-button cw-agent-head" onclick="window.dispatchEvent(new Event('ws-agent-open'))" aria-label="Open Jarvis">@include('workspace::partials.icon',['name'=>'sparkles','size'=>17])</button>
        @include('workspace::partials.corbel-phone')
        @include('workspace::partials.corbel-bell')
        @if(bouncer()->hasPermission('workspace.edit'))<button class="cw-icon-button" type="button" data-ws-open="ws-new-lead" aria-label="New lead">@include('workspace::partials.icon',['name'=>'plus','size'=>18])</button>@endif
        <div class="ws-menu"><button class="cw-avatar" type="button" data-ws-menu-toggle aria-label="Your account">{{ $presenter::initials($wsUser->name) }}</button><div class="ws-menu-list is-right"><div class="cw-account-name"><strong>{{ $wsUser->name }}</strong><small>{{ $wsUser->email }}</small></div><a class="ws-menu-item" href="{{ route('admin.workspace.settings.index') }}">Settings</a>@if(session('clerk.session_id'))<a class="ws-menu-item" href="{{ route('admin.workspace.clerk.account') }}">Sign-in & MFA</a>@endif
@if(bouncer()->hasPermission('workspace.team'))<a class="ws-menu-item" href="{{ route('admin.workspace.settings.team.index') }}">Team</a>@endif<form method="POST" action="{{ session('clerk.session_id') ? route('admin.workspace.clerk.logout') : route('admin.session.destroy') }}">@csrf @unless(session('clerk.session_id')) @method('DELETE') @endunless<button class="ws-menu-item" type="submit">Sign out</button></form></div></div>
    </div>
</header>
<nav class="cw-dock" aria-label="Main">
    @foreach($cwPrimary as $cwItem)@php [$label,$url,$icon,$active,$permission,$phone] = $cwItem; $short = $cwItem[6] ?? null; @endphp
    @if(bouncer()->hasPermission($permission))<a href="{{ $url }}" class="cw-dock-button @unless($phone) is-desk @endunless" @if($active) aria-current="page" @endif>@include('workspace::partials.icon',['name'=>$icon,'size'=>18])<span @if($short) data-short="{{ $short }}" @endif>{{ $label }}</span></a>
        @if($short && $cwPipelines->count() > 0)
            <button type="button" class="cw-dock-caret is-desk" data-cw-pipes-toggle aria-expanded="{{ $active ? 'true' : 'false' }}" aria-controls="cw-pipes" aria-label="Show pipelines">@include('workspace::partials.icon',['name'=>'chevron-down','size'=>14])</button>
            <div class="cw-dock-sub is-desk" id="cw-pipes" data-open="{{ $active ? '1' : '0' }}" aria-label="Pipelines">
                @foreach($cwPipelines as $cwPipe)<a href="{{ route('admin.workspace.opportunities.index', ['pipeline' => $cwPipe->id]) }}" @if($active && $cwPipelineNow === (int) $cwPipe->id) aria-current="page" @endif><span>{{ $cwPipe->name }}</span><small>{{ (int) ($cwPipelineCounts[$cwPipe->id] ?? 0) }}</small></a>@endforeach
            </div>
        @endif
    @endif
    @endforeach
    <span class="cw-dock-fill"></span>
    @if(bouncer()->hasPermission($cwSettings[4]))<a href="{{ $cwSettings[1] }}" class="cw-dock-button is-desk" @if($cwSettings[3]) aria-current="page" @endif>@include('workspace::partials.icon',['name'=>'settings','size'=>18])<span>Settings</span></a>@endif
    <button class="cw-dock-button" type="button" data-corbel-more aria-expanded="false" aria-controls="cw-more-panel">@include('workspace::partials.icon',['name'=>'more','size'=>18])<span>More</span></button>
    <button class="cw-dock-button is-desk" type="button" data-corbel-theme aria-label="Use dark theme"><span data-corbel-theme-icon>☾</span><span>Theme</span></button>
</nav>
<div class="cw-more-shade" data-corbel-close hidden></div>
<section class="cw-more-panel" id="cw-more-panel" role="dialog" aria-modal="true" aria-label="More pages and appearance" hidden>
    <header><div><h2>More</h2><p>Everything that isn't in the sidebar.</p></div><button class="cw-icon-button" type="button" data-corbel-close aria-label="Close appearance">@include('workspace::partials.icon',['name'=>'x','size'=>18])</button></header>
    @php
        // More, grouped. Pages already in the sidebar only show here on phones and tablets, where the sidebar is a short bottom bar.
        $cwGroups = [
            'Customers & sales' => ['Contacts', 'Activities', 'Revenue', 'Quotes', 'Resources', 'Industries'],
            'AI & automation' => ['Voice agents', 'Intelligence', 'Workflows', 'ChatGPT & Claude'],
            'Records' => ['Client tickets', 'Custom objects'],
            'Settings' => ['Team', 'Email & calling', 'Notifications', 'Settings'],
        ];
        $cwByLabel = collect(array_merge($cwExtra, [$cwSettings]))->keyBy(0);
    @endphp
    <label class="cw-more-filter">@include('workspace::partials.icon',['name'=>'search','size'=>15])<input type="search" placeholder="Find a page" data-cw-more-filter aria-label="Find a page" autocomplete="off"></label>
    <nav aria-label="All workspace pages" class="cw-more-nav">
        <div class="cw-more-group cw-more-main"><h3>Main</h3><div>@foreach($cwPrimary as [$label,$url,$icon,$active,$permission])@if(bouncer()->hasPermission($permission))<a href="{{ $url }}" @if($active) aria-current="page" @endif>@include('workspace::partials.icon',['name'=>$icon,'size'=>15]){{ $label }}</a>@endif @endforeach</div></div>
        @foreach($cwGroups as $group => $labels)
            @php $cwItems = collect($labels)->map(fn ($l) => $cwByLabel->get($l))->filter(fn ($item) => $item && bouncer()->hasPermission($item[4])); @endphp
            @if($cwItems->isNotEmpty())<div class="cw-more-group"><h3>{{ $group }}</h3><div>@foreach($cwItems as [$label,$url,$icon,$active])<a href="{{ $url }}" @if($active) aria-current="page" @endif>@include('workspace::partials.icon',['name'=>$icon,'size'=>15]){{ $label }}</a>@endforeach</div></div>@endif
        @endforeach
        <p class="cw-more-none" data-cw-more-none hidden>No page matches.</p>
    </nav>
    @if($wsSmartViews->isNotEmpty())<h3>Pinned views</h3><div class="cw-pinned">@foreach($wsSmartViews as $smartView)<div><a href="{{ $smartView->url() }}">{{ $smartView->name }}</a><form method="POST" action="{{ route('admin.workspace.smart_views.delete',$smartView->id) }}">@csrf @method('DELETE')<button type="submit" class="ws-btn is-ghost is-icon" aria-label="Unpin {{ $smartView->name }}">×</button></form></div>@endforeach</div>@endif
    <a class="cw-more-help" href="https://www.blacksync.ai" target="_blank" rel="noopener noreferrer">Help & resources ↗</a>
    <h3>Appearance</h3><p class="cw-more-help">@if(\Webkul\Workspace\Platform\Appearance::canChange(auth()->guard('user')->user()))The palette you pick is the workspace's: everyone on your team sees it.@else Your admin sets the palette for the whole workspace.@endif</p><div class="cw-palettes">@foreach(['mono'=>'Mono','pastel'=>'Pastel','ocean'=>'Ocean','sage'=>'Sage'] as $palette=>$label)<button type="button" data-corbel-palette="{{ $palette }}" aria-pressed="false" @disabled(! \Webkul\Workspace\Platform\Appearance::canChange(auth()->guard('user')->user()))><i class="is-{{ $palette }}"></i>{{ $label }}</button>@endforeach</div>
</section>
<script>
(() => {
    const input = document.querySelector('[data-cw-more-filter]'); if (!input) return;
    const nav = input.closest('.cw-more-panel').querySelector('.cw-more-nav');
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase(); let any = false; const seen = new Set();
        nav.classList.toggle('is-filtering', q !== '');
        nav.querySelectorAll('.cw-more-group').forEach(group => {
            let shown = 0;
            group.querySelectorAll('a').forEach(a => { const key = a.textContent.trim(); const on = !q || (a.textContent.toLowerCase().includes(q) && !seen.has(key)); if (q && on) seen.add(key); a.hidden = !on; shown += on ? 1 : 0; });
            group.hidden = shown === 0; any ||= shown > 0;
        });
        nav.querySelector('[data-cw-more-none]').hidden = any;
    });
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { const a = [...nav.querySelectorAll('a')].find(a => !a.hidden && a.offsetParent); if (a) location.href = a.href; } });
})();
</script>


<script>
(function () {
    // Pipelines under Opportunities: open on the deals pages, and wherever you last left them open.
    const sub = document.getElementById('cw-pipes'); const btn = document.querySelector('[data-cw-pipes-toggle]');
    if (!sub || !btn) return;
    let open = sub.dataset.open === '1'; try { if (localStorage.getItem('cw-pipes') === '1') open = true; } catch (e) {}
    const set = (on) => { sub.classList.toggle('is-open', on); btn.setAttribute('aria-expanded', on ? 'true' : 'false'); };
    set(open);
    btn.addEventListener('click', () => { const on = !sub.classList.contains('is-open'); set(on); try { localStorage.setItem('cw-pipes', on ? '1' : '0'); } catch (e) {} });
    // Double-click Opportunities to open or close the list without leaving the page.
    btn.previousElementSibling?.addEventListener('dblclick', (e) => { e.preventDefault(); btn.click(); });
})();
</script>
