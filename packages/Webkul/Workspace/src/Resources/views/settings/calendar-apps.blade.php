@extends('workspace::settings._layout')
@section('title', 'Calendar & booking')
@section('settings')
@php
    $live = fn ($c) => \Webkul\Workspace\Http\Controllers\CalendarAppsController::live($c);
    $stageFor = fn ($c) => ($c?->data['stage_id'] ?? null) ? $stages->firstWhere('id', $c->data['stage_id']) : null;
    $status = fn ($c) => match (true) { ! $live($c) => null, $c->status === 'connected' => 'Connected', default => ucfirst(str_replace('_', ' ', $c->status)) };
@endphp
<header>
    <h1>Calendar & booking</h1>
    <p class="ws-muted">Connect the calendar you already use. Bookings show up on the CRM calendar and on the right lead by themselves, and you can book a meeting from any lead in two clicks.</p>
</header>

@if ($errors->any())<p class="ws-error" role="alert">{{ $errors->first() }}</p>@endif

<div class="ca-grid">
    {{-- Google Calendar --}}
    <section class="ca-card {{ $google ? 'is-on' : '' }}" id="google">
        <div class="ca-head">
            @include('workspace::partials.app-logo', ['app' => 'googlecalendar', 'size' => 44])
            <h2>Google Calendar</h2>
            @if ($google)<span class="ca-pill is-on">Connected</span>@endif
        </div>
        <p class="ca-blurb">Your meetings, two-way, on the CRM calendar.</p>
        @if ($google)
            <p class="ca-account">{{ $google }}</p>
            <div class="ca-actions"><a class="ws-btn is-sm" href="{{ route('admin.workspace.calendar.index') }}">Open calendar</a></div>
        @else
            <ol class="ca-steps">
                <li><span>Click <strong>Connect Google</strong> and pick your Google account.</span></li>
                <li><span>Allow BlackSync to see your email and calendar.</span></li>
                <li><span>That's it. Your calendar and inbox both come in.</span></li>
            </ol>
            <div class="ca-actions"><a class="ws-btn is-primary" href="{{ route('admin.workspace.mailboxes.connect', 'google') }}" target="_top">Connect Google</a></div>
        @endif
    </section>

    {{-- Cal.com --}}
    <section class="ca-card {{ $live($calcom) ? 'is-on' : '' }}" id="cal-com">
        <div class="ca-head">
            @include('workspace::partials.app-logo', ['app' => 'caldotcom', 'size' => 44])
            <h2>Cal.com</h2>
            @if ($status($calcom))<span class="ca-pill {{ $calcom->status === 'connected' ? 'is-on' : 'is-warn' }}">{{ $status($calcom) }}</span>@endif
        </div>
        <p class="ca-blurb">Bookings become leads. Book them from the CRM too.</p>
        @if ($live($calcom))
            <p class="ca-account">{{ $calcom->data['label'] ?? 'Cal.com' }}<small>New bookings go to {{ $stageFor($calcom)?->name ?? 'the first stage' }} · checked {{ $calcom->synced_at?->diffForHumans() ?? 'not yet' }}</small></p>
            @if (! empty($calcom->data['last_error']))<p class="ca-alert" role="alert">{{ $calcom->data['last_error'] }}</p>@endif
            <div class="ca-actions">
                <form method="POST" action="{{ route('admin.workspace.calcom.sync') }}">@csrf<button class="ws-btn is-sm">Check for bookings</button></form>
                <form method="POST" action="{{ route('admin.workspace.calcom.disconnect') }}" onsubmit="return confirm('Disconnect Cal.com? Bookings already in the CRM stay.')">@csrf @method('DELETE')<button class="ws-btn is-sm is-ghost">Disconnect</button></form>
            </div>
            <details class="ca-more"><summary>Change key or stage</summary>
        @else
            <ol class="ca-steps">
                <li><span>Open your Cal.com API keys.</span><a class="ws-btn is-sm" href="https://app.cal.com/settings/developer/api-keys" target="_blank" rel="noopener">Open Cal.com ↗</a></li>
                <li><span>Click <strong>New</strong>, name it <strong>BlackSync</strong>, set it to never expire, and copy the key.</span></li>
                <li><span>Paste it below and press <strong>Connect</strong>.</span></li>
            </ol>
        @endif
        <form method="POST" action="{{ route('admin.workspace.calcom.connect') }}" class="ca-form">@csrf
            <input class="ws-input" type="password" name="api_key" required autocomplete="off" placeholder="Paste your Cal.com key (cal_live_…)" aria-label="Cal.com API key">
            <label class="ca-stage">New bookings go to<select class="ws-select is-sm" name="stage_id">@foreach ($stages as $st)<option value="{{ $st->id }}" @selected(($stageFor($calcom)?->id ?? $defaultStage?->id) === $st->id)>{{ $st->pipeline }} · {{ $st->name }}</option>@endforeach</select></label>
            <button class="ws-btn is-primary" type="submit">{{ $live($calcom) ? 'Save' : 'Connect' }}</button>
        </form>
        @if ($live($calcom))</details>@endif
        @error('api_key')<p class="ca-alert" role="alert">{{ $message }}</p>@enderror
    </section>

    {{-- Calendly --}}
    <section class="ca-card {{ $live($calendly) ? 'is-on' : '' }}" id="calendly">
        <div class="ca-head">
            @include('workspace::partials.app-logo', ['app' => 'calendly', 'size' => 44])
            <h2>Calendly</h2>
            @if ($status($calendly))<span class="ca-pill {{ $calendly->status === 'connected' ? 'is-on' : 'is-warn' }}">{{ $status($calendly) }}</span>@endif
        </div>
        <p class="ca-blurb">Bookings become leads. Send your link from any lead.</p>
        @if ($live($calendly))
            <p class="ca-account">{{ $calendly->data['label'] ?? 'Calendly' }}<small>New bookings go to {{ $stageFor($calendly)?->name ?? 'the first stage' }} · checked {{ $calendly->synced_at?->diffForHumans() ?? 'not yet' }}</small></p>
            @if (! empty($calendly->data['last_error']))<p class="ca-alert" role="alert">{{ $calendly->data['last_error'] }}</p>@endif
            <div class="ca-actions">
                <form method="POST" action="{{ route('admin.workspace.calendly.sync') }}">@csrf<button class="ws-btn is-sm">Check for bookings</button></form>
                <form method="POST" action="{{ route('admin.workspace.calendly.disconnect') }}" onsubmit="return confirm('Disconnect Calendly? Bookings already in the CRM stay.')">@csrf @method('DELETE')<button class="ws-btn is-sm is-ghost">Disconnect</button></form>
            </div>
            <details class="ca-more"><summary>Change token or stage</summary>
        @else
            <ol class="ca-steps">
                <li><span>Open Calendly's API page.</span><a class="ws-btn is-sm" href="{{ \Webkul\Workspace\Platform\Calendly::TOKEN_PAGE }}" target="_blank" rel="noopener">Open Calendly ↗</a></li>
                <li><span>Click <strong>Generate new token</strong>, name it <strong>BlackSync</strong>, and copy it.</span></li>
                <li><span>Paste it below and press <strong>Connect</strong>.</span></li>
            </ol>
        @endif
        <form method="POST" action="{{ route('admin.workspace.calendly.connect') }}" class="ca-form">@csrf
            <input class="ws-input" type="password" name="token" required autocomplete="off" placeholder="Paste your Calendly token" aria-label="Calendly personal access token">
            <label class="ca-stage">New bookings go to<select class="ws-select is-sm" name="stage_id">@foreach ($stages as $st)<option value="{{ $st->id }}" @selected(($stageFor($calendly)?->id ?? $defaultStage?->id) === $st->id)>{{ $st->pipeline }} · {{ $st->name }}</option>@endforeach</select></label>
            <button class="ws-btn is-primary" type="submit">{{ $live($calendly) ? 'Save' : 'Connect' }}</button>
        </form>
        @if ($live($calendly))</details>@endif
        @error('calendly')<p class="ca-alert" role="alert">{{ $message }}</p>@enderror
    </section>
