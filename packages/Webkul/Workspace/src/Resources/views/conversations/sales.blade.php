@extends('workspace::layouts.app')
@php $results = \Webkul\Workspace\Platform\SalesCalls::RESULTS; @endphp
@section('title', 'Sales calls')

@section('content')
<div class="ws-page-head">
    <div class="ws-page-title-row">
        <h1 class="ws-page-title">@lang('workspace::app.conversations.title')</h1>
        <div class="ws-page-actions">@if ($canEdit)<button type="button" class="ws-btn is-primary is-sm" data-sc-new>@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) Log a sales call</button>@endif</div>
    </div>
    <p class="ws-muted" style="margin:4px 0 0">Your discovery and sales calls: what happened, your notes and the follow-up, all in one place. Each call also shows on the lead.</p>
</div>

@include('workspace::conversations._channels', ['channel' => 'sales', 'counts' => $counts])

<form method="GET" class="ws-toolbar" data-ws-autosubmit>
    <input type="hidden" name="channel" value="sales">
    <div class="ws-search-inline">@include('workspace::partials.icon', ['name' => 'search', 'size' => 14])<input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search calls and notes"></div>
    <div class="sc-chips">
        <a href="{{ route('admin.workspace.conversations.index', ['channel' => 'sales']) }}" class="sc-chip {{ $result === '' ? 'is-on' : '' }}">All</a>
        @foreach ($results as $key => [$label, $tone])
            <a href="{{ route('admin.workspace.conversations.index', ['channel' => 'sales', 'result' => $key]) }}" class="sc-chip is-{{ $tone }} {{ $result === $key ? 'is-on' : '' }}">{{ $label }} <span>{{ $resultCounts[$key] ?? 0 }}</span></a>
        @endforeach
    </div>
</form>

@if ($canEdit)
    <dialog class="sc-dialog" data-sc-dialog>
        <form method="POST" action="{{ route('admin.workspace.sales_calls.store') }}" class="sc-form" data-sc-form>@csrf
            <header><h2>Log a sales call</h2><button type="button" class="ws-btn is-ghost is-sm is-icon" data-sc-close aria-label="Close">✕</button></header>
            <input type="hidden" name="organization_id" data-sc-org><input type="hidden" name="person_id" data-sc-person><input type="hidden" name="source_email_id" data-sc-email>
            <label class="is-wide">Who was it with?<span class="sc-pick"><input type="search" class="ws-input" placeholder="Type a lead or contact name" autocomplete="off" data-sc-who><span class="sc-picked" data-sc-picked hidden></span></span><ul class="sc-results" data-sc-results hidden></ul></label>
            <label>Title<input class="ws-input" name="title" maxlength="250" placeholder="Discovery call" data-sc-title></label>
            <label>When<input class="ws-input" type="datetime-local" name="occurred_at" data-sc-at></label>
            <label>Type<select class="ws-input" name="call_kind"><option value="discovery">Discovery</option><option value="demo">Demo</option><option value="closing">Closing</option><option value="follow_up">Follow-up</option><option value="other">Other</option></select></label>
            <label>Minutes<input class="ws-input" type="number" name="duration_minutes" min="1" max="600" value="30"></label>
            <fieldset class="is-wide sc-result-pick"><legend>Result</legend>@foreach ($results as $key => [$label, $tone])<label class="sc-chip is-{{ $tone }}"><input type="radio" name="result" value="{{ $key }}">{{ $label }}</label>@endforeach</fieldset>
            <label class="is-wide">Notes<textarea class="ws-input" name="notes" rows="7" placeholder="What they need, objections, budget, next steps…" data-sc-notes></textarea></label>
            <label class="is-wide">Recording link<input class="ws-input" type="url" name="recording_url" placeholder="https://…" data-sc-rec></label>
            <footer class="is-wide"><button class="ws-btn is-primary">Save call</button><span class="ws-muted">You can draft the follow-up email after saving.</span></footer>
        </form>
    </dialog>

    @if ($suggestions->isNotEmpty())
        <details class="ws-card sc-suggest" @if ($calls->isEmpty()) open @endif>
            <summary><h2>From your email <span class="ws-muted">{{ $suggestions->count() }} {{ \Illuminate\Support\Str::plural('call', $suggestions->count()) }} you had that {{ $suggestions->count() === 1 ? "isn't" : "aren't" }} logged yet</span></h2></summary>
            <ul>
                @foreach ($suggestions as $s)
                    @php
                        $prefill = ['org' => $s->organization_id, 'person' => $s->person_id, 'who' => $s->person ?: $s->who,
                            'picked' => $s->person ? $s->person.($s->organization ? ' · '.$s->organization : '') : null, 'email' => $s->email_id,
                            'at' => \Illuminate\Support\Carbon::parse($s->at)->format('Y-m-d\TH:i'), 'title' => \Illuminate\Support\Str::limit($s->subject, 200, ''),
                            'notes' => $s->notetaker ? $s->notes : '', 'rec' => $s->recording];
                    @endphp
                    <li>
                        <div><strong>{{ $s->who ?: $s->subject }}</strong>@if ($s->organization)<small>{{ $s->organization }}</small>@elseif (! $s->person_id)<small class="sc-warn">Not in the CRM yet. Pick or add the lead when you log it.</small>@endif
                            <small>{{ $s->from }} · {{ \Illuminate\Support\Carbon::parse($s->at)->diffForHumans() }}{{ $s->notetaker ? ' · has meeting notes' : '' }}</small></div>
                        <button type="button" class="ws-btn is-sm" data-sc-prefill="{{ json_encode($prefill) }}">Log this call</button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
