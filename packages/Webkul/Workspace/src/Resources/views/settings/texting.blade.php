@extends('workspace::settings._layout')
@section('title', 'Texting (SMS)')
@section('settings')
@php
    $phone = fn ($n) => preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', (string) $n, $m) ? "+1 ({$m[1]}) {$m[2]}-{$m[3]}" : $n;
    $status = $record['status'];
    $badge = ['draft' => ['Not registered', ''], 'submitting' => ['Submitting', ''], 'in_review' => ['In review', ''], 'approved' => ['Approved', 'is-ok'], 'needs_attention' => ['Needs attention', 'is-failed'], 'rejected' => ['Rejected', 'is-failed']][$status] ?? ['Not registered', ''];
    $v = fn ($k) => old($k, $form[$k] ?? '');
@endphp
<header><h1>Texting (SMS)</h1><p class="ws-muted">Text leads from your own Twilio account. Twilio bills you directly at their prices, with no markup from us. Register for A2P 10DLC once so carriers deliver your texts.</p></header>

@if ($errors->any())<p class="ws-flash is-error" role="alert">{{ $errors->first() }}</p>@endif
@if ($error)<p class="ws-flash is-error" role="alert">{{ $error }}</p>@endif

<div class="tx-strip">
    <div><small>Twilio</small><b>{{ $connected ? ($account ?: 'Connected') : 'Not connected' }}</b></div>
    <div><small>Texting number</small><b>{{ $from ? $phone($from) : 'Not chosen' }}</b></div>
    <div><small>A2P registration</small><b><span class="ws-badge {{ $badge[1] }}">{{ $badge[0] }}</span></b></div>
    <div><small>Last 7 days</small><b>{{ $stats['sent'] }} sent · {{ $stats['received'] }} received</b>@if ($stats['failed'])<em class="tx-bad">{{ $stats['failed'] }} not delivered</em>@endif</div>
    <div><small>Opted out by text</small><b>{{ $stats['optouts'] }}</b></div>
</div>

{{-- 1. Connect --}}
<section class="ws-section tx-step {{ $connected ? 'is-done' : 'is-now' }}">
    <header><h2><span class="tx-num">1</span> Connect your Twilio account</h2>@if ($connected)<span class="ws-badge is-ok">Connected</span>@endif</header>
    <div class="ws-section-body">
        @if (! $connected)
            <ol class="tx-help">
                <li>Sign in at <a class="ws-link" href="https://console.twilio.com" target="_blank" rel="noopener">console.twilio.com</a> (or create a free account).</li>
                <li>On the Console home page, copy the <b>Account SID</b> and the <b>Auth Token</b> (click Show).</li>
                <li>Paste both below. We check them with Twilio before saving, and store them encrypted.</li>
            </ol>
            <form method="POST" action="{{ route('admin.workspace.texting.connect') }}" class="tx-row">@csrf
                <label class="ws-field">Account SID<input class="ws-input" name="account_sid" required pattern="AC[a-fA-F0-9]{32}" placeholder="AC…" autocomplete="off" spellcheck="false" value="{{ old('account_sid') }}"></label>
                <label class="ws-field">Auth Token<input class="ws-input" name="auth_token" type="password" required minlength="16" autocomplete="new-password" spellcheck="false"></label>
                <button class="ws-btn is-primary">Connect Twilio</button>
            </form>
        @else
            <p class="ws-muted">Account <b>{{ $account }}</b> · {{ substr((string) $sid, 0, 6) }}…{{ substr((string) $sid, -4) }}@if ($trial) · <span class="tx-bad">Trial account: it can only text numbers you verify in Twilio until you upgrade.</span>@endif</p>
            <form method="POST" action="{{ route('admin.workspace.texting.disconnect') }}" data-ws-confirm="Disconnect Twilio? Texts go back to the default provider. Your Twilio account and numbers are not changed.">@csrf<button class="ws-btn is-ghost is-sm">Disconnect</button></form>
        @endif
    </div>
</section>

