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
    <link href="https://fonts.googleapis.com/css2?family=Urbanist:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="{{ asset('branding/blacksync-icon.svg') }}">
    <meta name="theme-color" content="#151a24">
    @include('workspace::partials.styles')
    @stack('styles')
    @vite(['resources/css/dashboard.css', 'resources/js/workspace-theme.ts'], 'build')

</head>
@php($wsPalette = \Webkul\Workspace\Platform\Appearance::palette())
<body data-theme="light" data-palette="{{ $wsPalette }}" data-workspace-palette="{{ $wsPalette }}" data-palette-locked="{{ \Webkul\Workspace\Platform\Appearance::canChange(auth()->guard('user')->user()) ? '0' : '1' }}" data-palette-url="{{ route('admin.workspace.appearance') }}" class="ws cb cb-workspace @yield('page-class') {{ request()->boolean('panel') ? 'ws-embedded' : '' }} {{ request()->boolean('stage') ? 'ws-staged' : '' }}">
<script>try{document.body.dataset.theme=localStorage.getItem('blacksync-corbel-theme')==='dark'?'dark':'light';document.body.dataset.palette=document.body.dataset.workspacePalette||'mono';localStorage.setItem('blacksync-corbel-palette',document.body.dataset.palette);document.documentElement.classList.toggle('dark',document.body.dataset.theme==='dark');}catch{}</script>

<div class="cw-mesh" aria-hidden="true"><i></i><i></i><i></i></div>
@if($wsOwnerVisit = session(\Webkul\Workspace\Tenancy\OwnerController::RETURN_KEY))
<form method="POST" action="{{ route('admin.workspace.owner.leave') }}" class="ws-owner-visit">@csrf
    <span>You're inside <strong>{{ $wsOwnerVisit['name'] }}</strong> as its owner, from the BlackSync owner console. Changes here are real.</span>
    <button type="submit" class="ws-btn is-sm">Back to BlackSync</button>
</form>
@endif
<div class="ws-shell">
    @include('workspace::partials.corbel-navigation')
    <div class="ws-main">
        <main class="ws-panel">
            @php($wsPlan = app(\Webkul\Workspace\Tenancy\Tenancy::class)->current())
            @if($wsPlan && $wsPlan->status === 'trialing' && ! request()->routeIs('admin.workspace.subscription.*'))
                @php($wsDays = app(\Webkul\Workspace\Tenancy\Tenancy::class)->trialDaysLeft($wsPlan))
                <div class="ws-trial-bar" style="display:flex;gap:12px;align-items:center;justify-content:center;padding:8px 16px;background:#fff4ec;border-bottom:1px solid #f5d6c3;font-size:13px">{{ $wsDays }} {{ \Illuminate\Support\Str::plural('day', $wsDays) }} left in your free trial. <a href="{{ route('admin.workspace.subscription.index') }}" style="font-weight:600">Add billing</a></div>
            @elseif($wsPlan && $wsPlan->status === 'past_due' && ! request()->routeIs('admin.workspace.subscription.*'))
                <div class="ws-trial-bar" style="display:flex;gap:12px;align-items:center;justify-content:center;padding:8px 16px;background:#fde8e4;font-size:13px">Your last payment failed. <a href="{{ route('admin.workspace.subscription.index') }}" style="font-weight:600">Update billing</a></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<div class="ws-lead-overlay" id="ws-lead-overlay" hidden>
    <div class="ws-lead-shade" data-ws-panel-close></div>
    <aside class="ws-lead-panel" role="dialog" aria-modal="true" aria-label="Lead details">
        <header>
            <button type="button" class="ws-lead-toggle" data-ws-panel-close aria-label="Close lead" title="Close (Esc)"><span></span><span></span><span></span></button>
            <strong data-ws-panel-title>Lead</strong>
            <nav class="ws-lead-jump" aria-label="Lead sections">@foreach (['activity' => 'Activity', 'calls' => 'Calls', 'sales' => 'Sales calls', 'emails' => 'Emails', 'files' => 'Files'] as $tab => $label)<button type="button" data-ws-panel-tab="{{ $tab }}">{{ $label }}</button>@endforeach</nav>
            <a class="ws-btn is-sm" data-ws-panel-full href="#">Open full page</a>
        </header>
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

