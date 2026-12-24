@extends('workspace::layouts.app')

@section('title', 'Tasks')

@section('content')
    @php
        $wsTaskConfig = [
            'urls' => [
                'board' => route('admin.workspace.tasks.board'),
                'store' => route('admin.workspace.tasks.store'),
                'clients' => route('admin.workspace.tasks.clients'),
                'update' => route('admin.workspace.tasks.update', '__ID__'),
                'move' => route('admin.workspace.tasks.move', '__ID__'),
                'delete' => route('admin.workspace.tasks.delete', '__ID__'),
            ],
            'statuses' => $statuses,
            'priorities' => $priorities,
            'defaultPoints' => $defaultPoints,
            'canEdit' => $canEdit,
            'me' => auth()->guard('user')->id(),
            'open' => (int) request('task') ?: null,
        ];
    @endphp

    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">Tasks</h1>
            <div class="ws-page-actions">
                @if ($canEdit)
                    <button type="button" class="ws-btn is-primary is-sm" data-ws-task-new>
                        @include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) New task
                    </button>
                @endif
            </div>
        </div>
        <p class="ws-muted" style="margin: 6px 0 0; max-width: 760px;">Assign work to your team, link it to a client and move it across the board. Finishing a task earns its points, with a bonus for finishing on time.</p>
    </div>

    <div class="ws-tasks" id="ws-tasks" data-config="{{ json_encode($wsTaskConfig) }}">
        <div class="ws-tasks-toolbar">
            <div class="ws-btn-group" data-ws-task-view role="tablist" aria-label="Task view">
                <button type="button" class="ws-btn is-sm" data-view="today" role="tab">Today</button>
                <button type="button" class="ws-btn is-sm" data-view="board" role="tab">Board</button>
            </div>
            <div class="ws-btn-group" data-ws-task-scope>
                <button type="button" class="ws-btn is-sm is-active" data-scope="me">My tasks</button>
                <button type="button" class="ws-btn is-sm" data-scope="all">Everyone</button>
            </div>
            <select class="ws-select is-sm" data-ws-task-person aria-label="Assigned to">
                <option value="">Any teammate</option>
                @foreach ($assignees as $assignee)
                    <option value="{{ $assignee->id }}">{{ $assignee->name }}</option>
                @endforeach
            </select>
            <input type="search" class="ws-input is-sm" placeholder="Search tasks" data-ws-task-search aria-label="Search tasks">
            <span class="ws-task-filter-pill" data-ws-task-client-pill hidden>
                <span data-label></span>
                <button type="button" aria-label="Clear client filter">&times;</button>
            </span>
            <span class="ws-faint ws-task-sync" data-ws-task-sync>Syncing…</span>
        </div>

        <div class="ws-task-today" data-ws-task-today hidden aria-live="polite"></div>

        <div class="ws-tasks-layout">
            <div class="ws-task-board" data-ws-task-board>
                @foreach ($statuses as $key => $label)
                    <section class="ws-task-col" data-status="{{ $key }}">
                        <header class="ws-task-col-head">
                            <span class="ws-task-col-dot is-{{ $key }}"></span>
                            <span class="ws-task-col-title">{{ $label }}</span>
                            <span class="ws-task-col-count" data-count>0</span>
                            @if ($canEdit && $key !== 'done')
                                <button type="button" class="ws-btn is-ghost is-sm is-icon" data-ws-task-new="{{ $key }}" aria-label="Add a task to {{ $label }}">
                                    @include('workspace::partials.icon', ['name' => 'plus', 'size' => 14])
                                </button>
                            @endif
                        </header>
                        <div class="ws-task-list" data-list>
                            <div class="ws-task-empty">Loading…</div>
                        </div>
                    </section>
                @endforeach
            </div>

            <aside class="ws-task-side">
                <div class="ws-card ws-task-profile">
                    <div class="ws-task-level">
                        <div class="ws-task-level-badge" data-ws-level>1</div>
                        <div>
                            <div class="ws-task-points"><strong data-ws-points>0</strong> points</div>
                            <div class="ws-faint" style="font-size: 12px;"><span data-ws-week>0</span> this week</div>
                        </div>
                    </div>
                    <div class="ws-task-progress"><span data-ws-progress style="width: 0%"></span></div>
                    <div class="ws-faint" style="font-size: 12px;" data-ws-next>Level up at 100 points</div>
                </div>

                <div class="ws-card ws-task-leaders">
                    <div class="ws-task-leaders-head">
                        <strong>Leaderboard</strong>
                        <div class="ws-btn-group" data-ws-task-period>
                            <button type="button" class="ws-btn is-sm is-active" data-period="week">Week</button>
                            <button type="button" class="ws-btn is-sm" data-period="month">Month</button>
                            <button type="button" class="ws-btn is-sm" data-period="all">All</button>
                        </div>
                    </div>
                    <ol class="ws-task-leaderboard" data-ws-leaderboard>
                        <li class="ws-faint">Nobody has finished a task yet.</li>
                    </ol>
                </div>

                <div class="ws-card ws-task-rules">
                    <strong>How points work</strong>
                    <ul>
                        @foreach ($defaultPoints as $priority => $points)
                            <li><span class="ws-task-prio is-{{ $priority }}"></span>{{ $priorities[$priority] }} <span class="ws-faint">{{ $points }} pts</span></li>
                        @endforeach
                        <li class="ws-faint">+20% when finished by the due date.</li>
                    </ul>
                </div>
            </aside>
        </div>
    </div>

    <div class="ws-modal-backdrop" id="ws-task-modal" hidden>
        <form class="ws-modal" style="width: min(560px, 100%);" data-ws-task-form novalidate>
            <div class="ws-modal-head">
                <h2 data-ws-task-form-title>New task</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-field">
                    <label for="ws-task-title">What needs doing?</label>
                    <input class="ws-input is-full" id="ws-task-title" name="title" required maxlength="255" autofocus placeholder="Send the proposal to…">
                </div>
                <div class="ws-field">
                    <label for="ws-task-comment">Details</label>
                    <textarea class="ws-textarea" id="ws-task-comment" name="comment" rows="3" placeholder="Steps, links, context"></textarea>
                </div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label for="ws-task-user">Assign to</label>
                        <select class="ws-select is-full" id="ws-task-user" name="user_id">
                            @foreach ($assignees as $assignee)
                                <option value="{{ $assignee->id }}">{{ $assignee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ws-field ws-task-client-field">
                        <label for="ws-task-client">Client</label>
                        <input class="ws-input is-full" id="ws-task-client" autocomplete="off" placeholder="Search companies" data-ws-task-client>
                        <input type="hidden" name="organization_id">
                        <div class="ws-task-suggest" data-ws-task-suggest hidden></div>
                    </div>
                </div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label for="ws-task-due">Due</label>
                        <input class="ws-input is-full" type="date" id="ws-task-due" name="due">
                    </div>
                    <div class="ws-field">
                        <label for="ws-task-status">Column</label>
                        <select class="ws-select is-full" id="ws-task-status" name="status">
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label for="ws-task-priority">Priority</label>
                        <select class="ws-select is-full" id="ws-task-priority" name="priority">
                            @foreach ($priorities as $key => $label)
                                <option value="{{ $key }}" @selected($key === 'normal')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ws-field">
                        <label for="ws-task-points">Points</label>
                        <input class="ws-input is-full" type="number" min="1" max="500" id="ws-task-points" name="points" value="{{ $defaultPoints['normal'] }}">
                    </div>
                </div>
                <p class="ws-faint" style="margin: 0; font-size: 12px;" data-ws-task-meta></p>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn is-danger" data-ws-task-delete hidden style="margin-right: auto;">Delete</button>
                <button type="button" class="ws-btn" data-ws-close>Cancel</button>
                @if ($canEdit)
                    <button type="submit" class="ws-btn is-primary">Save task</button>
                @endif
            </div>
        </form>
    </div>
@endsection

@push('styles')
    <style>
        .ws-tasks { padding: 14px 24px 24px; }
        .ws-tasks-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .ws-tasks-toolbar .ws-input.is-sm, .ws-tasks-toolbar .ws-select.is-sm { height: 28px; font-size: 12.5px; }
        .ws-tasks-toolbar .ws-input.is-sm { width: 200px; }
        .ws-task-sync { margin-left: auto; font-size: 12px; }
        .ws-task-filter-pill { display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 4px 0 10px; border-radius: 999px; background: var(--ws-accent-soft); color: var(--ws-accent); font-size: 12.5px; font-weight: 600; }
        .ws-task-filter-pill button { border: 0; background: transparent; color: inherit; font-size: 16px; cursor: pointer; padding: 0 6px; }
        .ws-tasks-layout { display: grid; grid-template-columns: minmax(0, 1fr) 280px; gap: 16px; align-items: start; }
        .ws-task-board { display: grid; grid-template-columns: repeat(4, minmax(220px, 1fr)); gap: 12px; overflow-x: auto; padding-bottom: 6px; }
        .ws-task-col { background: var(--ws-surface); border: 1px solid var(--ws-border); border-radius: var(--ws-radius); display: flex; flex-direction: column; min-height: 420px; max-height: calc(100vh - 210px); }
        .ws-task-col.is-over { border-color: var(--ws-accent); background: var(--ws-accent-soft); }
        .ws-task-col-head { display: flex; align-items: center; gap: 8px; padding: 10px 10px 8px 12px; font-weight: 600; font-size: 13px; }
        .ws-task-col-title { flex: 1; }
        .ws-task-col-count { font-size: 11.5px; color: var(--ws-muted); background: #fff; border: 1px solid var(--ws-border); border-radius: 999px; padding: 1px 8px; }
        .ws-task-col-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ws-faint); }
        .ws-task-col-dot.is-in_progress { background: #3b82f6; }
        .ws-task-col-dot.is-review { background: var(--ws-warn); }
        .ws-task-col-dot.is-done { background: var(--ws-success); }
        .ws-task-list { flex: 1; overflow-y: auto; padding: 2px 8px 10px; display: flex; flex-direction: column; gap: 8px; min-height: 60px; }
        .ws-task-empty { color: var(--ws-faint); font-size: 12.5px; text-align: center; padding: 18px 6px; border: 1.5px dashed var(--ws-border-strong); border-radius: 8px; }
        .ws-task-card { background: #fff; border: 1px solid var(--ws-border); border-radius: 9px; padding: 10px 11px; box-shadow: var(--ws-shadow); cursor: pointer; display: flex; flex-direction: column; gap: 7px; transition: box-shadow .12s, transform .12s; position: relative; }
        .ws-task-card:hover { box-shadow: var(--ws-shadow-lg); }
        .ws-task-card.is-dragging { opacity: .45; }
        .ws-task-card.is-done .ws-task-title { text-decoration: line-through; color: var(--ws-muted); }
        .ws-task-card.is-urgent { border-left: 3px solid var(--ws-danger); }
        .ws-task-card.is-high { border-left: 3px solid var(--ws-warn); }
        .ws-task-title { font-size: 13.5px; font-weight: 600; line-height: 1.35; word-break: break-word; }
        .ws-task-row { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 11.5px; }
        .ws-task-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 999px; background: var(--ws-surface); border: 1px solid var(--ws-border); color: var(--ws-muted); max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ws-task-chip.is-client { color: var(--ws-link); cursor: pointer; }
        .ws-task-chip.is-overdue { color: var(--ws-danger); border-color: #f6c4c6; background: #fff3f3; }
        .ws-task-chip.is-today { color: #b45309; border-color: #f8dfb0; background: #fff8eb; }
        .ws-task-chip.is-points { color: #7c3aed; border-color: #e3d5fb; background: #f7f2ff; font-weight: 600; }
        .ws-task-chip.is-earned { color: var(--ws-success); border-color: #bfe7cc; background: #effbf3; font-weight: 600; }
        .ws-task-foot { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
        .ws-task-advance { border: 1px solid var(--ws-border); background: #fff; border-radius: 6px; height: 24px; padding: 0 8px; font-size: 11.5px; color: var(--ws-muted); cursor: pointer; }
        .ws-task-advance:hover { color: var(--ws-accent); border-color: var(--ws-accent); }
        .ws-task-prio { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px; background: var(--ws-faint); }
        .ws-task-prio.is-normal { background: #3b82f6; }
        .ws-task-prio.is-high { background: var(--ws-warn); }
        .ws-task-prio.is-urgent { background: var(--ws-danger); }
        .ws-task-side { display: flex; flex-direction: column; gap: 12px; position: sticky; top: 12px; }
        .ws-task-side .ws-card { padding: 14px; }
        .ws-task-level { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
        .ws-task-level-badge { width: 44px; height: 44px; border-radius: 12px; background: linear-gradient(135deg, #f97316, #d2522b); color: #fff; font-weight: 800; font-size: 18px; display: grid; place-items: center; position: relative; }
        .ws-task-level-badge::after { content: 'LVL'; position: absolute; bottom: -7px; font-size: 8.5px; letter-spacing: .08em; background: #1c2230; padding: 1px 5px; border-radius: 4px; }
        .ws-task-points { font-size: 15px; }
        .ws-task-points strong { font-size: 22px; }
        .ws-task-progress { height: 8px; background: var(--ws-surface); border: 1px solid var(--ws-border); border-radius: 999px; overflow: hidden; margin-bottom: 6px; }
        .ws-task-progress span { display: block; height: 100%; background: linear-gradient(90deg, #f97316, #d2522b); transition: width .4s; }
        .ws-task-leaders-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
        .ws-task-leaders-head .ws-btn.is-sm { height: 24px; padding: 0 7px; font-size: 11.5px; }
        .ws-task-leaderboard { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; font-size: 13px; }
        .ws-task-leaderboard li { display: flex; align-items: center; gap: 8px; }
        .ws-task-leaderboard .ws-rank { width: 20px; text-align: center; font-weight: 700; color: var(--ws-faint); }
        .ws-task-leaderboard .is-me { font-weight: 700; }
        .ws-task-leaderboard .ws-score { margin-left: auto; font-weight: 700; color: #7c3aed; }
        .ws-task-rules ul { list-style: none; margin: 8px 0 0; padding: 0; display: flex; flex-direction: column; gap: 5px; font-size: 12.5px; }
        .ws-task-rules li { display: flex; align-items: center; }
        .ws-task-rules li .ws-faint { margin-left: auto; }
        .ws-task-client-field { position: relative; }
        .ws-task-suggest { position: absolute; top: 100%; left: 0; right: 0; z-index: 5; background: #fff; border: 1px solid var(--ws-border-strong); border-radius: 8px; box-shadow: var(--ws-shadow-lg); margin-top: 4px; max-height: 220px; overflow: auto; }
        .ws-task-suggest button { display: block; width: 100%; text-align: left; border: 0; background: transparent; padding: 8px 10px; font-size: 13px; cursor: pointer; }
        .ws-task-suggest button:hover, .ws-task-suggest button.is-active { background: var(--ws-surface); }
        .ws-task-burst { position: fixed; z-index: 120; pointer-events: none; font-weight: 800; font-size: 22px; color: #7c3aed; text-shadow: 0 2px 8px rgba(124, 58, 237, .25); animation: ws-task-burst 1.4s ease-out forwards; }
        @keyframes ws-task-burst { 0% { opacity: 0; transform: translateY(10px) scale(.7); } 15% { opacity: 1; transform: translateY(0) scale(1.15); } 100% { opacity: 0; transform: translateY(-70px) scale(1); } }
        @media (max-width: 1100px) { .ws-tasks-layout { grid-template-columns: 1fr; } .ws-task-side { position: static; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); } }
        @media (max-width: 720px) { .ws-tasks { padding: 12px; } .ws-task-board { grid-template-columns: repeat(4, 82vw); scroll-snap-type: x mandatory; } .ws-task-col { scroll-snap-align: start; max-height: none; } }
    </style>
@endpush

@push('scripts')
    <script>
        (function () {
            const root = document.getElementById('ws-tasks');
            if (! root) return;

            const config = JSON.parse(root.dataset.config);
            const order = Object.keys(config.statuses);
            const url = (name, id) => config.urls[name].replace('__ID__', id);
            const form = document.querySelector('[data-ws-task-form]');
            const state = { scope: 'me', person: '', q: '', client: null, period: 'week', cards: {}, dragging: null, busy: false, version: 0 };
            let pollTimer = null;
            let searchTimer = null;

            const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

            function query() {
                const params = new URLSearchParams({ period: state.period });
                params.set('assignee', state.person || state.scope);
                if (state.q) params.set('q', state.q);
                if (state.client) params.set('organization_id', state.client.id);

                return params.toString();
            }

            async function load(quiet) {
                if (state.dragging || state.busy) return;
                const version = ++state.version;
                const sync = root.querySelector('[data-ws-task-sync]');
                if (! quiet) sync.textContent = 'Syncing…';
                try {
                    const data = await ws.request('GET', config.urls.board + '?' + query());
                    if (version !== state.version || state.dragging) return;
                    render(data);
                    sync.textContent = 'Synced ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
                } catch (error) {
                    sync.textContent = 'Offline, retrying';
                    if (! quiet) ws.toast(error.message, true);
                }
            }

            function render(data) {
                state.cards = {};
                order.forEach(function (status) {
                    const column = root.querySelector('.ws-task-col[data-status="' + status + '"]');
                    const cards = data.columns[status] || [];
                    column.querySelector('[data-count]').textContent = cards.length;
                    const list = column.querySelector('[data-list]');
                    cards.forEach((card) => { state.cards[card.id] = card; });
                    list.innerHTML = cards.length ? cards.map(cardHtml).join('') : '<div class="ws-task-empty">' + (status === 'done' ? 'Finished tasks land here' : 'Nothing here') + '</div>';
                });
                renderProfile(data.profile);
                renderLeaders(data.leaderboard);
                renderToday();

                if (config.open && state.cards[config.open]) {
                    edit(state.cards[config.open]);
                    config.open = null;
                }
            }

            /* ---------- Today view: open tasks grouped by when they're due ---------- */
            const views = { current: localStorage.getItem('ws-task-view') || 'today' };
            function setView(view) {
                views.current = view;
                localStorage.setItem('ws-task-view', view);
                root.querySelectorAll('[data-ws-task-view] [data-view]').forEach((b) => { const on = b.dataset.view === view; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
                root.querySelector('[data-ws-task-today]').hidden = view !== 'today';
                root.querySelector('.ws-tasks-layout').hidden = view === 'today';
            }
            function renderToday() {
                const box = root.querySelector('[data-ws-task-today]');
                const open = Object.values(state.cards).filter((c) => c.status !== 'done');
                const start = new Date(); start.setHours(0, 0, 0, 0);
                const day = 86400000, weekEnd = new Date(start.getTime() + (7 - ((start.getDay() + 6) % 7)) * day);
                const groups = [['overdue', 'Overdue'], ['today', 'Today'], ['tomorrow', 'Tomorrow'], ['week', 'Later this week'], ['later', 'Later'], ['none', 'No due date']].map(([k, l]) => ({ key: k, label: l, cards: [] }));
                const pick = (k) => groups.find((g) => g.key === k).cards;
                open.forEach((c) => {
                    if (! c.due) return pick('none').push(c);
                    const d = new Date(c.due), t = d.getTime();
                    if (t < start.getTime()) pick('overdue').push(c);
                    else if (t < start.getTime() + day) pick('today').push(c);
                    else if (t < start.getTime() + 2 * day) pick('tomorrow').push(c);
                    else if (t < weekEnd.getTime()) pick('week').push(c);
                    else pick('later').push(c);
                });
                groups.forEach((g) => g.cards.sort((a, b) => (a.due ? new Date(a.due) : Infinity) - (b.due ? new Date(b.due) : Infinity)));
                const counts = '<div class="ws-today-stats">'
                    + '<span class="' + (pick('overdue').length ? 'is-overdue' : '') + '"><strong>' + pick('overdue').length + '</strong> overdue</span>'
                    + '<span><strong>' + pick('today').length + '</strong> due today</span>'
                    + '<span><strong>' + (pick('tomorrow').length + pick('week').length) + '</strong> this week</span></div>';
                if (! open.length) {
                    box.innerHTML = counts + '<div class="ws-today-empty"><strong>You\'re all caught up.</strong><span>New tasks from leads, calls and reminders show up here.</span>'
                        + (config.canEdit ? '<button type="button" class="ws-btn is-sm" data-ws-task-new="todo">Add a task</button>' : '') + '</div>';
                    box.querySelector('[data-ws-task-new]')?.addEventListener('click', () => openForm(null, 'todo'));
                    return;
                }
                box.innerHTML = counts + groups.filter((g) => g.cards.length).map((g) => '<section class="ws-today-group is-' + g.key + '"><h3>' + g.label + ' <span>' + g.cards.length + '</span></h3>'
                    + g.cards.map((c) => cardHtml(c).replace('class="ws-task-card', 'class="ws-task-card is-row').replace(/<button type="button" class="ws-task-advance" data-advance="[a-z_]+">[^<]*<\/button>/, config.canEdit ? '<button type="button" class="ws-task-advance" data-advance="done">✓ Done</button>' : '')).join('') + '</section>').join('');
            }
            root.querySelectorAll('[data-ws-task-view] [data-view]').forEach((b) => b.addEventListener('click', () => setView(b.dataset.view)));
            setView(views.current);

            function cardHtml(card) {
                const next = order[order.indexOf(card.status) + 1];
                const due = card.due_label ? '<span class="ws-task-chip ' + (card.overdue ? 'is-overdue' : (card.due_label === 'Today' ? 'is-today' : '')) + '">' + (card.overdue ? 'Overdue · ' : 'Due ') + escape(card.due_label) + '</span>' : '';
                const client = card.client ? '<span class="ws-task-chip is-client" data-client="' + card.client.id + '" data-name="' + escape(card.client.name) + '" title="Show this client\'s tasks">' + escape(card.client.name) + '</span>' : '';
                const points = card.points_awarded !== null && card.points_awarded !== undefined
                    ? '<span class="ws-task-chip is-earned">+' + card.points_awarded + ' pts</span>'
                    : '<span class="ws-task-chip is-points">' + card.points + ' pts</span>';
                const avatar = card.assignee ? '<span class="ws-avatar is-sm" style="background: ' + escape(card.assignee.color) + '" title="' + escape(card.assignee.name) + '">' + escape(card.assignee.initials) + '</span>' : '<span class="ws-faint">Unassigned</span>';
                const advance = config.canEdit && next ? '<button type="button" class="ws-task-advance" data-advance="' + next + '">' + (next === 'done' ? '✓ Done' : '→ ' + escape(config.statuses[next])) + '</button>' : '';

                return '<article class="ws-task-card is-' + card.priority + (card.status === 'done' ? ' is-done' : '') + '" data-id="' + card.id + '" draggable="' + (config.canEdit ? 'true' : 'false') + '" tabindex="0">'
                    + '<div class="ws-task-title"><span class="ws-task-prio is-' + card.priority + '" title="' + escape(config.priorities[card.priority]) + ' priority"></span>' + escape(card.title) + '</div>'
                    + ((client || due) ? '<div class="ws-task-row">' + client + due + '</div>' : '')
                    + '<div class="ws-task-foot"><div class="ws-task-row">' + avatar + points + '</div>' + advance + '</div>'
                    + '</article>';
            }

            function renderProfile(profile) {
                if (! profile) return;
                root.querySelector('[data-ws-level]').textContent = profile.level;
                root.querySelector('[data-ws-points]').textContent = profile.points.toLocaleString();
                root.querySelector('[data-ws-week]').textContent = profile.week.toLocaleString();
                const floor = (profile.level - 1) * 100;
                root.querySelector('[data-ws-progress]').style.width = Math.min(100, Math.max(0, profile.points - floor)) + '%';
                root.querySelector('[data-ws-next]').textContent = (profile.next_level_at - profile.points) + ' points to level ' + (profile.level + 1);
            }

            function renderLeaders(rows) {
                const list = root.querySelector('[data-ws-leaderboard]');
                if (! rows || ! rows.length) {
                    list.innerHTML = '<li class="ws-faint">Nobody has finished a task ' + ({ week: 'this week', month: 'this month', all: 'yet' }[state.period]) + '.</li>';

                    return;
                }
                const medals = ['🥇', '🥈', '🥉'];
                list.innerHTML = rows.map((row, index) => '<li class="' + (row.user_id === config.me ? 'is-me' : '') + '">'
                    + '<span class="ws-rank">' + (medals[index] || index + 1) + '</span>'
                    + '<span class="ws-avatar is-sm" style="background: ' + escape(row.color) + '">' + escape(row.initials) + '</span>'
                    + '<span>' + escape(row.name) + ' <span class="ws-faint" style="font-weight: 400;">· ' + row.done + ' done</span></span>'
                    + '<span class="ws-score">' + row.points + '</span></li>').join('');
            }

            function burst(points, anchor) {
                const node = document.createElement('div');
                node.className = 'ws-task-burst';
                node.textContent = '+' + points + ' pts';
                const rect = anchor ? anchor.getBoundingClientRect() : { left: window.innerWidth / 2, top: window.innerHeight / 2, width: 0 };
                node.style.left = (rect.left + rect.width / 2 - 40) + 'px';
                node.style.top = (rect.top - 10) + 'px';
                document.body.append(node);
                setTimeout(() => node.remove(), 1500);
            }

            async function move(id, status, anchor) {
                const list = root.querySelector('.ws-task-col[data-status="' + status + '"] [data-list]');
                const ids = Array.from(list.querySelectorAll('.ws-task-card')).map((node) => Number(node.dataset.id));
                if (! ids.includes(id)) ids.unshift(id);
                state.busy = true;
                try {
                    const data = await ws.request('PUT', url('move', id), { status: status, order: ids });
                    if (data.earned) {
                        burst(data.earned, anchor);
                    }
                    ws.toast(data.earned ? 'Nice work! +' + data.earned + ' points' : data.message);
                } catch (error) {
                    ws.toast(error.message, true);
                } finally {
                    state.busy = false;
                    load(true);
                }
            }

            /* ---------- Drag and drop ---------- */
            root.addEventListener('dragstart', function (event) {
                const card = event.target.closest('.ws-task-card');
                if (! card || ! config.canEdit) return;
                state.dragging = card;
                card.classList.add('is-dragging');
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', card.dataset.id);
            });

            root.addEventListener('dragend', function () {
                if (state.dragging) state.dragging.classList.remove('is-dragging');
                root.querySelectorAll('.ws-task-col.is-over').forEach((node) => node.classList.remove('is-over'));
                state.dragging = null;
            });

            root.addEventListener('dragover', function (event) {
                const column = event.target.closest('.ws-task-col');
                if (! column || ! state.dragging) return;
                event.preventDefault();
                root.querySelectorAll('.ws-task-col.is-over').forEach((node) => node !== column && node.classList.remove('is-over'));
                column.classList.add('is-over');
                const list = column.querySelector('[data-list]');
                const after = Array.from(list.querySelectorAll('.ws-task-card:not(.is-dragging)')).find(function (node) {
                    const box = node.getBoundingClientRect();

                    return event.clientY < box.top + box.height / 2;
                });
                list.querySelector('.ws-task-empty')?.remove();
                if (after) list.insertBefore(state.dragging, after); else list.append(state.dragging);
            });

            root.addEventListener('drop', function (event) {
                const column = event.target.closest('.ws-task-col');
                if (! column || ! state.dragging) return;
                event.preventDefault();
                const card = state.dragging;
                card.classList.remove('is-dragging');
                column.classList.remove('is-over');
                state.dragging = null;
                move(Number(card.dataset.id), column.dataset.status, card);
            });

            /* ---------- Clicks ---------- */
            root.addEventListener('click', function (event) {
                const advance = event.target.closest('[data-advance]');
                const client = event.target.closest('[data-client]');
                const card = event.target.closest('.ws-task-card');

                if (advance && advance.closest('[data-ws-task-today]')) {
                    event.stopPropagation();
                    const node = advance.closest('.ws-task-card');
                    node.classList.add('is-leaving');
                    move(Number(node.dataset.id), advance.dataset.advance, node);

                    return;
                }
                if (advance) {
                    event.stopPropagation();
                    const node = advance.closest('.ws-task-card');
                    const list = root.querySelector('.ws-task-col[data-status="' + advance.dataset.advance + '"] [data-list]');
                    list.querySelector('.ws-task-empty')?.remove();
                    list.prepend(node);
                    move(Number(node.dataset.id), advance.dataset.advance, node);

                    return;
                }
                if (client) {
                    state.client = { id: Number(client.dataset.client), name: client.dataset.name };
                    const pill = root.querySelector('[data-ws-task-client-pill]');
                    pill.querySelector('[data-label]').textContent = state.client.name;
                    pill.hidden = false;
                    load();

                    return;
                }
                if (card && state.cards[card.dataset.id]) edit(state.cards[card.dataset.id]);
            });

            root.addEventListener('keydown', function (event) {
                const card = event.target.closest('.ws-task-card');
                if (card && event.key === 'Enter') edit(state.cards[card.dataset.id]);
            });

            root.querySelector('[data-ws-task-client-pill] button').addEventListener('click', function () {
                state.client = null;
                this.parentElement.hidden = true;
                load();
            });

            root.querySelectorAll('[data-ws-task-scope] [data-scope]').forEach((button) => button.addEventListener('click', function () {
                root.querySelectorAll('[data-ws-task-scope] [data-scope]').forEach((node) => node.classList.toggle('is-active', node === button));
                state.scope = button.dataset.scope;
                state.person = '';
                root.querySelector('[data-ws-task-person]').value = '';
                load();
            }));

            root.querySelector('[data-ws-task-person]').addEventListener('change', function () {
                state.person = this.value;
                root.querySelectorAll('[data-ws-task-scope] [data-scope]').forEach((node) => node.classList.toggle('is-active', ! state.person && node.dataset.scope === state.scope));
                load();
            });

            root.querySelector('[data-ws-task-search]').addEventListener('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => { state.q = this.value.trim(); load(); }, 250);
            });

            root.querySelectorAll('[data-ws-task-period] [data-period]').forEach((button) => button.addEventListener('click', function () {
                root.querySelectorAll('[data-ws-task-period] [data-period]').forEach((node) => node.classList.toggle('is-active', node === button));
                state.period = button.dataset.period;
                load(true);
            }));

            /* ---------- Create / edit ---------- */
            let editing = null;
            const field = (name) => form.elements[name];
            const clientInput = form.querySelector('[data-ws-task-client]');
            const suggest = form.querySelector('[data-ws-task-suggest]');
            let pointsTouched = false;

            function setClient(client) {
                field('organization_id').value = client ? client.id : '';
                clientInput.value = client ? client.name : '';
                suggest.hidden = true;
            }

            function openForm(card, status) {
                editing = card || null;
                form.reset();
                form.querySelectorAll('.ws-error').forEach((node) => node.remove());
                pointsTouched = !! card;
                form.querySelector('[data-ws-task-form-title]').textContent = card ? 'Edit task' : 'New task';
                form.querySelector('[data-ws-task-delete]').hidden = ! (card && config.canEdit);
                field('title').value = card ? card.title : '';
                field('comment').value = card ? card.comment : '';
                field('user_id').value = card && card.assignee ? card.assignee.id : (state.person || config.me);
                if (! field('user_id').value && field('user_id').options.length) field('user_id').selectedIndex = 0;
                setClient(card ? card.client : state.client);
                field('due').value = card && card.due ? card.due.slice(0, 10) : '';
                field('status').value = card ? card.status : (status || 'todo');
                field('status').disabled = !! card;
                field('status').closest('.ws-field').style.display = card ? 'none' : '';
                field('priority').value = card ? card.priority : 'normal';
                field('points').value = card ? card.points : config.defaultPoints.normal;
                form.querySelector('[data-ws-task-meta]').textContent = card && card.points_awarded !== null && card.points_awarded !== undefined ? 'Finished: ' + card.points_awarded + ' points were awarded to ' + (card.assignee ? card.assignee.name : 'the assignee') + '.' : '';
                form.querySelectorAll('input, select, textarea').forEach((node) => { if (! config.canEdit) node.disabled = true; });
                ws.openModal('ws-task-modal');
            }

            function edit(card) {
                if (card) openForm(card);
            }

            document.querySelectorAll('[data-ws-task-new]').forEach((button) => button.addEventListener('click', () => openForm(null, button.dataset.wsTaskNew || 'todo')));

            field('priority').addEventListener('change', function () {
                if (! pointsTouched) field('points').value = config.defaultPoints[this.value];
            });
            field('points').addEventListener('input', () => { pointsTouched = true; });

            let clientTimer = null;
            clientInput.addEventListener('input', function () {
                field('organization_id').value = '';
                clearTimeout(clientTimer);
                clientTimer = setTimeout(async () => {
                    try {
                        const data = await ws.request('GET', config.urls.clients + '?q=' + encodeURIComponent(clientInput.value.trim()));
                        suggest.innerHTML = data.data.length
                            ? data.data.map((client) => '<button type="button" data-id="' + client.id + '">' + escape(client.name) + '</button>').join('')
                            : '<div class="ws-faint" style="padding: 8px 10px; font-size: 12.5px;">No matching client</div>';
                        suggest.hidden = false;
                    } catch (error) {
                        ws.toast(error.message, true);
                    }
                }, 200);
            });
            clientInput.addEventListener('focus', () => clientInput.dispatchEvent(new Event('input')));
            clientInput.addEventListener('blur', () => setTimeout(() => { suggest.hidden = true; if (! field('organization_id').value) clientInput.value = ''; }, 150));
            suggest.addEventListener('mousedown', function (event) {
                const option = event.target.closest('button[data-id]');
                if (! option) return;
                event.preventDefault();
                setClient({ id: option.dataset.id, name: option.textContent });
            });

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (! config.canEdit) return;
                const title = field('title').value.trim();
                if (! title) { field('title').focus(); return; }
                const body = {
                    title: title,
                    comment: field('comment').value,
                    user_id: field('user_id').value || null,
                    organization_id: field('organization_id').value || null,
                    due: field('due').value || null,
                    priority: field('priority').value,
                    points: field('points').value ? Number(field('points').value) : null,
                };
                if (! editing) body.status = field('status').value === 'done' ? 'todo' : field('status').value;
                const button = form.querySelector('[type=submit]');
                button.disabled = true;
                try {
                    const data = editing ? await ws.request('PUT', url('update', editing.id), body) : await ws.request('POST', config.urls.store, body);
                    ws.closeModals();
                    ws.toast(data.message);
                    if (! editing && field('status').value === 'done' && data.id) {
                        await ws.request('PUT', url('move', data.id), { status: 'done' }).then((result) => result.earned && burst(result.earned));
                    }
                    load(true);
                } catch (error) {
                    ws.toast(error.message, true);
                } finally {
                    button.disabled = false;
                }
            });

            form.querySelector('[data-ws-task-delete]').addEventListener('click', async function () {
                if (! editing || ! window.confirm('Delete this task?')) return;
                try {
                    const data = await ws.request('DELETE', url('delete', editing.id));
                    ws.closeModals();
                    ws.toast(data.message);
                    load(true);
                } catch (error) {
                    ws.toast(error.message, true);
                }
            });

            /* ---------- Keep in sync ---------- */
            function schedule() {
                clearTimeout(pollTimer);
                pollTimer = setTimeout(function () {
                    if (! document.hidden && document.getElementById('ws-task-modal').hidden) load(true);
                    schedule();
                }, 15000);
            }
            document.addEventListener('visibilitychange', () => { if (! document.hidden) load(true); });

            load();
            schedule();
        })();
    </script>
@endpush