</div>

<section class="ca-how">
    <h2>Booking from the CRM</h2>
    <div class="ca-how-row">
        <div><b>1</b><span>Open any lead and press <strong>Book a meeting</strong>.</span></div>
        <div><b>2</b><span>Pick the meeting type and a time. With Calendly, your page opens with their name and email filled in.</span></div>
        <div><b>3</b><span>The meeting lands on the lead and your CRM calendar. Your calendar app sends the invite.</span></div>
    </div>
    <p class="ws-muted">Keys and tokens are stored encrypted, belong to you alone, and each teammate connects their own.</p>
</section>
@endsection

@push('styles')
<style>
    .ca-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; margin-top: 18px; }
    .ca-card { display: flex; flex-direction: column; gap: 14px; padding: 18px; border: 1px solid var(--ws-border, #e4e7ec); border-radius: 16px; background: var(--ws-surface, #fff); }
    .ca-card.is-on { border-color: color-mix(in srgb, #12b76a 45%, var(--ws-border, #e4e7ec)); }
    .ca-head { display: flex; align-items: center; gap: 12px; }
    .ca-head h2 { flex: 1; min-width: 0; margin: 0; font-size: 16px; }
    .ca-blurb { margin: -6px 0 0; font-size: 13px; color: var(--ws-muted); }
    .ca-pill { flex: none; padding: 3px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 600; background: #f2f4f7; color: #475467; }
    .ca-pill.is-on { background: #ecfdf3; color: #067647; }
    .ca-pill.is-warn { background: #fffaeb; color: #b54708; }
    .ca-steps { margin: 0; padding: 0; list-style: none; counter-reset: ca; display: grid; gap: 10px; }
    .ca-steps li { counter-increment: ca; display: flex; align-items: center; gap: 10px; font-size: 13px; }
    .ca-steps li::before { content: counter(ca); flex: none; width: 22px; height: 22px; display: grid; place-items: center; border-radius: 50%; background: var(--ws-accent-soft, #fff1e8); color: var(--ws-accent, #f26b1d); font-weight: 700; font-size: 12px; }
    .ca-steps li span { flex: 1; }
    .ca-form { display: grid; gap: 8px; }
    .ca-stage { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--ws-muted); }
    .ca-stage select { flex: 1; min-width: 0; }
    .ca-account { margin: 0; font-weight: 600; font-size: 13.5px; word-break: break-word; }
    .ca-account small { display: block; margin-top: 2px; font-weight: 400; color: var(--ws-muted); font-size: 12px; }
    .ca-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: auto; }
    .ca-more summary { cursor: pointer; font-size: 12.5px; color: var(--ws-muted); margin-bottom: 8px; }
    .ca-alert { margin: 0; color: #b42318; font-size: 12.5px; }
    .ca-how { margin-top: 22px; padding: 18px; border-radius: 16px; background: var(--ws-subtle, #f9fafb); }
    .ca-how h2 { margin: 0 0 12px; font-size: 15px; }
    .ca-how-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 10px; }
    .ca-how-row div { display: flex; gap: 10px; font-size: 13px; }
    .ca-how-row b { flex: none; width: 22px; height: 22px; display: grid; place-items: center; border-radius: 50%; background: #111827; color: #fff; font-size: 12px; }
</style>
@endpush