@endif

@php $signals = \Webkul\Workspace\Platform\CallScore::SIGNALS; @endphp
<section class="sc-stats">
    <div><span>Calls</span><strong>{{ $stats['count'] }}</strong></div>
    <div><span>Average score</span><strong>{{ $stats['avg'] }}</strong></div>
    <div class="is-good"><span>Hot, not closed yet</span><strong>{{ $stats['hot'] }}</strong></div>
    <div class="is-info"><span>Follow up</span><strong>{{ $stats['follow'] }}</strong></div>
    <div><span>Closed</span><strong>{{ $stats['closed'] }}</strong></div>
    <nav class="sc-sort" aria-label="Sort calls">
        <a href="{{ request()->fullUrlWithQuery(['sort' => null]) }}" class="{{ $sort === 'recent' ? 'is-on' : '' }}">Newest</a>
        <a href="{{ request()->fullUrlWithQuery(['sort' => 'score']) }}" class="{{ $sort === 'score' ? 'is-on' : '' }}">Highest score</a>
    </nav>
</section>

@if ($calls->isEmpty())
    <section class="ws-card ws-empty-state" style="margin-top:14px"><h2>No sales calls {{ $result ? 'with this result' : 'yet' }}</h2><p class="ws-muted">Log a discovery or sales call with its result and notes, and draft the follow-up right here. It shows up on the lead too.</p></section>
