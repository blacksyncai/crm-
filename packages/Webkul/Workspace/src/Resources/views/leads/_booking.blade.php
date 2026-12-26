{{-- Book a meeting on the person's own Cal.com or Calendly, for one of this lead's contacts. --}}
<div class="ws-modal-backdrop" id="ws-book" hidden>
    <div class="ws-modal bk-modal" data-bk data-bk-options="{{ route('admin.workspace.booking.options', $organization->id) }}" data-bk-slots="{{ route('admin.workspace.booking.slots') }}" data-bk-book="{{ route('admin.workspace.booking.book', $organization->id) }}">
        <div class="ws-modal-head"><h2>Book a meeting</h2><button type="button" class="ws-btn is-ghost is-sm is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x', 'size' => 15])</button></div>
        <div class="bk-body" data-bk-body><p class="ws-muted">Loading your calendar apps…</p></div>
        <template data-bk-logo="cal_com">@include('workspace::partials.app-logo', ['app' => 'caldotcom', 'size' => 28])</template>
        <template data-bk-logo="calendly">@include('workspace::partials.app-logo', ['app' => 'calendly', 'size' => 28])</template>
        <template data-bk-empty>
            <div class="bk-empty">
                <div class="bk-empty-logos">@include('workspace::partials.app-logo', ['app' => 'caldotcom', 'size' => 44]) @include('workspace::partials.app-logo', ['app' => 'calendly', 'size' => 44])</div>
                <strong>Connect your calendar app first</strong>
                <p class="ws-muted">Link Cal.com or Calendly once, and you can book any lead from here.</p>
                <a class="ws-btn is-primary" data-bk-setup href="#">Connect a calendar app</a>
                <a class="ws-link" style="font-size:12.5px" href="{{ route('admin.workspace.calendar.index', ['organization_id' => $organization->id]) }}" target="_top">Or add a meeting to the CRM calendar yourself</a>
            </div>
        </template>
    </div>
</div>

