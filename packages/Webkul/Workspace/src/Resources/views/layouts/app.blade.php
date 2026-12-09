@php
    $wsUser = auth()->guard('user')->user();
    $route = request()->route()?->getName() ?? '';
    $is = fn (...$names) => collect($names)->contains(fn ($name) => \Illuminate\Support\Str::is($name, $route));
    $presenter = \Webkul\Workspace\Services\Presenter::class;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), ['fa', 'ar']) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="{{ asset('branding/blacksync-icon.svg') }}">
    <meta name="theme-color" content="#151a24">
    @include('workspace::partials.styles')
    @stack('styles')
    <script>if (localStorage.getItem('ws-collapsed') === '1') document.documentElement.classList.add('ws-pre-collapsed');</script>
</head>
<body class="ws {{ request()->boolean('panel') ? 'ws-embedded' : '' }}">
<script>if (document.documentElement.classList.contains('ws-pre-collapsed')) document.body.classList.add('ws-collapsed');</script>

<div class="ws-shell">
    {{-- Sidebar --}}
    <aside class="ws-sidebar">
        <div class="ws-org">
            <div class="ws-org-name">
                <img src="{{ asset('branding/blacksync-icon.svg') }}" width="22" height="22" alt="BlackSync">
                <span class="ws-hide-collapsed">{{ config('app.name') }}</span>
            </div>
            <button type="button" class="ws-chrome-btn ws-hide-collapsed" data-ws-collapse title="Toggle sidebar">
                @include('workspace::partials.icon', ['name' => 'panel'])
            </button>
        </div>

        <nav class="ws-nav">
            @if (bouncer()->hasPermission('dashboard'))
            <a href="{{ route('admin.dashboard.index') }}" class="ws-nav-item {{ $is('admin.dashboard.*') ? 'is-active' : '' }}">@include('workspace::partials.icon', ['name' => 'chart'])<span class="ws-hide-collapsed">Dashboard</span></a>
            @endif
            <a href="{{ route('admin.workspace.inbox.index') }}" class="ws-nav-item {{ $is('admin.workspace.inbox.*') && ! in_array(request('bucket'), ['done', 'future']) ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'inbox'])
                <span class="ws-hide-collapsed">@lang('workspace::app.nav.inbox')</span>
                @if ($wsInboxCount)
                    <span class="ws-nav-badge ws-hide-collapsed">{{ $wsInboxCount > 999 ? '999+' : $wsInboxCount }}</span>
                @endif
            </a>
            @if ($is('admin.workspace.inbox.*'))
                <div class="ws-subnav ws-hide-collapsed">
                    <a href="{{ route('admin.workspace.inbox.index', ['bucket' => 'done']) }}" class="{{ request('bucket') === 'done' ? 'is-active' : '' }}">@lang('workspace::app.nav.done')</a>
                    <a href="{{ route('admin.workspace.inbox.index', ['bucket' => 'future']) }}" class="{{ request('bucket') === 'future' ? 'is-active' : '' }}">@lang('workspace::app.nav.future')</a>
                </div>
            @endif
        </nav>

        <nav class="ws-nav">
            <a href="{{ route('admin.workspace.opportunities.index') }}" class="ws-nav-item {{ $is('admin.workspace.opportunities.*') ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'trophy'])
                <span class="ws-hide-collapsed">@lang('workspace::app.nav.opportunities')</span>
            </a>
            @if ($is('admin.workspace.opportunities.*'))
                <div class="ws-subnav ws-hide-collapsed">
                    <a href="{{ route('admin.workspace.opportunities.index', request()->only(['pipeline', 'owner', 'close'])) }}" class="{{ $is('admin.workspace.opportunities.index') ? 'is-active' : '' }}">@lang('workspace::app.nav.pipeline')</a>
                    <a href="{{ route('admin.workspace.opportunities.list', request()->only(['pipeline', 'owner', 'close'])) }}" class="{{ $is('admin.workspace.opportunities.list') ? 'is-active' : '' }}">@lang('workspace::app.nav.list')</a>
                </div>
            @endif

            <div class="ws-nav-item {{ $is('admin.workspace.leads.*') ? 'is-active' : '' }}" style="padding-right: 6px;">
                <a href="{{ route('admin.workspace.leads.index') }}" style="display: contents;">
                    @include('workspace::partials.icon', ['name' => 'building'])
                    <span class="ws-hide-collapsed" style="flex: 1;">@lang('workspace::app.nav.leads')</span>
                </a>
                @if (bouncer()->hasPermission('workspace.edit'))
                    <button type="button" class="ws-nav-add ws-chrome-btn ws-hide-collapsed" data-ws-open="ws-new-lead" title="@lang('workspace::app.nav.new-lead')" style="width: 22px; height: 22px;">
                        @include('workspace::partials.icon', ['name' => 'plus-circle'])
                    </button>
                @endif
            </div>

            <a href="{{ route('admin.workspace.contacts.index') }}" class="ws-nav-item {{ $is('admin.workspace.contacts.*') ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'user'])
                <span class="ws-hide-collapsed">@lang('workspace::app.nav.contacts')</span>
            </a>
            <a href="{{ route('admin.workspace.activities.index') }}" class="ws-nav-item {{ $is('admin.workspace.activities.*') ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'list'])
                <span class="ws-hide-collapsed">@lang('workspace::app.nav.activities')</span>
            </a>
            <a href="{{ route('admin.workspace.conversations.index') }}" class="ws-nav-item {{ $is('admin.workspace.conversations.*') ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'chat'])
                <span class="ws-hide-collapsed">@lang('workspace::app.nav.conversations')</span>
            </a>
        </nav>

        <nav class="ws-nav">
            @foreach (['ticket' => ['Client tickets', 'inbox'], 'workflow' => ['Workflows', 'layers'], 'voice_agent' => ['Voice agents', 'phone'], 'object' => ['Custom objects', 'building']] as $kind => $item)
                <a class="ws-nav-item {{ request()->route('kind') === $kind ? 'is-active' : '' }}" href="{{ route('admin.workspace.platform.index', $kind) }}">@include('workspace::partials.icon', ['name' => $item[1]])<span class="ws-hide-collapsed">{{ $item[0] }}</span></a>
            @endforeach
            @if (bouncer()->hasPermission('quotes'))
                <a class="ws-nav-item {{ $is('admin.quotes.*') ? 'is-active' : '' }}" href="{{ route('admin.quotes.index') }}">@include('workspace::partials.icon', ['name' => 'file'])<span class="ws-hide-collapsed">Quotes</span></a>
            @endif
            @if (bouncer()->hasPermission('products'))
                <a class="ws-nav-item {{ $is('admin.products.*') ? 'is-active' : '' }}" href="{{ route('admin.products.index') }}">@include('workspace::partials.icon', ['name' => 'layers'])<span class="ws-hide-collapsed">Resources</span></a>
            @endif
            <a href="{{ route('admin.workspace.reports.index') }}" class="ws-nav-item {{ $is('admin.workspace.reports.*') ? 'is-active' : '' }}">
                @include('workspace::partials.icon', ['name' => 'chart'])
                <span class="ws-hide-collapsed">@lang('workspace::app.nav.reports')</span>
            </a>

        </nav>

        <nav class="ws-nav ws-hide-collapsed">
            <div class="ws-section-title">
                <span>@lang('workspace::app.common.pinned')</span>
                @include('workspace::partials.icon', ['name' => 'pin', 'size' => 13])
            </div>
            @forelse ($wsSmartViews as $smartView)
                <div class="ws-pinned-item">
                    <a href="{{ $smartView->url() }}" class="ws-nav-item {{ (int) request('view') === $smartView->id ? 'is-active' : '' }}">
                        @include('workspace::partials.icon', ['name' => $smartView->entity === 'contacts' ? 'user' : ($smartView->entity === 'opportunities' ? 'trophy' : 'bolt'), 'size' => 14])
                        <span>{{ $smartView->name }}</span>
                    </a>
                    <form method="POST" action="{{ route('admin.workspace.smart_views.delete', $smartView->id) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="ws-chrome-btn" title="@lang('workspace::app.smart-views.delete')" style="width: 22px; height: 22px;">
                            @include('workspace::partials.icon', ['name' => 'x', 'size' => 12])
                        </button>
                    </form>
                </div>
            @empty
                <p class="ws-pinned-empty">@lang('workspace::app.common.pinned-empty')</p>
            @endforelse
        </nav>

        <div class="ws-sidebar-footer">
            <nav class="ws-nav" style="border: 0; margin: 0; padding: 0;">
                <a href="{{ route('admin.workspace.settings.index') }}" class="ws-nav-item {{ $is('admin.workspace.settings.*') ? 'is-active' : '' }}">
                    @include('workspace::partials.icon', ['name' => 'settings'])
                    <span class="ws-hide-collapsed">@lang('workspace::app.common.settings')</span>
                </a>
                <a href="https://www.blacksync.ai" target="_blank" rel="noopener" class="ws-nav-item">
                    @include('workspace::partials.icon', ['name' => 'help'])
                    <span class="ws-hide-collapsed">@lang('workspace::app.common.help')</span>
                </a>
            </nav>

            <div class="ws-menu" style="display: block; margin-top: 10px;">
                <button type="button" class="ws-user-btn" data-ws-menu-toggle>
                    <span class="ws-avatar is-sm" style="background: {{ $presenter::avatarColor($wsUser->name) }}">{{ $presenter::initials($wsUser->name) }}</span>
                    <span class="ws-hide-collapsed" style="flex: 1; text-align: left; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $wsUser->name }}</span>
                    <span class="ws-hide-collapsed">@include('workspace::partials.icon', ['name' => 'chevron-down', 'size' => 14])</span>
                </button>
                <div class="ws-menu-list is-up">
                    <a href="{{ route('admin.user.account.edit') }}" class="ws-menu-item">@include('workspace::partials.icon', ['name' => 'user']) @lang('workspace::app.common.my-account')</a>
                    <div class="ws-menu-sep"></div>
                    <form method="POST" action="{{ route('admin.session.destroy') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="ws-menu-item">@include('workspace::partials.icon', ['name' => 'logout']) @lang('workspace::app.common.logout')</button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    {{-- Main --}}
    <div class="ws-main">
        <header class="ws-topbar">
            <button type="button" class="ws-search-trigger" data-ws-search>
                @include('workspace::partials.icon', ['name' => 'search'])
                <span class="ws-search-label">@lang('workspace::app.common.search')</span>
                <span class="ws-kbd">/</span>
            </button>
            <div class="ws-topbar-actions">
                <a href="{{ route('admin.workspace.inbox.index', ['tab' => 'meetings', 'bucket' => 'future']) }}" class="ws-chrome-btn" title="@lang('workspace::app.inbox.tabs.meetings')">
                    @include('workspace::partials.icon', ['name' => 'calendar'])
                </a>
                <a href="{{ route('admin.workspace.conversations.index') }}" class="ws-chrome-btn" title="@lang('workspace::app.nav.conversations')">
                    @include('workspace::partials.icon', ['name' => 'mail'])
                </a>
                <div class="ws-bell" data-ws-bell>
                    <button type="button" class="ws-chrome-btn" data-ws-bell-toggle title="@lang('workspace::app.notifications.title')" aria-haspopup="true">
                        @include('workspace::partials.icon', ['name' => 'bell'])
                        <span class="ws-bell-count" data-ws-bell-count @if (! $wsUnread) hidden @endif>{{ $wsUnread > 99 ? '99+' : $wsUnread }}</span>
                    </button>
                    <div class="ws-bell-panel" data-ws-bell-panel hidden>
                        <div class="ws-bell-head">
                            <strong>@lang('workspace::app.notifications.title')</strong>
                            <button type="button" class="ws-btn is-ghost is-sm" data-ws-bell-read-all>@lang('workspace::app.notifications.mark-all-read')</button>
                        </div>
                        <div class="ws-bell-list" data-ws-bell-list>
                            <div class="ws-empty-line">@lang('workspace::app.common.loading')</div>
                        </div>
                        <div class="ws-bell-foot">
                            <a href="{{ route('admin.workspace.notifications.index') }}">@lang('workspace::app.notifications.view-all')</a>
                            <a href="{{ route('admin.workspace.settings.notifications.edit') }}">@lang('workspace::app.notifications.preferences')</a>
                        </div>
                    </div>
                </div>
                @if (bouncer()->hasPermission('workspace.edit'))
                    <button type="button" class="ws-chrome-pill" data-ws-open="ws-new-lead">
                        @include('workspace::partials.icon', ['name' => 'plus'])
                        @lang('workspace::app.nav.new-lead')
                    </button>
                @endif
            </div>
        </header>

        <main class="ws-panel">
            @yield('content')
        </main>
    </div>