@else
    <div class="sc-grid">
        @foreach ($calls as $c)
            @php [$band, $bandTone] = $c->score['band']; $who = $c->person ?: $c->organization ?: 'Unknown'; @endphp
            <article class="sc-card is-{{ $bandTone }}" id="call-{{ $c->id }}" data-sc-card @if ($open === $c->id) data-sc-autopen @endif>
                <button type="button" class="sc-card-hit" data-sc-open aria-label="Open {{ $c->title }}"></button>
                <header class="sc-card-head">
                    <span class="sc-avatar">{{ mb_strtoupper(mb_substr($who, 0, 1)) }}{{ mb_strtoupper(mb_substr(\Illuminate\Support\Str::after($who, ' '), 0, 1)) }}</span>
                    <div class="sc-card-who">
                        <strong>{{ $who }}</strong>
                        <small>{{ $c->organization && $c->person ? $c->organization.' · ' : '' }}{{ $c->at?->isToday() ? 'Today '.$c->at->format('g:ia') : $c->at?->format('M j, g:ia') }}{{ $c->minutes ? ' · '.$c->minutes.' min' : '' }}</small>
                    </div>
                    <div class="sc-score is-{{ $bandTone }}" style="--v:{{ $c->score['value'] }}" title="Call score {{ $c->score['value'] }} of 100{{ ($c->score['by'] ?? '') === 'ai' ? ' (AI)' : ' (quick read; AI score coming)' }}">
                        <b>{{ $c->score['value'] }}</b><span>{{ $band }}</span>
                    </div>
                </header>
                <p class="sc-card-title">{{ $c->title }}</p>
                <p class="sc-card-sum">{{ $c->score['summary'] ?? \Illuminate\Support\Str::limit($c->notes ?: 'No notes yet. Open to add them.', 170) }}</p>
                <ul class="sc-signals">
                    @foreach ($signals as $key => [$label])
                        @php $sig = $c->score['signals'][$key] ?? ['level' => 'unknown', 'quote' => '']; @endphp
                        <li class="is-{{ $sig['level'] }}" title="{{ $label }}: {{ $sig['level'] === 'unknown' ? 'not discussed' : $sig['level'] }}{{ $sig['quote'] ? ' — “'.$sig['quote'].'”' : '' }}"><i></i>{{ $label }}</li>
                    @endforeach
                </ul>
                <footer class="sc-card-foot">
                    <span class="sc-chip is-{{ $c->tone }} is-on">{{ $c->result_label }}</span>
                    @if ($c->audio)<span class="sc-has">@include('workspace::partials.icon', ['name' => 'play', 'size' => 12]) Recording</span>@endif
                    @if ($c->follow_up !== '')<span class="sc-has">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 12]) Follow-up drafted</span>@endif
                    @if ($c->user)<span class="ws-muted sc-by">{{ $c->user }}</span>@endif
                </footer>

                <dialog class="sc-panel" data-sc-panel aria-label="{{ $c->title }}">
                    <header class="sc-panel-head">
                        <div class="sc-score is-{{ $bandTone }} is-lg" style="--v:{{ $c->score['value'] }}"><b>{{ $c->score['value'] }}</b><span>{{ $band }}</span></div>
                        <div class="sc-panel-title">
                            <h2>{{ $c->title }}</h2>
                            <p class="ws-muted">@if ($c->organization_id)<a href="{{ route('admin.workspace.leads.view', $c->organization_id) }}">{{ $c->person ? $c->person.' · ' : '' }}{{ $c->organization }}</a>@else{{ $c->person }}@endif · {{ $c->at?->format('D, M j, Y g:ia') }}{{ $c->minutes ? ' · '.$c->minutes.' min' : '' }}{{ $c->user ? ' · '.$c->user : '' }}</p>
                        </div>
                        <button type="button" class="ws-btn is-ghost is-sm is-icon" data-sc-panel-close aria-label="Close">✕</button>
                    </header>
                    <div class="sc-panel-body">
                        <div class="sc-panel-main">
                            @if ($c->audio)
                                <div class="ws-cc-player" data-ws-player>
                                    <button type="button" class="ws-cc-play" data-ws-play aria-label="Play recording">@include('workspace::partials.icon', ['name' => 'play', 'size' => 16])</button>
                                    <div class="ws-cc-track"><input type="range" min="0" max="1000" value="0" step="1" data-ws-seek aria-label="Seek"><div class="ws-cc-fill" data-ws-fill></div></div>
                                    <span class="ws-cc-time" data-ws-time>0:00</span>
                                    <button type="button" class="ws-cc-speed" data-ws-speed title="Playback speed">1×</button>
                                    <audio preload="none" src="{{ $c->audio }}"></audio>
                                </div>
                            @elseif ($c->recording)
                                <p class="ws-cc-norec">@include('workspace::partials.icon', ['name' => 'play', 'size' => 13]) The recording link is a web page, not an audio file, so it can't play here. <a href="{{ $c->recording }}" target="_blank" rel="noopener noreferrer">Open recording page</a></p>
                            @endif
                            <section class="sc-breakdown">
                                <h3>Why it scored {{ $c->score['value'] }} <small class="ws-muted">{{ ($c->score['by'] ?? '') === 'ai' ? 'AI read of your notes' : 'Quick read of your notes' }}</small></h3>
                                @if (!empty($c->score['summary']))<p class="sc-verdict">{{ $c->score['summary'] }}</p>@endif
                                <ul>
                                    @foreach ($signals as $key => [$label, $weight])
                                        @php $sig = $c->score['signals'][$key] ?? ['level' => 'unknown', 'quote' => '']; @endphp
                                        <li class="is-{{ $sig['level'] }}">
                                            <span class="sc-bd-label">{{ $label }}</span>
                                            <span class="sc-bd-bar"><i style="width:{{ (int) ((\Webkul\Workspace\Platform\CallScore::LEVELS[$sig['level']] ?? 0) * 100) }}%"></i></span>
                                            <span class="sc-bd-level">{{ ['strong' => 'Strong', 'some' => 'Some', 'none' => 'No', 'unknown' => 'Not discussed'][$sig['level']] ?? 'Not discussed' }}</span>
                                            @if ($sig['quote'])<q>{{ $sig['quote'] }}</q>@endif
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($canEdit)<form method="POST" action="{{ route('admin.workspace.sales_calls.score', $c->id) }}">@csrf<button class="ws-btn is-sm is-ghost">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 13]) Score again</button></form>@endif
                            </section>
                            <form method="POST" action="{{ route('admin.workspace.sales_calls.update', $c->id) }}" class="sc-form" data-sc-edit>@csrf @method('PUT')
                                @if ($canEdit)<fieldset class="is-wide sc-result-pick"><legend>Result</legend>@foreach ($results as $key => [$label, $tone])<label class="sc-chip is-{{ $tone }}"><input type="radio" name="result" value="{{ $key }}" @checked($c->result === $key)>{{ $label }}</label>@endforeach</fieldset>@endif
                                <label class="is-wide">Notes<textarea class="ws-input" name="notes" rows="7" @disabled(! $canEdit)>{{ $c->notes }}</textarea></label>
                                <label class="is-wide">Follow-up email <span class="ws-muted">(a draft; nothing is sent from here)</span><textarea class="ws-input" name="follow_up" rows="7" data-sc-followup @disabled(! $canEdit)>{{ $c->follow_up }}</textarea></label>
                                @if ($canEdit)
                                    <footer class="is-wide">
                                        <button class="ws-btn is-primary is-sm">Save</button>
                                        <button type="button" class="ws-btn is-sm" data-sc-draft="{{ route('admin.workspace.sales_calls.follow_up', $c->id) }}">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 13]) Draft follow-up</button>
                                        <button type="submit" class="ws-btn is-sm" formaction="{{ route('admin.workspace.sales_calls.to_drafts', $c->id) }}" formmethod="POST" data-sc-todrafts @disabled(! $c->email) title="{{ $c->email ? 'Opens it in Inbox › Jarvis drafts to review and send' : 'This contact has no email address' }}">{{ $c->drafted ? 'Send to drafts again' : 'Move to email drafts' }}</button>
                                    </footer>
                                @endif
                            </form>
                        </div>
                        @if ($c->transcript !== '')
                            <aside class="sc-panel-side">
                                <h3>Transcript</h3>
                                <div class="ws-cc-transcript">
                                    @foreach (\Webkul\Workspace\Services\CallRecords::transcript($c->transcript) as $turn)
                                        <div class="ws-cc-turn is-{{ $turn['side'] }}">@if ($turn['side'] !== 'other')<b>{{ $turn['side'] === 'agent' ? ($c->user ?: 'You') : ($c->person ?: 'Contact') }}</b>@endif<p>{{ $turn['text'] }}</p></div>
                                    @endforeach
                                </div>
                            </aside>
                        @endif
                    </div>
                </dialog>
            </article>
        @endforeach
    </div>