@include('workspace::partials.shortcuts')
@include('workspace::partials.scripts')
@if ($wsUser)
<script>try{const k='ws-tz-sent-{{ $wsUser->id }}',tz=Intl.DateTimeFormat().resolvedOptions().timeZone;if(tz&&localStorage.getItem(k)!==tz){fetch(@json(route('admin.workspace.preferences.timezone')),{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify({timezone:tz})}).then(r=>{if(r.ok)localStorage.setItem(k,tz)})}}catch(e){}</script>
@endif
@if (! request()->boolean('panel') && $wsUser)
    <div id="ws-agent"></div>
    <script type="application/json" id="ws-agent-config">{!! json_encode(['briefUrl' => route('admin.workspace.agent.brief'), 'askUrl' => route('admin.workspace.agent.ask'), 'streamUrl' => route('admin.workspace.agent.stream'), 'actUrl' => route('admin.workspace.agent.act'), 'pilotUrl' => route('admin.workspace.agent.pilot'), 'pilotStreamUrl' => route('admin.workspace.agent.pilot.stream'), 'pilotApplyUrl' => route('admin.workspace.agent.pilot.apply'), 'pilotUndoUrl' => route('admin.workspace.agent.pilot.undo'), 'speakUrl' => route('admin.workspace.agent.speak'), 'voice' => (bool) config('workspace.voice.cartesia_key') || ((bool) config('workspace.voice.deepgram_key') && ! app(\Webkul\Workspace\Tenancy\Tenancy::class)->current()), 'serverListen' => (bool) config('workspace.voice.deepgram_key') && ! app(\Webkul\Workspace\Tenancy\Tenancy::class)->current(), 'transcribeUrl' => (config('workspace.voice.deepgram_key') || config('workspace.voice.cartesia_key') || app(\Webkul\Workspace\Ai\Mistral::class)->configured()) ? route('admin.workspace.agent.transcribe') : null, 'tasksUrl' => route('admin.workspace.tasks.store'), 'userName' => $wsUser->name, 'newAccount' => rescue(fn () => \Webkul\Workspace\Ai\AgentBrain::newAccount(), false, false), 'aiReady' => app(\Webkul\Workspace\Ai\Mistral::class)->configured()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @vite(['resources/js/agent-dock.tsx'], 'build')
@endif
@include('workspace::partials.phone-script')

@if (session('success') || session('error') || session('warning'))
    <script>ws.toast(@json(session('success') ?? session('error') ?? session('warning')), {{ session('error') ? 'true' : 'false' }});</script>
@endif

@stack('scripts')
@if(request()->boolean('panel'))
<script>
document.addEventListener('click',event=>{const link=event.target.closest('a');if(!link||link.target||link.hasAttribute('download')||!link.getAttribute('href')||link.getAttribute('href').startsWith('#'))return;const url=new URL(link.href,location.origin);if(url.origin===location.origin&&url.pathname.startsWith(@json('/'.config('app.admin_path').'/workspace'))&&!url.searchParams.has('signature')){url.searchParams.set('panel','1');link.href=url.href}},true);
document.addEventListener('submit',event=>{const form=event.target;if(!form.action)return;const url=new URL(form.action,location.origin);if(url.origin===location.origin&&url.pathname.startsWith(@json('/'.config('app.admin_path').'/workspace'))&&!url.searchParams.has('signature')){url.searchParams.set('panel','1');form.action=url.href}},true);
</script>
@endif
<script>
document.addEventListener('DOMContentLoaded',()=>{document.querySelectorAll('[data-mailbox-progress]').forEach(element=>{let attempts=0;async function refresh(){if(document.hidden){setTimeout(refresh,10000);return}try{const data=await window.ws.request('GET',element.dataset.mailboxProgress);element.textContent=`${data.address} · ${data.status} · ${data.messages} messages stored${data.more_history?' · Older history importing':''}${data.last_error?' · '+data.last_error:''}`;attempts=0;if(['queued','syncing'].includes(data.status))setTimeout(refresh,5000)}catch(e){if(attempts++<12)setTimeout(refresh,10000)}}setTimeout(refresh,1500)})});
</script>
</body>
</html>
