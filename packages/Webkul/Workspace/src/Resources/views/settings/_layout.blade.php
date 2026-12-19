@extends('workspace::layouts.app')

@section('content')
    <div class="ws-settings">
        <nav class="ws-settings-nav">
            <a href="{{ route('admin.workspace.onboarding.show') }}">Business & industry setup</a>
            <a href="{{ route('admin.workspace.mailboxes.index') }}">Email & calling</a>
            <a href="{{ route('admin.workspace.mcp.index') }}">AI Integrations</a>
            @if(app(\Webkul\Workspace\Tenancy\Tenancy::class)->current())<a href="{{ route('admin.workspace.subscription.index') }}">Plan & billing</a>@elseif(bouncer()->hasPermission('workspace.settings'))<a href="{{ route('admin.workspace.tenants.index') }}">Workspaces & trials</a>@endif
            @if(bouncer()->hasPermission('workspace.settings'))<a href="{{ route('admin.workspace.phone_numbers.index') }}" class="{{ request()->routeIs('admin.workspace.phone_numbers.*') ? 'is-active' : '' }}">Phone numbers</a>@endif
            @if(bouncer()->hasPermission('workspace.settings'))<a href="{{ route('admin.workspace.clerk.settings') }}" class="{{ request()->routeIs('admin.workspace.clerk.settings') ? 'is-active' : '' }}">Sign-in & security</a>@endif
            @if(bouncer()->hasPermission('workspace.settings'))<a href="{{ route('admin.workspace.operations.sources') }}">Lead sources</a><a href="{{ route('admin.workspace.billing.index') }}">Stripe billing</a><a href="{{ route('admin.workspace.operations.ingestion') }}">Forms & bookings</a>@endif
            <h2>@lang('workspace::app.settings.title')</h2>
            @if (bouncer()->hasPermission('workspace.settings'))
                <a href="{{ route('admin.workspace.settings.integrations.index') }}" class="{{ request()->routeIs('admin.workspace.settings.integrations.*') ? 'is-active' : '' }}">
                    @include('workspace::partials.icon', ['name' => 'plug']) @lang('workspace::app.settings.tabs.integrations')
                </a>
            @endif
            @if (bouncer()->hasPermission('workspace.team'))
                <a href="{{ route('admin.workspace.settings.team.index') }}" class="{{ request()->routeIs('admin.workspace.settings.team.*') ? 'is-active' : '' }}">
                    @include('workspace::partials.icon', ['name' => 'users']) @lang('workspace::app.settings.tabs.team')
                </a>
            @endif
            <a href="{{ route('admin.workspace.settings.notifications.edit') }}" class="{{ request()->routeIs('admin.workspace.settings.notifications.*') ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'bell']) @lang('workspace::app.settings.tabs.notifications')
            </a>
            @if (bouncer()->hasPermission('workspace.settings'))
                <a href="{{ route('admin.workspace.settings.general') }}" class="{{ request()->routeIs('admin.workspace.settings.general') ? 'is-active' : '' }}">
                    @include('workspace::partials.icon', ['name' => 'sparkles']) @lang('workspace::app.settings.tabs.general')
                </a>
            @endif
            @if (bouncer()->hasPermission('settings'))
                <a href="{{ route('admin.settings.index') }}">
                    @include('workspace::partials.icon', ['name' => 'external']) @lang('workspace::app.settings.tabs.classic')
                </a>
            @endif
        </nav>

        <div class="ws-settings-main">
            @yield('settings')
        </div>
    </div>
@endsection