@endif
@endsection

@push('scripts')
@include('workspace::leads._call-scripts')
<script>
(() => {
    const dialog = document.querySelector('[data-sc-dialog]');
    if (dialog) {
        const $ = (s) => dialog.querySelector(s);
        const who = $('[data-sc-who]'), list = $('[data-sc-results]'), picked = $('[data-sc-picked]');
        const pick = (org, person, label) => { $('[data-sc-org]').value = org || ''; $('[data-sc-person]').value = person || ''; picked.textContent = label || ''; picked.hidden = !label; who.hidden = !!label; list.hidden = true; };
        picked.addEventListener('click', () => { pick('', '', ''); who.value = ''; who.focus(); });
        const open = (p = {}) => {
            $('[data-sc-form]').reset(); pick(p.org, p.person, p.picked);
            who.value = p.picked ? '' : (p.who || ''); $('[data-sc-email]').value = p.email || ''; $('[data-sc-title]').value = p.title || '';
            $('[data-sc-notes]').value = p.notes || ''; $('[data-sc-rec]').value = p.rec || '';
            const now = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16); $('[data-sc-at]').value = p.at || now;
            dialog.showModal(); if (!p.picked) { who.focus(); if (who.value) who.dispatchEvent(new Event('input')); }
        };
        document.querySelector('[data-sc-new]')?.addEventListener('click', () => open());
        document.querySelectorAll('[data-sc-prefill]').forEach((b) => b.addEventListener('click', () => open(JSON.parse(b.dataset.scPrefill))));
        $('[data-sc-close]').addEventListener('click', () => dialog.close());
        let timer;
        who.addEventListener('input', () => {
            clearTimeout(timer);
            const q = who.value.trim(); if (q.length < 2) { list.hidden = true; return; }
            timer = setTimeout(async () => {
                const res = await fetch(@json(route('admin.workspace.search')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const rows = ((await res.json()).data || []).map((r) => ({ ...r, org: (r.url.match(/\/workspace\/leads\/(\d+)/) || [])[1], person: (r.url.match(/persons\/view\/(\d+)/) || [])[1] })).filter((r) => r.org || r.person);
                list.innerHTML = rows.length ? '' : '<li class="ws-muted">No match. Add the lead first from Leads.</li>';
                rows.forEach((r) => { const li = document.createElement('li'); li.innerHTML = '<strong></strong> <small></small>'; li.querySelector('strong').textContent = r.title; li.querySelector('small').textContent = [r.type, r.subtitle].filter(Boolean).join(' · ');
                    li.addEventListener('click', () => pick(r.org, r.org ? null : r.person, r.title + (r.subtitle ? ' · ' + r.subtitle : ''))); list.appendChild(li); });
                list.hidden = false;
            }, 200);
        });
        $('[data-sc-form]').addEventListener('submit', (e) => { if (!$('[data-sc-org]').value && !$('[data-sc-person]').value) { e.preventDefault(); ws.toast('Choose who the call was with.', true); who.focus(); } });
    }
    document.querySelectorAll('[data-sc-card]').forEach((card) => {
        const panel = card.querySelector('[data-sc-panel]');
        const show = () => { panel.showModal(); history.replaceState(null, '', '#' + card.id); };
        card.querySelector('[data-sc-open]').addEventListener('click', show);
        panel.querySelector('[data-sc-panel-close]').addEventListener('click', () => panel.close());
        panel.addEventListener('click', (e) => { if (e.target === panel) panel.close(); });
        panel.addEventListener('close', () => { panel.querySelectorAll('audio').forEach((a) => a.pause()); history.replaceState(null, '', location.pathname + location.search); });
        if (card.hasAttribute('data-sc-autopen') || location.hash === '#' + card.id) show();
    });
    document.querySelectorAll('[data-sc-draft]').forEach((b) => b.addEventListener('click', async () => {
        const box = b.closest('form').querySelector('[data-sc-followup]');
        if (box.value.trim() && !confirm('Replace the follow-up you have with a new draft?')) return;
        b.disabled = true; const label = b.innerHTML; b.textContent = 'Drafting…';
        const form = b.closest('form'); await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const res = await fetch(b.dataset.scDraft, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
        b.disabled = false; b.innerHTML = label;
        if (res.ok) { box.value = (await res.json()).follow_up; ws.toast('Follow-up drafted. Edit it, then save or move it to your email drafts.'); } else ws.toast('Could not draft the follow-up.', true);
    }));
})();
</script>
@endpush