@push('styles')
<style>
    .bk-modal { width: min(560px, calc(100vw - 24px)); }
    .bk-body { display: grid; gap: 14px; padding: 6px 20px 18px; }
    .bk-label { font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--ws-muted); margin-bottom: 6px; }
    .bk-apps, .bk-types, .bk-days, .bk-times { display: flex; flex-wrap: wrap; gap: 8px; }
    .bk-chip { display: inline-flex; align-items: center; gap: 8px; padding: 7px 12px; border: 1px solid var(--ws-border, #e4e7ec); border-radius: 12px; background: var(--ws-surface, #fff); font: inherit; font-size: 13px; cursor: pointer; color: inherit; }
    .bk-chip small { color: var(--ws-muted); }
    .bk-chip.is-on { border-color: var(--ws-text, #14202a); box-shadow: 0 0 0 1px var(--ws-text, #14202a); }
    .bk-chip .ws-app-logo { border-radius: 8px; }
    .bk-days { overflow-x: auto; flex-wrap: nowrap; padding-bottom: 2px; }
    .bk-day { flex: none; display: grid; justify-items: center; min-width: 58px; padding: 6px 8px; }
    .bk-day b { font-size: 16px; }
    .bk-times { max-height: 190px; overflow-y: auto; }
    .bk-times .bk-chip { min-width: 84px; justify-content: center; }
    .bk-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; border-top: 1px solid var(--ws-border, #e4e7ec); padding-top: 12px; }
    .bk-note { font-size: 12.5px; color: var(--ws-muted); }
    .bk-note.is-error { color: #b42318; }
    .bk-empty { display: grid; justify-items: center; gap: 8px; text-align: center; padding: 18px 8px; }
    .bk-empty-logos { display: flex; gap: 10px; margin-bottom: 4px; }
    .bk-empty p { margin: 0 0 6px; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const root = document.querySelector('[data-bk]');
    if (!root) return;
    const body = root.querySelector('[data-bk-body]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const logo = key => root.querySelector(`[data-bk-logo="${key}"]`)?.innerHTML || '';
    let state = null;

    async function load() {
        body.innerHTML = '<p class="ws-muted">Loading your calendar apps…</p>';
        try {
            const r = await fetch(root.dataset.bkOptions, { headers: { Accept: 'application/json' } });
            state = await r.json();
        } catch (e) { body.innerHTML = '<p class="bk-note is-error">Couldn\'t load your calendar apps. Try again.</p>'; return; }
        if (!state.apps.length) {
            body.innerHTML = root.querySelector('[data-bk-empty]').innerHTML;
            body.querySelector('[data-bk-setup]').href = state.setup;
            return;
        }
        if (!state.guests.length) {
            body.innerHTML = '<div class="bk-empty"><strong>No email for this lead yet</strong><p class="ws-muted">Add an email to one of its contacts, then book.</p></div>';
            return;
        }
        state.app = state.apps[0]; state.guest = state.guests[0]; state.type = state.app.types[0] || null; state.day = null; state.time = null;
        render();
    }

    function render() {
        const a = state.app;
        let html = '';
        if (state.guests.length > 1) {
            html += `<div><div class="bk-label">With</div><select class="ws-select" data-bk-guest>${state.guests.map(g => `<option value="${g.id}" ${g.id === state.guest.id ? 'selected' : ''}>${esc(g.name)} · ${esc(g.email)}</option>`).join('')}</select></div>`;
        } else {
            html += `<div class="bk-note">With <strong>${esc(state.guest.name)}</strong> · ${esc(state.guest.email)}</div>`;
        }
        if (state.apps.length > 1) {
            html += `<div><div class="bk-label">Calendar</div><div class="bk-apps">${state.apps.map(x => `<button type="button" class="bk-chip ${x === a ? 'is-on' : ''}" data-bk-app="${x.key}">${logo(x.key)}${esc(x.name)}</button>`).join('')}</div></div>`;
        }
        if (!a.types.length) {
            html += `<p class="bk-note is-error">${esc(a.name)} has no meeting types we can see. Check the connection in Settings › Calendar & booking.</p>`;
        } else {
            html += `<div><div class="bk-label">Meeting</div><div class="bk-types">${a.types.map((t, i) => `<button type="button" class="bk-chip ${t === state.type ? 'is-on' : ''}" data-bk-type="${i}">${esc(t.title)}${t.minutes ? ` <small>${t.minutes} min</small>` : ''}</button>`).join('')}</div></div>`;
        }
        if (a.inline && state.type) {
            html += '<div data-bk-slots><p class="ws-muted">Finding open times…</p></div>';
        }
        html += '<div class="bk-foot"><span class="bk-note" data-bk-note></span><span data-bk-go></span></div>';
        body.innerHTML = html;
        if (a.inline && state.type) slots(); else foot();
    }

    function foot() {
        const go = body.querySelector('[data-bk-go]'), note = body.querySelector('[data-bk-note]');
        if (!go) return;
        if (!state.type) { go.innerHTML = ''; return; }
        if (!state.app.inline) {
            const url = new URL(state.type.url);
            url.searchParams.set('name', state.guest.name || ''); url.searchParams.set('email', state.guest.email);
            note.textContent = 'Opens your Calendly page with their name and email filled in.';
            go.innerHTML = `<a class="ws-btn is-primary" href="${esc(url.toString())}" target="_blank" rel="noopener">Pick a time in Calendly ↗</a>`;
            return;
        }
        if (!state.time) { note.textContent = 'Pick a time.'; go.innerHTML = ''; return; }
        const when = new Date(state.time).toLocaleString([], { timeZone: state.timezone, weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
        note.textContent = `Cal.com will email the invite to ${state.guest.email}.`;
        go.innerHTML = `<button type="button" class="ws-btn is-primary" data-bk-confirm>Book ${esc(when)}</button>`;
    }

    async function slots() {
        const box = body.querySelector('[data-bk-slots]');
        state.days = null; state.time = null;
        try {
            const u = new URL(root.dataset.bkSlots, location.href);
            u.searchParams.set('event_type', state.type.id); u.searchParams.set('timezone', state.timezone);
            const r = await fetch(u, { headers: { Accept: 'application/json' } });
            const j = await r.json();
            if (!r.ok) throw new Error(j.message || 'Couldn\'t load open times.');
            state.days = j.days || {};
        } catch (e) { box.innerHTML = `<p class="bk-note is-error">${esc(e.message)}</p>`; foot(); return; }
        const keys = Object.keys(state.days);
        if (!keys.length) { box.innerHTML = '<p class="bk-note">No open times in the next 7 days.</p>'; foot(); return; }
        if (!state.day || !state.days[state.day]) state.day = keys[0];
        drawSlots();
    }

    function drawSlots() {
        const box = body.querySelector('[data-bk-slots]');
        const keys = Object.keys(state.days);
        const day = d => { const x = new Date(d + 'T12:00:00'); return `<span>${x.toLocaleDateString([], { weekday: 'short' })}</span><b>${x.getDate()}</b>`; };
        const fmt = t => new Date(t).toLocaleTimeString([], { timeZone: state.timezone, hour: 'numeric', minute: '2-digit' });
        box.innerHTML = `<div class="bk-label">Day</div><div class="bk-days">${keys.map(k => `<button type="button" class="bk-chip bk-day ${k === state.day ? 'is-on' : ''}" data-bk-day="${k}">${day(k)}</button>`).join('')}</div>
            <div class="bk-label" style="margin-top:12px">Time <small style="text-transform:none;letter-spacing:0">(${esc(state.timezone)})</small></div>
            <div class="bk-times">${state.days[state.day].map(t => `<button type="button" class="bk-chip ${t === state.time ? 'is-on' : ''}" data-bk-time="${esc(t)}">${fmt(t)}</button>`).join('')}</div>`;
        foot();
    }

    async function book(button) {
        const note = body.querySelector('[data-bk-note]');
        button.disabled = true; button.textContent = 'Booking…';
        try {
            const r = await fetch(root.dataset.bkBook, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ event_type: state.type.id, start: state.time, person_id: state.guest.id, timezone: state.timezone }) });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || 'Couldn\'t book that time.');
            body.innerHTML = `<div class="bk-empty"><strong>Booked</strong><p class="ws-muted">${esc(j.message)}</p><button type="button" class="ws-btn" data-ws-close>Done</button></div>`;
            if (window.ws?.toast) ws.toast(j.message);
        } catch (e) { note.textContent = e.message; note.classList.add('is-error'); button.disabled = false; foot(); }
    }

    body.addEventListener('click', e => {
        const t = e.target.closest('button');
        if (!t) return;
        if (t.dataset.bkApp) { state.app = state.apps.find(x => x.key === t.dataset.bkApp); state.type = state.app.types[0] || null; render(); }
        else if (t.dataset.bkType !== undefined) { state.type = state.app.types[+t.dataset.bkType]; render(); }
        else if (t.dataset.bkDay) { state.day = t.dataset.bkDay; state.time = null; drawSlots(); }
        else if (t.dataset.bkTime) { state.time = t.dataset.bkTime; drawSlots(); }
        else if (t.hasAttribute('data-bk-confirm')) book(t);
    });
    body.addEventListener('change', e => {
        if (e.target.matches('[data-bk-guest]')) { state.guest = state.guests.find(g => String(g.id) === e.target.value); foot(); }
    });
    document.addEventListener('click', e => { if (e.target.closest('[data-ws-open="ws-book"]')) load(); });
})();
</script>
@endpush