{{-- 2. Number --}}
<section class="ws-section tx-step {{ $from ? 'is-done' : ($connected ? 'is-now' : '') }}">
    <header><h2><span class="tx-num">2</span> Choose your texting number</h2>@if ($from)<span class="ws-badge is-ok">{{ $phone($from) }}</span>@endif</header>
    <div class="ws-section-body">
        @if (! $connected)
            <p class="ws-muted">Connect Twilio first.</p>
        @else
            @php($smsNumbers = array_values(array_filter($numbers, fn ($n) => $n['sms'])))
            @forelse ($smsNumbers as $n)
                <div class="ws-module-row"><div style="flex:1"><strong>{{ $phone($n['number']) }}</strong><p class="ws-muted">{{ $n['name'] }}{{ $n['voice'] ? ' · voice and text' : ' · text only' }}</p></div>
                    @if ($from === $n['number'])<span class="ws-badge is-ok">In use</span>
                    @else<form method="POST" action="{{ route('admin.workspace.texting.number') }}" data-ws-confirm="Text from {{ $n['number'] }}? Replies to this number will land in the CRM's Conversations (we point its incoming-text address here; you can change it back in Twilio).">@csrf<input type="hidden" name="number" value="{{ $n['number'] }}"><button class="ws-btn is-sm">Use this number</button></form>@endif
                </div>
            @empty
                <p class="ws-muted">No text-capable numbers on this Twilio account yet. Buy a local number in the Twilio Console (Phone Numbers → Buy a number, about $1.15 a month), then refresh this page.</p>
            @endforelse
            @if ($from)
                <form method="POST" action="{{ route('admin.workspace.texting.test') }}" class="tx-row" style="margin-top:12px">@csrf
                    <label class="ws-field">Send a test text to your own phone<input class="ws-input" name="to" placeholder="+13135551234" pattern="\+1[0-9]{10}" required inputmode="tel"></label>
                    <button class="ws-btn">Send test</button>
                </form>
            @endif
        @endif
    </div>
</section>

