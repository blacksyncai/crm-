<script>
(function () {
    'use strict';

    if (document.body.classList.contains('ws-embedded')) {
        try { window.wsPhone = window.parent.wsPhone; } catch (e) {}
        return;
    }

    const root = document.querySelector('[data-ws-phone]');
    if (! root || ! window.ws) return;

    const ws = window.ws;
    const urls = JSON.parse(root.dataset.urls);
    const $ = (selector) => root.querySelector(selector);
    const toggle = $('[data-ws-phone-toggle]');
    const panel = $('[data-ws-phone-panel]');
    const body = $('[data-ws-phone-body]');
    const errorBox = $('[data-ws-phone-error]');
    const callerSelect = $('[data-ws-phone-caller]');
    const recordBox = $('[data-ws-phone-record]');
    const mine = $('[data-ws-phone-mine]');
    const numberInput = $('[data-ws-phone-number]');
    const dialButton = $('.ws-phone-dial');
    const callView = $('[data-ws-phone-call]');
    const settingsView = $('[data-ws-phone-settings-body]');
    const SDK_URL = 'https://cdn.plivo.com/sdk/browser/v2/plivo.min.js';
    const DEVICE_KEY = 'ws-phone-devices';

    let state = null;
    let client = null;
    let loginPromise = null;
    let activeCall = null;
    let timer = null;
    let meter = null;
    let incoming = null;
    let titleTimer = null;
    let originalTitle = null;
    const incomingView = $('[data-ws-phone-incoming]');

    /* ---------- helpers ---------- */
    function showError(message) {
        errorBox.textContent = message || '';
        errorBox.hidden = ! message;
    }

    function pretty(number) {
        const match = /^\+1(\d{3})(\d{3})(\d{4})$/.exec(number || '');
        return match ? '+1 ' + match[1] + '-' + match[2] + '-' + match[3] : (number || '');
    }

    function normalize(raw) {
        const value = String(raw || '').trim();
        const digits = value.replace(/\D/g, '');
        if (! digits) return null;
        if (value.startsWith('+')) return /^[1-9]\d{7,14}$/.test(digits) ? '+' + digits : null;
        if (digits.length === 10) return '+1' + digits;
        if (digits.length === 11 && digits.startsWith('1')) return '+' + digits;
        return /^[1-9]\d{7,14}$/.test(digits) ? '+' + digits : null;
    }

    function savedDevices() {
        try { return JSON.parse(localStorage.getItem(DEVICE_KEY) || '{}'); } catch (e) { return {}; }
    }

    async function savePreference(values) {
        try {
            const data = await ws.request('POST', urls.preferences, values);
            state.preferences = data.preferences;
            showError('');
        } catch (error) {
            showError(error.message);
        }
    }

    /* ---------- state & rendering ---------- */
    async function load() {
        try {
            state = await ws.request('GET', urls.state);
        } catch (error) {
            showError(error.message);
            return;
        }
        $('[data-ws-phone-setup]').hidden = state.configured;
        body.hidden = ! state.configured;
        $('[data-ws-phone-dialer]').hidden = ! state.configured;
        if (! state.configured) return;

        const prefs = state.preferences;
        callerSelect.innerHTML = '';
        if (! prefs.caller_id) callerSelect.append(new Option(state.numbers.length ? 'Choose a number…' : 'No CRM number yet', ''));
        state.numbers.forEach(function (number) {
            const option = new Option(pretty(number.number) + (number.alias ? ' · ' + number.alias : (number.region ? ' · ' + number.region.replace(/, UNITED STATES$/, '') : '')), number.number);
            option.selected = number.number === prefs.caller_id;
            callerSelect.append(option);
        });
        callerSelect.append(new Option('＋ Claim a number by state…', '__claim__'));
        recordBox.checked = !! prefs.record;
        mine.value = prefs.my_number || '';
        renderMode(prefs.mode);
    }

    function renderMode(mode) {
        root.querySelectorAll('[data-ws-phone-mode]').forEach(function (button) {
            button.setAttribute('aria-checked', String(button.dataset.wsPhoneMode === mode));
        });
        $('[data-ws-phone-bridge]').hidden = mode !== 'bridge';
        $('[data-ws-phone-audio]').hidden = mode !== 'browser';
        if (mode === 'browser' && ! panel.hidden) startDevices();
        else stopMeter();
    }

    /* ---------- audio devices & mic meter ---------- */
    async function startDevices() {
        root.querySelectorAll('[data-ws-phone-device]').forEach(function (select) {
            if (! select.options.length) select.append(new Option('System default', 'default'));
        });
        if (! navigator.mediaDevices || ! navigator.mediaDevices.enumerateDevices) return;
        let devices = await navigator.mediaDevices.enumerateDevices();
        if (! devices.some((device) => device.label)) {
            try {
                const probe = await navigator.mediaDevices.getUserMedia({ audio: true });
                probe.getTracks().forEach((track) => track.stop());
                devices = await navigator.mediaDevices.enumerateDevices();
            } catch (e) {
                showError('Allow microphone access in your browser to call from here.');
                return;
            }
        }
        const chosen = savedDevices();
        root.querySelectorAll('[data-ws-phone-device]').forEach(function (select) {
            const kind = select.dataset.wsPhoneDevice;
            const list = devices.filter((device) => device.kind === (kind === 'microphone' ? 'audioinput' : 'audiooutput'));
            select.innerHTML = '';
            select.append(new Option('System default', 'default'));
            list.filter((device) => device.deviceId !== 'default').forEach(function (device, index) {
                select.append(new Option(device.label || (kind === 'microphone' ? 'Microphone ' : 'Speaker ') + (index + 1), device.deviceId));
            });
            select.value = chosen[kind] && [...select.options].some((option) => option.value === chosen[kind]) ? chosen[kind] : 'default';
            select.disabled = kind !== 'microphone' && list.length === 0;
        });
        startMeter();
    }

    async function startMeter() {
        stopMeter();
        try {
            const deviceId = $('[data-ws-phone-device="microphone"]').value;
            const stream = await navigator.mediaDevices.getUserMedia({ audio: deviceId && deviceId !== 'default' ? { deviceId: { exact: deviceId } } : true });
            const context = new (window.AudioContext || window.webkitAudioContext)();
            const analyser = context.createAnalyser();
            analyser.fftSize = 256;
            context.createMediaStreamSource(stream).connect(analyser);
            const samples = new Uint8Array(analyser.frequencyBinCount);
            const bars = root.querySelectorAll('[data-ws-phone-meter] i');
            const tick = function () {
                analyser.getByteTimeDomainData(samples);
                let peak = 0;
                samples.forEach((value) => { peak = Math.max(peak, Math.abs(value - 128)); });
                const lit = Math.min(bars.length, Math.round((peak / 64) * bars.length));
                bars.forEach((bar, index) => bar.classList.toggle('is-on', index < lit));
                meter.frame = requestAnimationFrame(tick);
            };
            meter = { stream: stream, context: context, frame: requestAnimationFrame(tick) };
        } catch (e) { /* permission prompt pending or denied */ }
    }

    function stopMeter() {
        if (! meter) return;
        cancelAnimationFrame(meter.frame);
        meter.stream.getTracks().forEach((track) => track.stop());
        meter.context.close();
        meter = null;
        root.querySelectorAll('[data-ws-phone-meter] i').forEach((bar) => bar.classList.remove('is-on'));
    }

    async function testTone(kind) {
        const context = new (window.AudioContext || window.webkitAudioContext)();
        const deviceId = $('[data-ws-phone-device="' + kind + '"]').value;
        if (deviceId !== 'default' && context.setSinkId) {
            try { await context.setSinkId(deviceId); } catch (e) { /* unsupported */ }
        }
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.frequency.value = kind === 'ringtone' ? 480 : 660;
        gain.gain.value = 0.15;
        oscillator.connect(gain).connect(context.destination);
        oscillator.start();
        setTimeout(() => { oscillator.stop(); context.close(); }, 700);
    }

    function applyDevices() {
        if (! client || ! client.audio) return;
        const chosen = savedDevices();
        try {
            if (chosen.microphone) client.audio.microphoneDevices.set(chosen.microphone);
            if (chosen.speaker) client.audio.speakerDevices.set(chosen.speaker);
            if (chosen.ringtone) client.audio.ringtoneDevices.set(chosen.ringtone);
        } catch (e) { /* device gone; SDK falls back to default */ }
    }

    /* ---------- browser calling (Plivo SDK) ---------- */
    function loadSdk() {
        if (window.Plivo) return Promise.resolve();
        return new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            script.src = SDK_URL;
            script.async = true;
            script.onload = resolve;
            script.onerror = () => reject(new Error('The calling library could not load. Check your connection and try again.'));
            document.head.append(script);
        });
    }

    function login() {
        if (loginPromise) return loginPromise;
        loginPromise = (async function () {
            if (navigator.onLine === false) throw new Error('Your browser is reporting that it is offline. Reconnect your browser, then try again, or choose Call my phone to use phone-to-phone calling instead.');
            await loadSdk();
            const credentials = await ws.request('POST', urls.token);
            const sdk = new window.Plivo({ debug: 'ERROR', permOnClick: true, enableTracking: true, closeProtection: true, codecs: ['OPUS', 'PCMU'] });
            client = sdk.client;
            bindEvents();
            await new Promise(function (resolve, reject) {
                const timeout = setTimeout(() => reject(new Error('Signing in to the phone service timed out. Try again.')), 15000);
                client.on('onLogin', function () { clearTimeout(timeout); resolve(); });
                client.on('onLoginFailed', function (cause) { clearTimeout(timeout); reject(new Error(String(cause || '').toLowerCase().includes('no internet') ? 'The browser phone cannot reach the calling service. Reconnect your browser or choose Call my phone. VPN, firewall or browser offline settings may block this connection.' : 'The phone service refused the sign-in' + (cause ? ' (' + cause + ')' : '') + '.')); });
                client.login(credentials.username, credentials.password);
            });
            applyDevices();
        })().catch(function (error) {
            loginPromise = null;
            client = null;
            throw error;
        });
        return loginPromise;
    }

    function bindEvents() {
        client.on('onCalling', () => setCallStatus('Calling…'));
        client.on('onCallRemoteRinging', () => setCallStatus('Ringing…'));
        client.on('onCallAnswered', function () {
            setCallStatus('Connected');
            const started = Date.now();
            clearInterval(timer);
            timer = setInterval(function () {
                const seconds = Math.floor((Date.now() - started) / 1000);
                $('[data-ws-phone-call-time]').textContent = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
            }, 1000);
        });
        client.on('onCallTerminated', () => endCall('Call ended'));
        client.on('onCallFailed', (cause) => endCall(cause ? 'Call failed: ' + cause : 'Call failed'));
        client.on('onIncomingCall', function (callerName, extraHeaders, callInfo) {
            const from = normalize(String(callerName || '').replace(/@.*/, '').replace(/^sip:/, '')) || String(callerName || 'Unknown caller');
            const headers = extraHeaders || {};
            const lead = parseInt(headers['X-Ph-Lead'] || headers['X-PH-Lead'] || headers['X-Ph-Lead'.toLowerCase()] || 0, 10);
            incoming = { uuid: callInfo && callInfo.callUUID, from: from, lead: lead };
            showIncoming();
        });
        client.on('onIncomingCallCanceled', function () {
            if (incoming) ws.toast('Missed call from ' + pretty(incoming.from));
            hideIncoming();
        });
        client.on('onMediaPermission', function (event) {
            if (event && event.status === 'failure') endCall('Allow microphone access to call from the browser.');
        });
    }

    function showIncoming() {
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        incomingView.hidden = false;
        $('[data-ws-phone-incoming-number]').textContent = pretty(incoming.from);
        showCallerCard(incoming);
        const lead = $('[data-ws-phone-incoming-lead]');
        lead.hidden = ! incoming.lead;
        if (incoming.lead) lead.href = urls.lead.replace('__ID__', incoming.lead);
        toggle.classList.add('is-live');
        if (originalTitle === null) originalTitle = document.title;
        const original = originalTitle;
        let flip = false;
        clearInterval(titleTimer);
        titleTimer = setInterval(function () {
            flip = ! flip;
            document.title = flip ? '📞 ' + pretty(incoming ? incoming.from : '') + ' · ' + original : original;
        }, 900);
        if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
            try { new Notification('Incoming call', { body: pretty(incoming.from), tag: 'ws-phone' }); } catch (e) { /* ignore */ }
        }
    }

    /* A big caller card over whatever page is open: who it is and their file, or "Unknown caller". */
    let callerCard = null;
    window.wsPreviewIncoming = (from, lead) => showCallerCard({ from: from, lead: lead || 0 });
    async function showCallerCard(call) {
        callerCard?.remove();
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const card = callerCard = document.createElement('section');
        card.className = 'ws-incoming-card';
        card.setAttribute('role', 'alertdialog');
        card.setAttribute('aria-label', 'Incoming call');
        const render = (info) => {
            const known = info && info.known;
            const title = known ? (info.name || info.company) : 'Unknown caller';
            const initials = known ? title.split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase() : '?';
            card.innerHTML = '<div class="ws-ic-top"><span class="ws-ic-pulse"></span><small>Incoming call</small></div>'
                + '<div class="ws-ic-who"><span class="ws-ic-avatar' + (known ? '' : ' is-unknown') + '">' + esc(initials) + '</span><div><strong>' + esc(title) + '</strong>'
                + '<span>' + esc(pretty(call.from)) + (known && info.name && info.company ? ' · ' + esc(info.company) : '') + (known && info.title ? ' · ' + esc(info.title) : '') + '</span></div></div>'
                + (! info ? '<p class="ws-ic-muted">Looking up the caller…</p>' : known
                    ? '<dl class="ws-ic-facts">' + (info.owner ? '<dt>Owner</dt><dd>' + esc(info.owner) + '</dd>' : '')
                        + (info.deals.length ? '<dt>Open deals</dt><dd>' + info.deals.map((d) => esc(d.title) + ' <small>' + esc(d.stage) + (d.value ? ' · ' + esc(d.value) : '') + '</small>').join('<br>') + '</dd>' : '')
                        + (info.last_call ? '<dt>Last call</dt><dd>' + esc(info.last_call.when) + (info.last_call.outcome ? ' · ' + esc(info.last_call.outcome) : '') + (info.last_call.summary ? '<br><small>' + esc(info.last_call.summary) + '</small>' : '') + '</dd>' : '')
                        + (info.next_task ? '<dt>Next task</dt><dd>' + esc(info.next_task.title) + ' <small>' + esc(new Date(info.next_task.at).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })) + '</small></dd>' : '') + '</dl>'
                    : '<p class="ws-ic-muted">No contact has this number' + (info.previous_calls ? ', but it has called ' + info.previous_calls + ' time' + (info.previous_calls === 1 ? '' : 's') + ' before' : '') + '. The call is logged so you can name them after.</p>')
                + '<footer>' + (info && info.lead_url ? '<a class="ws-btn is-sm" href="' + esc(info.lead_url) + '" target="_blank" rel="noopener">Open file</a>' : '<span></span>')
                + '<span><button type="button" class="ws-btn is-danger is-sm" data-ic-decline>Decline</button> <button type="button" class="ws-btn is-primary is-sm" data-ic-answer>Answer</button></span></footer>';
        };
        render(null);
        document.body.appendChild(card);
        card.addEventListener('click', (e) => {
            if (e.target.closest('[data-ic-answer]')) $('[data-ws-phone-answer]').click();
            if (e.target.closest('[data-ic-decline]')) $('[data-ws-phone-decline]').click();
        });
        try {
            const params = new URLSearchParams({ number: call.from, lead: call.lead || '' });
            const info = await (await fetch(urls.caller + '?' + params, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })).json();
            if (callerCard === card) { render(info); call.info = info; }
        } catch (e) { if (callerCard === card) render({ known: false, previous_calls: 0 }); }
    }

    function hideIncoming() {
        callerCard?.remove();
        callerCard = null;
        incoming = null;
        incomingView.hidden = true;
        clearInterval(titleTimer);
        titleTimer = null;
        if (originalTitle !== null) { document.title = originalTitle; originalTitle = null; }
        if (! activeCall) toggle.classList.remove('is-live');
    }

    function setCallStatus(text) {
        $('[data-ws-phone-call-status]').textContent = text;
    }

    function showCall(number) {
        activeCall = { number: number };
        $('[data-ws-phone-call-number]').textContent = pretty(number);
        $('[data-ws-phone-call-time]').textContent = '0:00';
        $('[data-ws-phone-keypad]').hidden = true;
        $('[data-ws-phone-mute]').textContent = 'Mute';
        $('[data-ws-phone-mute]').classList.remove('is-active');
        body.hidden = false;
        callView.hidden = false;
        settingsView.hidden = true;
        dialButton.disabled = true;
        toggle.classList.add('is-live');
        $('[data-ws-phone-live]').hidden = false;
        stopMeter();
    }

    function endCall(message) {
        clearInterval(timer);
        root.querySelectorAll('[data-ws-phone-lead-link]').forEach((node) => node.remove());
        const wasActive = !! activeCall;
        activeCall = null;
        callView.hidden = true;
        settingsView.hidden = false;
        dialButton.disabled = false;
        toggle.classList.remove('is-live');
        $('[data-ws-phone-live]').hidden = true;
        if (wasActive && message) ws.toast(message, /failed|Allow/.test(message));
        if (! panel.hidden && state && state.preferences.mode === 'browser') startMeter();
        if (wasActive) setTimeout(askOutcome, 2500);
    }

    /* After a call: ask how it went. Skipping is fine: the AI fills it in from the transcript. */
    const QUICK = ['no_answer', 'voicemail_left', 'connected', 'interested', 'meeting_booked', 'callback_requested', 'not_interested', 'wrong_number', 'do_not_call'];
    window.wsAskOutcome = () => askOutcome();
    async function askOutcome() {
        if (! urls.recentCall || document.querySelector('.ws-after-call')) return;
        let data;
        try { data = await (await fetch(urls.recentCall, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })).json(); } catch (e) { return; }
        if (! data || ! data.call) return;
        const call = data.call;
        const labels = {};
        Object.values(data.options).forEach((group) => Object.assign(labels, group));
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const card = document.createElement('section');
        card.className = 'ws-after-call';
        card.setAttribute('role', 'dialog');
        card.setAttribute('aria-label', 'Call outcome');
        let chosen = call.outcome ? call.outcome.code : '';
        card.innerHTML = '<h3>How did the call go?</h3><p>' + esc(call.name || pretty(call.number)) + (call.outcome ? ' · ' + (call.outcome.source === 'network' ? 'Detected: ' : 'Suggested: ') + esc(call.outcome.label) : '') + '</p>'
            + '<div class="ws-chips">' + QUICK.map((c) => '<button type="button" data-code="' + c + '" class="' + (c === chosen ? 'is-on' : '') + '">' + esc(labels[c]) + '</button>').join('') + '</div>'
            + '<select class="ws-select" data-more><option value="">More outcomes…</option>' + Object.entries(data.options).map(([g, o]) => '<optgroup label="' + esc(g) + '">' + Object.entries(o).map(([c, l]) => '<option value="' + c + '"' + (c === chosen && ! QUICK.includes(c) ? ' selected' : '') + '>' + esc(l) + '</option>').join('') + '</optgroup>').join('') + '</select>'
            + '<label data-when hidden style="font-size:12px;font-weight:600">When to follow up<input class="ws-input" type="datetime-local" data-follow></label>'
            + '<input class="ws-input" data-note maxlength="500" placeholder="Note (optional)">'
            + '<footer><button type="button" class="ws-btn is-ghost is-sm" data-skip>Skip</button><button type="button" class="ws-btn is-primary is-sm" data-save>Save</button></footer>';
        document.body.appendChild(card);
        const pick = (code) => {
            chosen = code;
            card.querySelectorAll('[data-code]').forEach((b) => b.classList.toggle('is-on', b.dataset.code === code));
            card.querySelector('[data-more]').value = QUICK.includes(code) ? '' : code;
            card.querySelector('[data-when]').hidden = ! ['callback_requested', 'follow_up', 'interested', 'sent_info'].includes(code);
        };
        if (chosen) pick(chosen);
        card.addEventListener('click', async (e) => {
            const chip = e.target.closest('[data-code]');
            if (chip) return pick(chip.dataset.code);
            if (e.target.closest('[data-skip]')) return card.remove();
            if (! e.target.closest('[data-save]')) return;
            if (! chosen) return ws.toast('Pick an outcome, or Skip.', true);
            const follow = card.querySelector('[data-follow]').value;
            try {
                const res = await window.wsSaveOutcome(call.url, { outcome: chosen, note: card.querySelector('[data-note]').value || null, follow_up_at: follow ? new Date(follow).toISOString() : null });
                ws.toast(res.message);
                card.remove();
            } catch (err) { ws.toast(err.message, true); }
        });
        card.querySelector('[data-more]').addEventListener('change', (e) => { if (e.target.value) pick(e.target.value); });
        setTimeout(() => { if (document.body.contains(card) && ! card.matches(':focus-within')) card.remove(); }, 120000);
    }

    let placingCall = false;
    async function dial(raw, organizationId) {
        if (placingCall || activeCall) return;
        placingCall = true;
        try {
        showError('');
        const number = normalize(raw);
        if (! number) {
            showError('Enter a full phone number, like +1 415 555 1234.');
            return;
        }
        if (! state) await load();
        if (! state || ! state.configured) return;
        if (! state.preferences.caller_id) {
            showError('Choose a caller ID first.');
            return;
        }
        if (activeCall) return;

        if (state.preferences.mode === 'bridge') {
            try {
                const data = await ws.request('POST', urls.dial, { to_number: number, organization_id: organizationId || null });
                ws.toast(data.message || 'Calling your phone first.');
            } catch (error) {
                showError(error.message);
            }
            return;
        }

        showCall(number);
        setCallStatus('Connecting…');
        try {
            await login();
            const headers = { 'X-PH-Dest': number.replace('+', ''), 'X-PH-Lead': String(organizationId || 0) };
            if (! client.call(number.replace('+', ''), headers)) throw new Error('The call could not start. Check your microphone and try again.');
        } catch (error) {
            endCall();
            showError(error.message);
        }
        } finally { placingCall = false; }
    }

    window.wsPhone = {
        dialBatch: async function (id) {
            if (placingCall || activeCall) throw new Error('Finish the current call first.');
            placingCall = true;
            try {
                openPanel();
                if (! state) await load();
                if (! state || state.preferences.mode !== 'browser') throw new Error('Select browser calling in the phone panel.');
                await login();
                showCall('Parallel dialing');
                if (! client.call('parallel', { 'X-PH-Batch': String(id) })) { endCall(); throw new Error('The browser call could not start.'); }
            } finally { placingCall = false; }
        },
        hangup: function () { if (client) client.hangup(); endCall('Call ended'); },
        dial: function (number, organizationId) {
            openPanel();
            numberInput.value = number || '';
            return dial(number, organizationId);
        },
    };

    /* ---------- events ---------- */
    function openPanel() {
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        load();
    }

    function closePanel() {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        stopMeter();
    }

    root.querySelector('[data-ws-phone-close]')?.addEventListener('click', closePanel);

    toggle.addEventListener('click', function (event) {
        event.stopPropagation();
        panel.hidden ? openPanel() : closePanel();
    });

    document.addEventListener('click', function (event) {
        if (! panel.hidden && ! activeCall && ! event.target.closest('[data-ws-phone]')) closePanel();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && ! panel.hidden && ! activeCall) closePanel();
    });

    callerSelect.addEventListener('change', function () {
        if (callerSelect.value === '__claim__') {
            window.location.href = state.settings_url;

            return;
        }
        if (callerSelect.value) savePreference({ caller_id: callerSelect.value });
    });

    recordBox.addEventListener('change', () => savePreference({ record: recordBox.checked }));

    mine.addEventListener('change', function () {
        const number = normalize(mine.value);
        if (mine.value && ! number) {
            showError('Enter your phone with country code, like +1 415 555 1234.');
            return;
        }
        if (number) mine.value = number;
        savePreference({ my_number: number });
    });

    root.querySelectorAll('[data-ws-phone-mode]').forEach(function (button) {
        button.addEventListener('click', function () {
            renderMode(button.dataset.wsPhoneMode);
            savePreference({ mode: button.dataset.wsPhoneMode });
        });
    });

    root.querySelectorAll('[data-ws-phone-device]').forEach(function (select) {
        select.addEventListener('change', function () {
            const chosen = savedDevices();
            chosen[select.dataset.wsPhoneDevice] = select.value;
            localStorage.setItem(DEVICE_KEY, JSON.stringify(chosen));
            applyDevices();
            if (select.dataset.wsPhoneDevice === 'microphone') startMeter();
        });
    });

    root.querySelectorAll('[data-ws-phone-test]').forEach(function (button) {
        button.addEventListener('click', () => testTone(button.dataset.wsPhoneTest));
    });

    $('[data-ws-phone-dialer]').addEventListener('submit', function (event) {
        event.preventDefault();
        dial(numberInput.value);
    });

    $('[data-ws-phone-answer]').addEventListener('click', function () {
        if (! client || ! incoming) return;
        const call = incoming;
        hideIncoming();
        showCall(call.from);
        setCallStatus('Connecting…');
        try {
            client.answer(call.uuid, 'reject');
        } catch (error) {
            endCall('Could not answer: ' + error.message);
        }
        if (call.info && call.info.known) $('[data-ws-phone-call-number]').textContent = (call.info.name || call.info.company) + ' · ' + pretty(call.from);
        if (call.lead || (call.info && call.info.lead_url)) {
            const lead = document.createElement('a');
            lead.className = 'ws-link';
            lead.href = call.info && call.info.lead_url ? call.info.lead_url : urls.lead.replace('__ID__', call.lead);
            lead.target = '_blank';
            lead.textContent = 'Open file';
            $('[data-ws-phone-call-status]').after(lead);
            lead.dataset.wsPhoneLeadLink = '1';
        }
    });

    $('[data-ws-phone-decline]').addEventListener('click', function () {
        if (client && incoming) client.reject(incoming.uuid);
        hideIncoming();
    });

    /* Sign the browser phone in on every page so incoming calls can ring here. */
    (async function connectForIncoming() {
        try {
            await new Promise((resolve) => setTimeout(resolve, 1200));
            if (! state) state = await ws.request('GET', urls.state);
            if (! state.configured || ! state.preferences.caller_id || state.preferences.mode !== 'browser') return;
            await login();
            if ('Notification' in window && Notification.permission === 'default') {
                document.addEventListener('click', () => Notification.requestPermission().catch(() => {}), { once: true });
            }
        } catch (error) {
            /* Calling still works on demand; stay quiet here. */
        }
    })();

    $('[data-ws-phone-hangup]').addEventListener('click', function () {
        if (client) client.hangup();
        endCall('Call ended');
    });

    $('[data-ws-phone-mute]').addEventListener('click', function () {
        if (! client) return;
        const button = $('[data-ws-phone-mute]');
        const muted = button.classList.toggle('is-active');
        muted ? client.mute() : client.unmute();
        button.textContent = muted ? 'Unmute' : 'Mute';
    });

    $('[data-ws-phone-keys]').addEventListener('click', function () {
        const keypad = $('[data-ws-phone-keypad]');
        keypad.hidden = ! keypad.hidden;
    });

    root.querySelectorAll('[data-ws-phone-dtmf]').forEach(function (button) {
        button.addEventListener('click', () => client && client.sendDtmf(button.dataset.wsPhoneDtmf));
    });

    /* "Call from browser" buttons elsewhere (e.g. the lead call dialog). */
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-ws-phone-dial]');
        if (! trigger) return;
        event.preventDefault();
        const form = trigger.closest('form');
        const input = form ? form.querySelector('[name=to_number]') : null;
        if (ws.closeModals) ws.closeModals();
        window.wsPhone.dial(trigger.dataset.number || (input ? input.value : ''), trigger.dataset.wsPhoneDial);
    });
})();
</script>
