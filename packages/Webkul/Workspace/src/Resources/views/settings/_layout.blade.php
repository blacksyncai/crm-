@extends('workspace::layouts.app')

@section('content')
    <div class="ws-settings">
        @php
            $isMainWorkspace = ! app(\Webkul\Workspace\Tenancy\Tenancy::class)->current();
            $canSettings = bouncer()->hasPermission('workspace.settings');
            $advancedRoutes = ['admin.workspace.settings.integrations.*', 'admin.workspace.mcp.*', 'admin.workspace.operations.*'];
            $staffRoutes = ['admin.workspace.platform_admin', 'admin.workspace.billing.*', 'admin.workspace.clerk.settings', 'admin.workspace.tenants.*'];
            $link = fn (string $route) => request()->routeIs($route) ? 'is-active' : '';
        @endphp
        <nav class="ws-settings-nav" aria-label="Settings">
            <button type="button" class="ws-settings-toggle" aria-expanded="false" aria-controls="ws-settings-directory">
                Settings <span></span>
            </button>
            <div id="ws-settings-directory">
                <label class="cw-more-filter">
                    @include('workspace::partials.icon', ['name'=>'search','size'=>16])
                    <input type="search" placeholder="Find a setting" aria-label="Find a setting">
                </label>
                <section>
            <h2>Workspace</h2>
            <a href="{{ route('admin.workspace.onboarding.show') }}" class="{{ $link('admin.workspace.onboarding.*') }}">Business setup</a>
            @if (bouncer()->hasPermission('workspace.team'))
                <a href="{{ route('admin.workspace.settings.team.index') }}" class="{{ $link('admin.workspace.settings.team.*') }}">@lang('workspace::app.settings.tabs.team')</a>
            @endif
            <a href="{{ route('admin.workspace.settings.notifications.edit') }}" class="{{ $link('admin.workspace.settings.notifications.*') }}">@lang('workspace::app.settings.tabs.notifications')</a>
            @if ($canSettings)
                <a href="{{ route('admin.workspace.settings.general') }}" class="{{ $link('admin.workspace.settings.general') }}">General</a>
            @endif

                </section>
                <section>
                    <h2>Communication</h2>
            <a href="{{ route('admin.workspace.mailboxes.index') }}" class="{{ $link('admin.workspace.mailboxes.*') }}">Email & calling</a>
            <a href="{{ route('admin.workspace.calendar_apps.index') }}" class="{{ $link('admin.workspace.calendar_apps.*') }}">Calendar & booking</a>
            @if ($canSettings)
                <a href="{{ route('admin.workspace.phone_numbers.index') }}" class="{{ $link('admin.workspace.phone_numbers.*') }}">Phone numbers</a>
                <a href="{{ route('admin.workspace.texting.index') }}" class="{{ $link('admin.workspace.texting.*') }}">Texting (SMS)</a>
            @endif
                </section>
                <section>
                    <h2>Connections</h2>
            <a href="{{ route('admin.workspace.hub.index') }}" class="ws-settings-feature {{ $link('admin.workspace.hub.*') }}">Integrations</a>
            @if ($canSettings)
                <a href="{{ route('admin.workspace.blacksync_ai.index') }}" class="{{ $link('admin.workspace.blacksync_ai.*') }}">BlackSync AI</a>
                <a href="{{ route('admin.workspace.drive.index') }}" class="{{ $link('admin.workspace.drive.*') }}">Google Drive</a>
            @endif
            <a href="{{ route('admin.workspace.api.index') }}" class="{{ $link('admin.workspace.api.*') }}">API keys</a>

                </section>
                @if ($canSettings || ! $isMainWorkspace || bouncer()->hasPermission('workspace.real_estate.settings'))
                <section>
                    <h2>Account & data</h2>
                    @if ($canSettings)
                <a href="{{ route('admin.workspace.billing.index') }}" class="{{ $link('admin.workspace.billing.*') }}">Payments</a>
            @endif
            @if (! $isMainWorkspace)
                <a href="{{ route('admin.workspace.subscription.index') }}" class="{{ $link('admin.workspace.subscription.*') }}">Plan & billing</a>
            @endif
            @if (bouncer()->hasPermission('workspace.real_estate.settings'))
                <a href="{{ route('admin.workspace.real_estate.settings') }}" class="{{ $link('admin.workspace.real_estate.settings*') }}">Property data</a>
            @endif
                </section>
                @endif
            <details class="ws-settings-more" @if (request()->routeIs(...$advancedRoutes)) open @endif>
                <summary>Advanced</summary>
                @if ($canSettings)
                    <a href="{{ route('admin.workspace.settings.integrations.index') }}" class="{{ $link('admin.workspace.settings.integrations.*') }}">Import from another CRM</a>
                @endif
                <a href="{{ route('admin.workspace.mcp.index') }}" class="{{ $link('admin.workspace.mcp.*') }}">AI assistants (ChatGPT, Claude)</a>
                @if ($canSettings)
                    <a href="{{ route('admin.workspace.operations.status') }}" class="{{ $link('admin.workspace.operations.status') }}">Sync health</a>
                    <a href="{{ route('admin.workspace.operations.sources') }}" class="{{ $link('admin.workspace.operations.sources*') }}">Lead source tracking</a>
                    <a href="{{ route('admin.workspace.operations.ingestion') }}" class="{{ $link('admin.workspace.operations.ingestion*') }}">Forms & bookings</a>
                @endif
                @if (bouncer()->hasPermission('settings'))
                    <a href="{{ route('admin.settings.index') }}">@lang('workspace::app.settings.tabs.classic')</a>
                @endif
            </details>
                <section>
            @if ($isMainWorkspace && auth()->guard('user')->user()?->role?->permission_type === 'all')
                <a href="{{ route('admin.workspace.owner') }}" class="ws-settings-staff {{ request()->routeIs('admin.workspace.owner*') ? 'is-active' : '' }}">Owner console (all workspaces)</a>
            @endif
            @if ($canSettings && $isMainWorkspace)
                <a href="{{ route('admin.workspace.platform_admin') }}" class="ws-settings-staff {{ request()->routeIs(...$staffRoutes) ? 'is-active' : '' }}">Platform admin (BlackSync staff)</a>
            @endif
                </section>
                <p class="cw-more-none" role="status" hidden>No settings found. Try another name.</p>
            </div>
            <script>
            (() => {
                const nav = document.currentScript.parentElement;
                const toggle = nav.querySelector('button');
                const search = nav.querySelector('input');
                const advanced = nav.querySelector('details');
                const active = nav.querySelector('a.is-active');
                active?.setAttribute('aria-current', 'page');
                toggle.querySelector('span').textContent = active?.textContent.trim() || 'Browse';
                toggle.onclick = () => {
                    const expanded = nav.classList.toggle('is-open');
                    toggle.setAttribute('aria-expanded', String(expanded));
                    if (expanded) search.focus();
                };
                let previousOpen;
                search.oninput = () => {
                    const query = search.value.trim().toLowerCase();
                    if (query && previousOpen === undefined) previousOpen = advanced.open;
                    if (query) advanced.open = true;
                    else if (previousOpen !== undefined) {
                        advanced.open = previousOpen;
                        previousOpen = undefined;
                    }
                    let matches = 0;
                    nav.querySelectorAll('section, details').forEach(group => {
                        const category = group.querySelector('h2, summary')?.textContent || '';
                        let count = 0;
                        group.querySelectorAll('a').forEach(link => {
                            link.hidden = !(category + ' ' + link.textContent).toLowerCase().includes(query);
                            if (!link.hidden) count++;
                        });
                        group.hidden = count === 0;
                        matches += count;
                    });
                    nav.querySelector('[role=status]').hidden = matches > 0;
                };
                search.onkeydown = event => {
                    if (event.key === 'Enter' && search.value.trim()) nav.querySelector('a:not([hidden])')?.click();
                };
            })();
            </script>
        </nav>

        <div class="ws-settings-main">
            @yield('settings')
        </div>
    </div>
@endsection