{{-- 3. A2P --}}
<section class="ws-section tx-step {{ $status === 'approved' ? 'is-done' : ($from ? 'is-now' : '') }}" id="a2p">
    <header><h2><span class="tx-num">3</span> Register for A2P 10DLC</h2><span class="ws-badge {{ $badge[1] }}">{{ $badge[0] }}</span></header>
    <div class="ws-section-body">
        <p class="ws-muted">US carriers block business texts from unregistered numbers. Fill this in once; we check it for the usual rejection reasons, file it on your Twilio account, and follow it through to approval. Most registrations finish in 2 to 7 business days.</p>

        @if ($record['submitted_at'])
            <ol class="tx-timeline">
                @foreach ($timeline as $t)
                    <li class="is-{{ $t['state'] }}"><i></i><div><b>{{ $t['label'] }}</b><span>{{ ['done' => 'Approved', 'waiting' => 'In review', 'failed' => 'Needs changes', 'todo' => 'Not started'][$t['state']] }}</span><p>{{ $t['detail'] }}</p></div></li>
                @endforeach
            </ol>
            @if ($record['error'])<p class="ws-flash is-error" role="alert">{{ $record['error'] }}</p>@endif
            <div class="tx-row">
                <form method="POST" action="{{ route('admin.workspace.texting.refresh') }}">@csrf<button class="ws-btn is-sm">Check status now</button></form>
                @if (in_array($status, ['needs_attention', 'rejected'], true))<form method="POST" action="{{ route('admin.workspace.texting.reopen') }}">@csrf<button class="ws-btn is-sm is-primary">Edit and resubmit</button></form>@endif
                <span class="ws-faint">{{ $record['checked_at'] ? 'Checked '.\Illuminate\Support\Carbon::parse($record['checked_at'])->diffForHumans() : 'Checked automatically every hour' }}</span>
            </div>
        @endif

        @if (! $locked)
        <form class="tx-wizard" data-tx-form data-ready="{{ $record['id'] && ! array_filter($checks, fn ($c) => $c['level'] === 'fix') ? '1' : '' }}" data-save="{{ route('admin.workspace.texting.save') }}" data-draft="{{ route('admin.workspace.texting.draft') }}">
            <nav class="tx-tabs" role="tablist">
                @foreach (['Business', 'Representative', 'Campaign', 'Review'] as $i => $tab)<button type="button" role="tab" data-tx-tab="{{ $i }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}"><span>{{ $i + 1 }}</span>{{ $tab }}</button>@endforeach
            </nav>

            <fieldset data-tx-pane="0">
                @if ($profiles)
                    <label class="ws-field is-wide">Use a business profile you already have in Twilio <span class="ws-faint">(optional, skips most of this page)</span>
                        <select class="ws-select" name="existing_profile"><option value="">No, enter my business below</option>@foreach ($profiles as $p)<option value="{{ $p['sid'] }}" @selected($v('existing_profile') === $p['sid'])>{{ $p['name'] }} ({{ str_replace('-', ' ', $p['status']) }})</option>@endforeach</select></label>
                @endif
                <div class="tx-grid">
                    <label class="ws-field is-wide">Legal business name <span class="ws-faint">exactly as on your IRS EIN letter</span><input class="ws-input" name="business_name" value="{{ $v('business_name') }}" maxlength="150"></label>
                    <label class="ws-field">Business type<select class="ws-select" name="business_type"><option value="">Choose…</option>@foreach ($types as $t)<option @selected($v('business_type') === $t)>{{ $t }}</option>@endforeach</select></label>
                    <label class="ws-field">EIN<input class="ws-input" name="ein" value="{{ $v('ein') }}" placeholder="12-3456789" inputmode="numeric" maxlength="10"></label>
                    <label class="ws-field">Industry<select class="ws-select" name="industry"><option value="">Choose…</option>@foreach ($industries as $k => $label)<option value="{{ $k }}" @selected($v('industry') === $k)>{{ $label }}</option>@endforeach</select></label>
                    <label class="ws-field">Company type<select class="ws-select" name="company_type">@foreach (['private' => 'Private', 'public' => 'Public (stock market)', 'non-profit' => 'Non-profit', 'government' => 'Government'] as $k => $label)<option value="{{ $k }}" @selected($v('company_type') === $k)>{{ $label }}</option>@endforeach</select></label>
                    <label class="ws-field is-wide">Website<input class="ws-input" name="website" value="{{ $v('website') }}" placeholder="https://yourcompany.com" type="url"></label>
                    <label class="ws-field" data-tx-public>Stock exchange<input class="ws-input" name="stock_exchange" value="{{ $v('stock_exchange') }}" placeholder="NASDAQ"></label>
                    <label class="ws-field" data-tx-public>Ticker<input class="ws-input" name="stock_ticker" value="{{ $v('stock_ticker') }}"></label>
                    <label class="ws-field is-wide">Street address<input class="ws-input" name="street" value="{{ $v('street') }}" autocomplete="address-line1"></label>
                    <label class="ws-field">Suite / unit<input class="ws-input" name="street2" value="{{ $v('street2') }}" autocomplete="address-line2"></label>
                    <label class="ws-field">City<input class="ws-input" name="city" value="{{ $v('city') }}" autocomplete="address-level2"></label>
                    <label class="ws-field">State<input class="ws-input" name="region" value="{{ $v('region') }}" maxlength="2" placeholder="MI" autocomplete="address-level1"></label>
                    <label class="ws-field">ZIP<input class="ws-input" name="postal_code" value="{{ $v('postal_code') }}" inputmode="numeric" autocomplete="postal-code"></label>
                </div>
            </fieldset>

            <fieldset data-tx-pane="1" hidden>
                <p class="ws-muted">The person carriers can contact about this registration. Twilio may email them to confirm the brand.</p>
                <div class="tx-grid">
                    <label class="ws-field">First name<input class="ws-input" name="rep_first" value="{{ $v('rep_first') }}"></label>
                    <label class="ws-field">Last name<input class="ws-input" name="rep_last" value="{{ $v('rep_last') }}"></label>
                    <label class="ws-field">Email<input class="ws-input" name="rep_email" type="email" value="{{ $v('rep_email') }}"></label>
                    <label class="ws-field">Mobile phone<input class="ws-input" name="rep_phone" value="{{ $v('rep_phone') }}" placeholder="+13135551234" inputmode="tel"></label>
                    <label class="ws-field">Job title<input class="ws-input" name="rep_title" value="{{ $v('rep_title') }}" placeholder="Owner"></label>
                    <label class="ws-field">Position<select class="ws-select" name="rep_position">@foreach ($positions as $p)<option @selected($v('rep_position') === $p)>{{ $p }}</option>@endforeach</select></label>
                </div>
            </fieldset>

            <fieldset data-tx-pane="2" hidden>
                <div class="tx-grid">
                    <label class="ws-field is-wide">Brand size
                        <select class="ws-select" name="brand_type">
                            <option value="low_volume" @selected($v('brand_type') !== 'standard')>Low volume: under 6,000 texts a day (lowest Twilio fees, best for most teams)</option>
                            <option value="standard" @selected($v('brand_type') === 'standard')>Standard: higher volume (adds a vetting fee, higher throughput)</option>
                        </select></label>
                    <label class="ws-field is-wide">What are the texts for?<select class="ws-select" name="usecase">@foreach ($usecases as $k => $label)<option value="{{ $k }}" @selected($v('usecase') === $k)>{{ $label }}</option>@endforeach</select></label>
                </div>
                <div class="tx-drafthead"><p class="ws-muted">Reviewers read these word for word. Start from our draft and make it true for your business.</p><button type="button" class="ws-btn is-sm" data-tx-draft>Draft it for me</button></div>
                <label class="ws-field is-wide">Campaign description <span class="ws-faint">who gets the texts and why</span><textarea class="ws-textarea" name="description" rows="3" maxlength="1600">{{ $v('description') }}</textarea></label>
                <label class="ws-field is-wide">How people opt in <span class="ws-faint">where they give their number and the exact consent words</span><textarea class="ws-textarea" name="message_flow" rows="5" maxlength="1600">{{ $v('message_flow') }}</textarea></label>
                @foreach ([1, 2, 3] as $n)
                    <label class="ws-field is-wide">Sample message {{ $n }}@if ($n === 3) <span class="ws-faint">(optional)</span>@endif<textarea class="ws-textarea" name="sample_{{ $n }}" rows="2" maxlength="1024">{{ $v('sample_'.$n) }}</textarea></label>
                @endforeach
                <div class="tx-checks">
                    <label><input type="checkbox" name="has_links" value="1" @checked($v('has_links'))> Messages will include links</label>
                    <label><input type="checkbox" name="has_phone" value="1" @checked($v('has_phone'))> Messages will include phone numbers</label>
                </div>
                <div class="tx-grid">
                    <label class="ws-field">Privacy policy link<input class="ws-input" name="privacy_url" type="url" value="{{ $v('privacy_url') }}" placeholder="https://yourcompany.com/privacy"></label>
                    <label class="ws-field">Terms link<input class="ws-input" name="terms_url" type="url" value="{{ $v('terms_url') }}" placeholder="https://yourcompany.com/terms"></label>
                </div>
            </fieldset>

            <fieldset data-tx-pane="3" hidden>
                <div class="tx-review-head"><p class="ws-muted">We check what carriers usually reject. Fix the red items; the tips raise your chance of a first-time approval.</p><button type="button" class="ws-btn is-sm" data-tx-deep>Check my website too</button></div>
                <ul class="tx-findings" data-tx-findings>
                    @foreach ($checks as $c)<li class="is-{{ $c['level'] }}" data-field="{{ $c['field'] }}">{{ $c['message'] }}</li>@endforeach
                </ul>
            </fieldset>

            <div class="tx-foot"><span class="ws-faint" data-tx-saved>Saved as you type</span><button type="button" class="ws-btn" data-tx-prev hidden>Back</button><button type="button" class="ws-btn is-primary" data-tx-next>Next</button></div>
        </form>

        <form method="POST" action="{{ route('admin.workspace.texting.submit') }}" class="tx-submit" data-tx-submit hidden>@csrf
            <div class="tx-fees">
                <b>Twilio's fees, charged to your Twilio account</b>
                <p>A one-time brand registration fee and a one-time campaign review fee, then a small monthly campaign fee, plus Twilio's per-text price. Low-volume brands pay the least (roughly $20 to start and a few dollars a month at Twilio's current prices). <a class="ws-link" href="https://help.twilio.com/articles/1260803965530" target="_blank" rel="noopener">See Twilio's current A2P fees</a>.</p>
                <label><input type="checkbox" name="fees" value="1" required> I understand Twilio will charge these fees to my Twilio account</label>
            </div>
            <button class="ws-btn is-primary" @disabled(! $from)>Submit registration to Twilio</button>
            @if (! $from)<span class="ws-faint">Choose your texting number first.</span>@endif
        </form>
        @endif
    </div>