</div>

<div class="ws-lead-overlay" id="ws-lead-overlay" hidden>
    <div class="ws-lead-shade" data-ws-panel-close></div>
    <aside class="ws-lead-panel" role="dialog" aria-modal="true" aria-label="Lead details">
        <header><strong>Lead workspace</strong><a class="ws-btn is-sm" data-ws-panel-full href="#">Open full page</a><button type="button" class="ws-btn is-icon" data-ws-panel-close aria-label="Close lead details">×</button></header>
        <iframe title="Lead details" id="ws-lead-frame"></iframe>
    </aside>
</div>

{{-- Search palette --}}
<div class="ws-modal-backdrop" id="ws-search" hidden>
    <div class="ws-palette" role="dialog" aria-label="@lang('workspace::app.common.search')">
        <div class="ws-palette-input">
            @include('workspace::partials.icon', ['name' => 'search', 'size' => 18])
            <input type="text" placeholder="@lang('workspace::app.common.search-placeholder')" autocomplete="off">
            <span class="ws-tag">Esc</span>
        </div>
        <div class="ws-palette-results"></div>
    </div>
</div>

{{-- New lead --}}
@if (bouncer()->hasPermission('workspace.edit'))
    <div class="ws-modal-backdrop" id="ws-new-lead" hidden>
        <form class="ws-modal" method="POST" action="{{ route('admin.workspace.leads.store') }}" data-ws-ajax>
            @csrf
            <div class="ws-modal-head">
                <h2>@lang('workspace::app.leads.new.title')</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close>@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-field-row" style="grid-template-columns: 2fr 1fr;">
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.company')</label>
                        <input class="ws-input" name="name" required autofocus>
                    </div>
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.status')</label>
                        <select class="ws-select" name="status_id">
                            @foreach ($wsStatuses as $status)
                                <option value="{{ $status->id }}">{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="ws-modal-section">@lang('workspace::app.leads.new.contact') <em>· @lang('workspace::app.leads.new.optional')</em></div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.contact-name')</label>
                        <input class="ws-input" name="contact_name">
                    </div>
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.contact-title')</label>
                        <input class="ws-input" name="contact_title">
                    </div>
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.contact-email')</label>
                        <input class="ws-input" type="email" name="contact_email">
                    </div>
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.contact-phone')</label>
                        <input class="ws-input" name="contact_phone">
                    </div>
                </div>

                <div class="ws-modal-section">@lang('workspace::app.leads.new.opportunity') <em>· @lang('workspace::app.leads.new.optional')</em></div>
                <div class="ws-field">
                    <label>@lang('workspace::app.leads.new.opportunity-title')</label>
                    <input class="ws-input" name="opportunity_title">
                </div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.opportunity-value')</label>
                        <input class="ws-input" type="number" min="0" step="0.01" name="opportunity_value">
                    </div>
                    <div class="ws-field">
                        <label>@lang('workspace::app.leads.new.expected-close')</label>
                        <input class="ws-input" type="date" name="expected_close_date">
                    </div>
                </div>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn" data-ws-close>@lang('workspace::app.common.cancel')</button>
                <button type="submit" class="ws-btn is-primary">@lang('workspace::app.leads.new.create')</button>
            </div>
        </form>
    </div>
@endif

@foreach (array_unique(array_merge(array_values(\Webkul\Workspace\Notifications\Notifier::TYPES), ['bell'])) as $iconName)
    <template data-ws-icon="{{ $iconName }}">@include('workspace::partials.icon', ['name' => $iconName, 'size' => 15])</template>
@endforeach

@include('workspace::partials.scripts')

@if (session('success') || session('error') || session('warning'))
    <script>ws.toast(@json(session('success') ?? session('error') ?? session('warning')), {{ session('error') ? 'true' : 'false' }});</script>
@endif

@stack('scripts')
</body>
</html>
