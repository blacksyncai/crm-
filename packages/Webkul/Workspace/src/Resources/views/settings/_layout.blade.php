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
        <nav class="ws-settings-nav">
            <a href="{{ route('admin.workspace.hub.index') }}" class="ws-settings-feature {{ $link('admin.workspace.hub.*') }}">@include('workspace::partials.icon', ['name' => 'plug']) Integrations</a>
            @if ($canSettings)
                <a href="{{ route('admin.workspace.blacksync_ai.index') }}" class="ws-settings-sub {{ $link('admin.workspace.blacksync_ai.*') }}">BlackSync AI</a>
                <a href="{{ route('admin.workspace.drive.index') }}" class="ws-settings-sub {{ $link('admin.workspace.drive.*') }}">Google Drive</a>
            @endif
            <a href="{{ route('admin.workspace.api.index') }}" class="ws-settings-sub {{ $link('admin.workspace.api.*') }}">API keys</a>

            <h2>Workspace</h2>
            <a href="{{ route('admin.workspace.onboarding.show') }}" class="{{ $link('admin.workspace.onboarding.*') }}">Business setup</a>
            @if (bouncer()->hasPermission('workspace.team'))
                <a href="{{ route('admin.workspace.settings.team.index') }}" class="{{ $link('admin.workspace.settings.team.*') }}">@lang('workspace::app.settings.tabs.team')</a>
            @endif
            <a href="{{ route('admin.workspace.mailboxes.index') }}" class="{{ $link('admin.workspace.mailboxes.*') }}">Email & calling</a>
            <a href="{{ route('admin.workspace.calendar_apps.index') }}" class="{{ $link('admin.workspace.calendar_apps.*') }}">Calendar & booking</a>
            @if ($canSettings)
                <a href="{{ route('admin.workspace.phone_numbers.index') }}" class="{{ $link('admin.workspace.phone_numbers.*') }}">Phone numbers</a>
                <a href="{{ route('admin.workspace.texting.index') }}" class="{{ $link('admin.workspace.texting.*') }}">Texting (SMS)</a>
                <a href="{{ route('admin.workspace.billing.index') }}" class="{{ $link('admin.workspace.billing.*') }}">Payments</a>
            @endif
            <a href="{{ route('admin.workspace.settings.notifications.edit') }}" class="{{ $link('admin.workspace.settings.notifications.*') }}">@lang('workspace::app.settings.tabs.notifications')</a>
            @if (! $isMainWorkspace)
                <a href="{{ route('admin.workspace.subscription.index') }}" class="{{ $link('admin.workspace.subscription.*') }}">Plan & billing</a>
            @endif
            @if (bouncer()->hasPermission('workspace.real_estate.settings'))
                <a href="{{ route('admin.workspace.real_estate.settings') }}" class="{{ $link('admin.workspace.real_estate.settings*') }}">Property data</a>
            @endif
            @if ($canSettings)
                <a href="{{ route('admin.workspace.settings.general') }}" class="{{ $link('admin.workspace.settings.general') }}">General</a>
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
            @if ($isMainWorkspace && auth()->guard('user')->user()?->role?->permission_type === 'all')
                <a href="{{ route('admin.workspace.owner') }}" class="ws-settings-staff {{ request()->routeIs('admin.workspace.owner*') ? 'is-active' : '' }}">Owner console (all workspaces)</a>
            @endif
            @if ($canSettings && $isMainWorkspace)
                <a href="{{ route('admin.workspace.platform_admin') }}" class="ws-settings-staff {{ request()->routeIs(...$staffRoutes) ? 'is-active' : '' }}">Platform admin (BlackSync staff)</a>
            @endif
        </nav>

        <div class="ws-settings-main">
            @yield('settings')
        </div>
    </div>
@endsection