</section>

{{-- 4. Templates and automation --}}
<section class="ws-section">
    <header><h2>Saved texts</h2><span class="ws-badge">{{ count($templates) }}</span></header>
    <div class="ws-section-body">
        <p class="ws-muted">One tap in any lead's Text box. Fields fill in for each lead: <code>{first_name}</code> <code>{company}</code> <code>{my_name}</code> <code>{business}</code>.</p>
        @foreach ($templates as $t)
            <div class="ws-module-row"><div style="flex:1"><strong>{{ $t->title }}</strong><p class="ws-muted">{{ \Illuminate\Support\Str::limit($t->body, 160) }}</p></div>
                <form method="POST" action="{{ route('admin.workspace.texting.templates.delete', $t->id) }}" data-ws-confirm="Remove the saved text “{{ $t->title }}”?">@csrf @method('DELETE')<button class="ws-btn is-ghost is-sm">Remove</button></form></div>
        @endforeach
        <form method="POST" action="{{ route('admin.workspace.texting.templates.store') }}" class="tx-template">@csrf
            <label class="ws-field">Name<input class="ws-input" name="title" required maxlength="80" placeholder="First touch"></label>
            <label class="ws-field is-wide">Text<textarea class="ws-textarea" name="body" required maxlength="1600" rows="3" placeholder="Hi {first_name}, this is {my_name} with {business}. Do you have a minute today?"></textarea></label>
            <button class="ws-btn">Save text</button>
        </form>
    </div>
