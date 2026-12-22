@if(bouncer()->hasPermission('workspace.edit'))
@php($wsPhoneUrls = ['state' => route('admin.workspace.phone.state'), 'recentCall' => route('admin.workspace.calls.recent'), 'caller' => route('admin.workspace.phone.caller'), 'preferences' => route('admin.workspace.phone.preferences'), 'token' => route('admin.workspace.phone.token'), 'dial' => route('admin.workspace.phone.dial'), 'lead' => route('admin.workspace.leads.view', '__ID__')])
<div class="ws-phone" data-ws-phone data-urls="{{ json_encode($wsPhoneUrls) }}">
    <button type="button" class="cw-icon-button ws-phone-toggle" data-ws-phone-toggle aria-label="Phone" aria-haspopup="dialog" aria-expanded="false">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 17])<span class="ws-phone-live" data-ws-phone-live hidden></span></button>
    <section class="ws-phone-panel" data-ws-phone-panel role="dialog" aria-label="Phone" hidden>
        <header class="ws-phone-head"><span>Phone</span><div style="display:flex;align-items:center;gap:8px"><a class="ws-btn is-sm" href="{{ route('admin.workspace.parallel.index') }}">Parallel dialer</a><a class="ws-phone-icon-link" data-ws-phone-settings href="{{ route('admin.workspace.phone_numbers.index') }}" title="Manage phone numbers" aria-label="Manage phone numbers">@include('workspace::partials.icon', ['name' => 'settings', 'size' => 16])</a><button type="button" class="ws-btn is-ghost is-icon" data-ws-phone-close aria-label="Close phone">@include('workspace::partials.icon',['name'=>'x','size'=>16])</button></div></header>

        <div class="ws-phone-setup" data-ws-phone-setup hidden>
            <p>Calling isn't set up yet.</p>
            <a class="ws-btn is-primary is-sm" href="{{ route('admin.workspace.phone_numbers.index') }}">Set up phone numbers</a>
        </div>

        <div class="ws-phone-incoming" data-ws-phone-incoming hidden>
            <div class="ws-phone-call-who"><span class="ws-phone-incoming-label">Incoming call</span><strong data-ws-phone-incoming-number></strong><a class="ws-link" data-ws-phone-incoming-lead href="#" hidden>Open lead</a></div>
            <div class="ws-phone-call-actions">
                <button type="button" class="ws-btn is-danger" data-ws-phone-decline>Decline</button>
                <button type="button" class="ws-btn is-primary" data-ws-phone-answer>Answer</button>
            </div>
        </div>

        <div data-ws-phone-body hidden>
            <div class="ws-phone-call" data-ws-phone-call hidden>
                <div class="ws-phone-call-who"><strong data-ws-phone-call-number></strong><span data-ws-phone-call-status>Calling…</span></div>
                <div class="ws-phone-call-time" data-ws-phone-call-time>0:00</div>
                <div class="ws-phone-keypad" data-ws-phone-keypad hidden>@foreach(['1','2','3','4','5','6','7','8','9','*','0','#'] as $key)<button type="button" data-ws-phone-dtmf="{{ $key }}">{{ $key }}</button>@endforeach</div>
                <div class="ws-phone-call-actions">
                    <button type="button" class="ws-btn" data-ws-phone-mute>Mute</button>
                    <button type="button" class="ws-btn" data-ws-phone-keys>Keypad</button>
                    <button type="button" class="ws-btn is-danger" data-ws-phone-hangup>Hang up</button>
                </div>
            </div>

            <div data-ws-phone-settings-body>
                <div class="ws-phone-row">
                    <label class="ws-phone-label" for="ws-phone-caller">Caller ID</label>
                    <select class="ws-select" id="ws-phone-caller" data-ws-phone-caller></select>
                </div>
                <div class="ws-phone-row">
                    <span class="ws-phone-label">Call using</span>
                    <div class="ws-phone-segment" role="radiogroup" aria-label="Call using">
                        <button type="button" role="radio" data-ws-phone-mode="browser">This browser</button>
                        <button type="button" role="radio" data-ws-phone-mode="bridge">Call my phone</button>
                    </div>
                </div>
                <div class="ws-phone-row" data-ws-phone-bridge hidden>
                    <label class="ws-phone-label" for="ws-phone-mine">My phone</label>
                    <input class="ws-input" id="ws-phone-mine" type="tel" placeholder="+14155551234" data-ws-phone-mine>
                    <small class="ws-muted">We ring this phone first, then connect the lead.</small>
                </div>
                <div class="ws-phone-row is-inline">
                    <span class="ws-phone-label">Auto-record calls</span>
                    <label class="ws-switch"><input type="checkbox" data-ws-phone-record><span></span></label>
                </div>

                <div data-ws-phone-audio>
                    <h3 class="ws-phone-subhead">Audio settings</h3>
                    <div class="ws-phone-device"><label for="ws-phone-output">Output</label><select class="ws-select" id="ws-phone-output" data-ws-phone-device="speaker"></select><button type="button" class="ws-phone-play" data-ws-phone-test="speaker" aria-label="Test output">▶</button></div>
                    <div class="ws-phone-device"><label for="ws-phone-ring">Ringing</label><select class="ws-select" id="ws-phone-ring" data-ws-phone-device="ringtone"></select><button type="button" class="ws-phone-play" data-ws-phone-test="ringtone" aria-label="Test ringing">▶</button></div>
                    <div class="ws-phone-device"><label for="ws-phone-mic">Microphone</label><select class="ws-select" id="ws-phone-mic" data-ws-phone-device="microphone"></select><span></span></div>
                    <div class="ws-phone-meter" data-ws-phone-meter aria-hidden="true">@for($i = 0; $i < 10; $i++)<i></i>@endfor</div>
                </div>
            </div>
            <p class="ws-error" data-ws-phone-error role="alert" hidden></p>
        </div>

        <form class="ws-phone-dialer" data-ws-phone-dialer>
            <input class="ws-input" type="tel" placeholder="Dial a number…" autocomplete="off" data-ws-phone-number aria-label="Number to call">
            <button type="submit" class="ws-phone-dial" aria-label="Call">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 18])</button>
        </form>
    </section>
</div>
@endif