</section>

<section class="ws-section">
    <header><h2>Missed-call text-back</h2><span class="ws-badge {{ $auto['missed_on'] ? 'is-ok' : '' }}">{{ $auto['missed_on'] ? 'On' : 'Off' }}</span></header>
    <div class="ws-section-body">
        <p class="ws-muted">When someone calls your number and nobody picks up, they get one text from your Twilio number so the lead does not go cold. At most once every 12 hours per caller, never to do-not-contact numbers or your team's own phones.@if (! $from) <b>Needs a Twilio texting number first.</b>@endif</p>
        <form method="POST" action="{{ route('admin.workspace.texting.automations') }}">@csrf
            <label class="tx-switch"><input type="checkbox" name="missed_on" value="1" @checked($auto['missed_on']) @disabled(! $from)> Text callers we miss</label>
            <label class="ws-field is-wide" style="margin-top:8px">Text<textarea class="ws-textarea" name="missed_text" rows="3" maxlength="480">{{ old('missed_text', $auto['missed_text']) }}</textarea></label>
            <button class="ws-btn" @disabled(! $from)>Save</button>
        </form>
    </div>
</section>

<style>
.tx-template{display:grid;grid-template-columns:1fr;gap:6px;margin-top:12px}.tx-template .ws-btn{justify-self:start}
.tx-switch{display:inline-flex;align-items:center;gap:8px;font-weight:600}
.tx-strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:0 0 16px}
.tx-strip>div{background:var(--cb-panel,#fff);border:1px solid var(--cb-line,#e5e7eb);border-radius:14px;padding:10px 12px}
.tx-strip small{display:block;font-size:11px;color:var(--cb-muted,#667085);text-transform:uppercase;letter-spacing:.04em}.tx-strip b{display:block;font-size:14px;margin-top:2px}.tx-strip em{display:block;font-style:normal;font-size:12px}
.tx-bad{color:#b42318}
.tx-step header h2{display:flex;align-items:center;gap:10px}
.tx-num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:var(--cb-well,#f2f4f7);font-size:12px;font-weight:800}
.tx-step.is-now .tx-num{background:#e8590c;color:#fff}.tx-step.is-done .tx-num{background:#12b76a;color:#fff}
.tx-help{margin:0 0 12px;padding-left:18px;font-size:13.5px;line-height:1.7}
.tx-row{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end}
.tx-row .ws-field{flex:1;min-width:220px}
.tx-tabs{display:flex;gap:6px;margin:12px 0 14px;overflow-x:auto}
.tx-tabs button{display:flex;align-items:center;gap:7px;border:1px solid var(--cb-line,#e5e7eb);background:var(--cb-panel,#fff);border-radius:999px;padding:7px 13px;font:inherit;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap;color:inherit}
.tx-tabs button span{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:var(--cb-well,#f2f4f7);font-size:11px}
.tx-tabs button[aria-selected=true]{background:#1a1a1a;color:#fff;border-color:#1a1a1a}.tx-tabs button[aria-selected=true] span{background:#e8590c;color:#fff}
.tx-tabs button.has-fix span{background:#fee4e2;color:#b42318}
.tx-wizard fieldset{border:0;padding:0;margin:0}
.tx-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 14px}.tx-grid .is-wide,.tx-wizard>fieldset>.is-wide{grid-column:1/-1}
.tx-wizard .ws-field{display:flex;flex-direction:column;gap:4px;margin-bottom:8px}
.tx-wizard .ws-field.has-fix input,.tx-wizard .ws-field.has-fix select,.tx-wizard .ws-field.has-fix textarea{border-color:#f04438}
.tx-wizard .ws-field small.tx-note{font-size:12px;color:#b42318}.tx-wizard .ws-field small.tx-note.is-tip{color:#b54708}
.tx-drafthead,.tx-review-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:8px 0}
.tx-checks{display:flex;gap:16px;flex-wrap:wrap;margin:6px 0 12px;font-size:13.5px}
.tx-findings{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px}
.tx-findings li{padding:9px 12px;border-radius:10px;font-size:13.5px;line-height:1.45}
.tx-findings li.is-fix{background:#fef3f2;color:#912018}.tx-findings li.is-tip{background:#fffaeb;color:#93370d}.tx-findings li.is-ok{background:#ecfdf3;color:#05603a}
.tx-foot{display:flex;align-items:center;gap:8px;justify-content:flex-end;margin-top:14px}.tx-foot [data-tx-saved]{margin-right:auto}
.tx-submit{margin-top:16px;display:flex;flex-direction:column;gap:10px;align-items:flex-start}
.tx-fees{background:#fff4e6;border:1px solid #ffd8a8;border-radius:12px;padding:12px 14px;font-size:13.5px}.tx-fees p{margin:4px 0 8px}
.tx-timeline{list-style:none;margin:12px 0;padding:0;display:flex;flex-direction:column;gap:2px}
.tx-timeline li{display:grid;grid-template-columns:22px 1fr;gap:10px;padding:8px 0}
.tx-timeline i{width:14px;height:14px;border-radius:50%;margin-top:3px;background:var(--cb-line,#d0d5dd)}
.tx-timeline .is-done i{background:#12b76a}.tx-timeline .is-waiting i{background:#f79009;box-shadow:0 0 0 4px #fef0c7}.tx-timeline .is-failed i{background:#f04438}
.tx-timeline b{font-size:14px}.tx-timeline span{margin-left:8px;font-size:12px;color:var(--cb-muted,#667085)}.tx-timeline p{margin:2px 0 0;font-size:12.5px;color:var(--cb-muted,#667085)}
@media(max-width:700px){.tx-grid{grid-template-columns:1fr}}
</style>

<script>
(() => {
    const form = document.querySelector('[data-tx-form]');
    if (!form) return;
    const csrf = document.querySelector('meta[name=csrf-token]')?.content || '';
    const panes = [...form.querySelectorAll('[data-tx-pane]')];
    const tabs = [...form.querySelectorAll('[data-tx-tab]')];
    const prev = form.querySelector('[data-tx-prev]'), next = form.querySelector('[data-tx-next]');
    const submit = document.querySelector('[data-tx-submit]');
    const saved = form.querySelector('[data-tx-saved]');
    const paneOf = {};
    panes.forEach((p, i) => p.querySelectorAll('[name]').forEach((el) => (paneOf[el.name] = i)));
    let at = 0, timer = null, ready = form.dataset.ready === '1';
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const show = (i) => {
        at = Math.max(0, Math.min(panes.length - 1, i));
        panes.forEach((p, n) => (p.hidden = n !== at));
        tabs.forEach((t, n) => t.setAttribute('aria-selected', String(n === at)));
        prev.hidden = at === 0;
        next.hidden = at === panes.length - 1;
        submit.hidden = at !== panes.length - 1 || !ready;
        if (at === panes.length - 1) save(false);
    };
    tabs.forEach((t, i) => t.addEventListener('click', () => show(i)));
    prev.addEventListener('click', () => show(at - 1));
    next.addEventListener('click', () => show(at + 1));

    const togglePublic = () => form.querySelectorAll('[data-tx-public]').forEach((el) => (el.hidden = form.elements.company_type.value !== 'public'));
    form.elements.company_type.addEventListener('change', togglePublic);
    togglePublic();

    const render = (checks) => {
        form.querySelectorAll('.tx-note').forEach((n) => n.remove());
        form.querySelectorAll('.has-fix').forEach((n) => n.classList.remove('has-fix'));
        tabs.forEach((t) => t.classList.remove('has-fix'));
        checks.forEach((c) => {
            const field = form.elements[c.field];
            const label = field && (field.closest ? field.closest('label') : null);
            if (label && !label.querySelector('.tx-note')) {
                label.insertAdjacentHTML('beforeend', `<small class="tx-note ${c.level === 'tip' ? 'is-tip' : ''}">${esc(c.message)}</small>`);
                if (c.level === 'fix') label.classList.add('has-fix');
            }
            if (c.level === 'fix' && paneOf[c.field] !== undefined) tabs[paneOf[c.field]].classList.add('has-fix');
        });
        const list = form.querySelector('[data-tx-findings]');
        list.innerHTML = checks.length ? checks.map((c) => `<li class="is-${c.level}">${esc(c.message)}</li>`).join('') : '<li class="is-ok">Everything carriers usually check looks right.</li>';
    };

    async function save(deep) {
        saved.textContent = 'Saving…';
        const body = new FormData(form);
        if (deep) body.set('deep', '1');
        try {
            const r = await fetch(form.dataset.save, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
            const json = await r.json();
            if (!r.ok) throw new Error(json.message || 'Could not save.');
            ready = json.ready;
            render(json.checks);
            saved.textContent = 'Saved' + (ready ? ' · ready to submit' : '');
            submit.hidden = at !== panes.length - 1 || !ready;
        } catch (e) { saved.textContent = e.message; }
    }
    form.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => save(false), 900); });
    form.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(() => save(false), 300); });

    form.querySelector('[data-tx-deep]').addEventListener('click', async (e) => { e.currentTarget.disabled = true; await save(true); e.currentTarget.disabled = false; });

    form.querySelector('[data-tx-draft]').addEventListener('click', async () => {
        const filled = ['description', 'message_flow', 'sample_1', 'sample_2'].some((k) => form.elements[k].value.trim());
        if (filled && !confirm('Replace what you wrote with the draft?')) return;
        const body = new FormData();
        ['business_name', 'website', 'industry'].forEach((k) => body.set(k, form.elements[k].value));
        const r = await fetch(form.dataset.draft, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
        const d = await r.json();
        Object.entries(d).forEach(([k, val]) => { if (form.elements[k]) form.elements[k].value = val; });
        save(false);
    });
})();
</script>
@endsection
