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
                'details' => route('admin.workspace.tasks.details', '__ID__'),
                'items' => route('admin.workspace.tasks.items.store', '__ID__'),
                'item' => route('admin.workspace.tasks.items.update', '__ID__'),
                'comments' => route('admin.workspace.tasks.comments.store', '__ID__'),
                'pipelineStore' => route('admin.workspace.tasks.pipelines.store'),
                'pipelineUpdate' => route('admin.workspace.tasks.pipelines.update', '__ID__'),
                'pipelineDelete' => route('admin.workspace.tasks.pipelines.delete', '__ID__'),
            ],
            'pipelines' => $pipelines,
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
        <p class="ws-muted" style="margin: 6px 0 0; max-width: 760px;">Keep each kind of work on its own board: Client work, Sales and follow-up, Admin work, or any board you add. Assign tasks, link them to a client and move them across. Finishing a task earns its points, with a bonus for finishing on time.</p>
    </div>

    <div class="ws-tasks" id="ws-tasks" data-config="{{ json_encode($wsTaskConfig) }}">
        <nav class="ws-task-boards" data-ws-task-boards role="tablist" aria-label="Task boards"></nav>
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
            <div class="ws-task-main">
                <div class="ws-task-board" data-ws-task-board></div>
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
        <form class="ws-modal ws-tmodal is-new" data-ws-task-form novalidate>
            <div class="ws-tmodal-top">
                <span class="ws-tmodal-crumb">@include('workspace::partials.icon', ['name' => 'task']) <span data-ws-task-crumb>Tasks</span></span>
                <h2 class="ws-sr-only" data-ws-task-form-title>New task</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-tmodal-split">
                <div class="ws-tmodal-main">
                    <label class="ws-sr-only" for="ws-task-title">Task name</label>
                    <input class="ws-ttitle-input" id="ws-task-title" name="title" required maxlength="255" autofocus placeholder="Task name" autocomplete="off">

                    <div class="ws-tprops">
                        <div class="ws-tprop" data-ws-task-column-field>
                            <label for="ws-task-status">@include('workspace::partials.icon', ['name' => 'check-circle']) Status</label>
                            <select class="ws-tprop-input is-status" id="ws-task-status" name="status"></select>
                        </div>
                        <div class="ws-tprop">
                            <label for="ws-task-user">@include('workspace::partials.icon', ['name' => 'user']) Assignee</label>
                            <select class="ws-tprop-input" id="ws-task-user" name="user_id">
                                @foreach ($assignees as $assignee)
                                    <option value="{{ $assignee->id }}">{{ $assignee->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="ws-tprop">
                            <label for="ws-task-due">@include('workspace::partials.icon', ['name' => 'calendar']) Due date</label>
                            <input class="ws-tprop-input" type="date" id="ws-task-due" name="due">
                        </div>
                        <div class="ws-tprop">
                            <label for="ws-task-priority">@include('workspace::partials.icon', ['name' => 'alert']) Priority</label>
                            <select class="ws-tprop-input" id="ws-task-priority" name="priority">
                                @foreach ($priorities as $key => $label)
                                    <option value="{{ $key }}" @selected($key === 'normal')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="ws-tprop ws-task-client-field">
                            <label for="ws-task-client">@include('workspace::partials.icon', ['name' => 'building']) Client</label>
                            <div class="ws-tprop-wrap">
                                <input class="ws-tprop-input" id="ws-task-client" autocomplete="off" placeholder="Empty" data-ws-task-client>
                                <input type="hidden" name="organization_id">
                                <div class="ws-task-suggest" data-ws-task-suggest hidden></div>
                            </div>
                        </div>
                        <div class="ws-tprop">
                            <label for="ws-task-pipeline">@include('workspace::partials.icon', ['name' => 'columns']) Board</label>
                            <select class="ws-tprop-input" id="ws-task-pipeline" name="pipeline_id"></select>
                        </div>
                        <div class="ws-tprop">
                            <label for="ws-task-points">@include('workspace::partials.icon', ['name' => 'trophy']) Points</label>
                            <input class="ws-tprop-input" type="number" min="1" max="500" id="ws-task-points" name="points" value="{{ $defaultPoints['normal'] }}">
                        </div>
                    </div>

                    <div class="ws-tblock">
                        <label for="ws-task-comment" class="ws-tblock-label">Description</label>
                        <textarea class="ws-tdesc" id="ws-task-comment" name="comment" rows="3" placeholder="Add a description: steps, links, context"></textarea>
                    </div>

                    <div class="ws-tblock ws-task-items" data-ws-task-extra>
                        <div class="ws-tblock-label">Checklist <span class="ws-faint" data-ws-check-count></span></div>
                        <div class="ws-task-check-bar"><i data-ws-check-bar></i></div>
                        <ul data-ws-check-list></ul>
                        @if ($canEdit)<input class="ws-tadd-input" data-ws-check-new maxlength="255" placeholder="+ Add item">@endif
                    </div>
                    <p class="ws-faint" style="margin: 0; font-size: 12px;" data-ws-task-meta></p>
                </div>

                <aside class="ws-tmodal-side ws-task-thread" data-ws-task-side>
                    <div class="ws-tside-head">Activity</div>
                    <div class="ws-tfeed" data-ws-comment-list></div>
                    <div class="ws-tcompose">
                        <textarea rows="2" data-ws-comment-new maxlength="5000" placeholder="Write a comment…"></textarea>
                        <div class="ws-tcompose-foot"><span class="ws-faint">The assignee gets notified</span><button type="button" class="ws-btn is-primary is-sm" data-ws-comment-send>Comment</button></div>
                    </div>
                </aside>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn is-danger" data-ws-task-delete hidden style="margin-right: auto;">Delete</button>
                <button type="button" class="ws-btn" data-ws-close>Close</button>
                @if ($canEdit)
                    <button type="submit" class="ws-btn is-primary">Save task</button>
                @endif
            </div>
        </form>
    </div>

    <div class="ws-modal-backdrop" id="ws-board-modal" hidden>
        <form class="ws-modal" style="width: min(520px, 100%);" data-ws-board-form novalidate>
            <div class="ws-modal-head">
                <h2 data-ws-board-title>New board</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-field">
                    <label for="ws-board-name">Board name</label>
                    <input class="ws-input is-full" id="ws-board-name" name="name" required maxlength="100" placeholder="Client work, Hiring, Product launch…">
                </div>
                <div class="ws-field">
                    <label>Columns, left to right</label>
                    <ol class="ws-board-stages" data-ws-board-stages></ol>
                    <button type="button" class="ws-btn is-sm is-ghost" data-ws-board-add>+ Add a column</button>
                    <p class="ws-faint" style="margin: 6px 0 0; font-size: 12px;">Pick the column that means done. Moving a task there finishes it and awards its points.</p>
                </div>
                <p class="ws-error" data-ws-board-error hidden></p>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn is-danger" data-ws-board-delete hidden style="margin-right: auto;">Delete board</button>
                <button type="button" class="ws-btn" data-ws-close>Cancel</button>
                <button type="submit" class="ws-btn is-primary">Save board</button>
            </div>
        </form>
    </div>
@endsection

@push('styles')
    <style>
        .ws-sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        .ws-tmodal { width: min(1080px, 100%); max-height: min(860px, calc(100vh - 40px)); display: flex; flex-direction: column; padding: 0; overflow: hidden; }
        .ws-tmodal.is-new { width: min(640px, 100%); }
        .ws-tmodal-top { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px 10px 20px; border-bottom: 1px solid var(--ws-border); }
        .ws-tmodal-crumb { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; color: var(--ws-muted); }
        .ws-tmodal-crumb svg { width: 14px; height: 14px; }
        .ws-tmodal-split { display: grid; grid-template-columns: minmax(0, 1fr) 360px; min-height: 0; flex: 1; }
        .ws-tmodal.is-new .ws-tmodal-split { grid-template-columns: 1fr; }
        .ws-tmodal.is-new .ws-tmodal-side, .ws-tmodal.is-new [data-ws-task-extra] { display: none; }
        .ws-tmodal-main { overflow: auto; padding: 22px 28px 20px; display: flex; flex-direction: column; gap: 18px; }
        .ws-ttitle-input { border: 0; outline: 0; background: none; font-size: 24px; font-weight: 600; letter-spacing: -.01em; color: var(--ws-text, #14202a); padding: 2px 0; width: 100%; }
        .ws-ttitle-input::placeholder { color: #b5bcc6; }
        .ws-tprops { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 28px; }
        .ws-tprop { display: grid; grid-template-columns: 112px minmax(0, 1fr); align-items: center; min-height: 36px; }
        .ws-tprop > label { display: inline-flex; align-items: center; gap: 7px; font-size: 13px; color: var(--ws-muted); }
        .ws-tprop > label svg { width: 15px; height: 15px; opacity: .8; }
        .ws-tprop-wrap { position: relative; }
        .ws-tprop-input { width: 100%; height: 30px; border: 1px solid transparent; border-radius: 6px; background: transparent; padding: 0 8px; font: inherit; font-size: 13px; color: var(--ws-text, #14202a); cursor: pointer; }
        .ws-tprop-input:hover { background: rgba(20, 32, 42, .04); }
        .ws-tprop-input:focus { outline: 0; border-color: var(--ws-accent); background: #fff; }
        select.ws-tprop-input { appearance: none; -webkit-appearance: none; }
        .ws-tprop-input.is-status { width: auto; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #fff; background: #8a94a3; padding: 0 12px; height: 26px; border-radius: 6px; }
        .ws-tprop-input.is-status.is-progress { background: #3b82f6; }
        .ws-tprop-input.is-status.is-done { background: #16a34a; }
        .ws-tblock { display: flex; flex-direction: column; gap: 6px; }
        .ws-tblock-label { font-size: 13px; font-weight: 600; color: var(--ws-text, #14202a); }
        .ws-tdesc { width: 100%; min-height: 84px; border: 1px solid transparent; border-radius: 8px; padding: 8px 10px; margin-left: -10px; font: inherit; font-size: 13.5px; line-height: 1.55; background: transparent; resize: vertical; }
        .ws-tdesc:hover { background: rgba(20, 32, 42, .03); }
        .ws-tdesc:focus { outline: 0; border-color: var(--ws-accent); background: #fff; }
        .ws-tadd-input { border: 0; border-bottom: 1px dashed var(--ws-border); background: none; padding: 6px 2px; font: inherit; font-size: 13px; outline: 0; }
        .ws-tadd-input:focus { border-bottom-color: var(--ws-accent); }
        .ws-tmodal-side { display: flex; flex-direction: column; min-height: 0; border-left: 1px solid var(--ws-border); background: rgba(20, 32, 42, .025); }
        .ws-tside-head { padding: 14px 18px 10px; font-size: 13px; font-weight: 600; border-bottom: 1px solid var(--ws-border); }
        .ws-tfeed { flex: 1; overflow: auto; padding: 12px 18px; display: flex; flex-direction: column; gap: 10px; min-height: 220px; }
        .ws-tfeed-event { display: grid; grid-template-columns: 10px 1fr auto; gap: 8px; align-items: baseline; font-size: 12px; color: var(--ws-muted); }
        .ws-tfeed-event strong { color: var(--ws-text, #14202a); font-weight: 600; }
        .ws-tfeed-dot { width: 6px; height: 6px; border-radius: 50%; background: #c3c9d1; transform: translateY(-1px); }
        .ws-tfeed-when { font-size: 11px; white-space: nowrap; }
        .ws-tfeed-comment { background: #fff; border: 1px solid var(--ws-border); border-radius: 10px; padding: 9px 11px; font-size: 13px; }
        .ws-tfeed-who { display: flex; justify-content: space-between; gap: 8px; font-size: 12px; margin-bottom: 3px; }
        .ws-tfeed-who span { color: var(--ws-muted); font-size: 11px; }
        .ws-tfeed-comment p { margin: 0; line-height: 1.5; }
        .ws-tfeed-empty { margin: auto 0; text-align: center; font-size: 12.5px; color: var(--ws-muted); }
        .ws-tcompose { padding: 10px 14px 12px; border-top: 1px solid var(--ws-border); background: var(--cb-glass, #fff); }
        .ws-tcompose textarea { width: 100%; border: 1px solid var(--ws-border); border-radius: 8px; padding: 8px 10px; font: inherit; font-size: 13px; resize: none; outline: 0; background: #fff; }
        .ws-tcompose textarea:focus { border-color: var(--ws-accent); }
        .ws-tcompose-foot { display: flex; justify-content: space-between; align-items: center; margin-top: 6px; font-size: 11.5px; }
        .ws-tmodal .ws-modal-foot { border-top: 1px solid var(--ws-border); padding: 10px 16px; }
        @media (max-width: 860px) {
            .ws-tmodal-split { grid-template-columns: 1fr; overflow: auto; }
            .ws-tmodal-main { overflow: visible; padding: 18px; }
            .ws-tprops { grid-template-columns: 1fr; }
            .ws-tmodal-side { border-left: 0; border-top: 1px solid var(--ws-border); }
            .ws-tfeed { min-height: 120px; max-height: none; }
        }
        .ws-tstatus { display: inline-flex; align-items: center; height: 22px; max-width: 100%; padding: 0 8px; border: 0; border-radius: 5px; font-size: 10.5px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; color: #fff; background: #8a94a3; cursor: pointer; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ws-tstatus.is-progress { background: #3b82f6; }
        .ws-tstatus.is-done { background: #16a34a; }
        .ws-tstatus:hover { filter: brightness(1.08); }
        .ws-tmenu { position: fixed; z-index: 2000; min-width: 180px; background: #fff; border: 1px solid var(--ws-border); border-radius: 10px; box-shadow: 0 12px 32px rgba(20, 32, 42, .16); padding: 6px; }
        .ws-tmenu-title { padding: 4px 8px 6px; font-size: 11px; color: var(--ws-muted); }
        .ws-tmenu button { display: flex; align-items: center; gap: 8px; width: 100%; border: 0; background: none; padding: 7px 8px; border-radius: 6px; font: inherit; font-size: 13px; text-align: left; cursor: pointer; }
        .ws-tmenu button:hover { background: rgba(20, 32, 42, .05); }
        .ws-tmenu i { width: 9px; height: 9px; border-radius: 3px; background: #8a94a3; }
        .ws-tmenu i.is-progress { background: #3b82f6; }
        .ws-tmenu i.is-done { background: #16a34a; }
        .ws-ttable .ws-trow.is-add { cursor: text; color: var(--ws-muted); }
        .ws-trow.is-add input { grid-column: 2 / -1; border: 0; background: none; outline: 0; font: inherit; font-size: 13px; padding: 0; height: 38px; }
        .ws-trow.is-add .ws-tplus { text-align: center; font-size: 16px; }
        .ws-task-advance.ws-tcheck { padding: 0 !important; min-height: 0 !important; min-width: 0 !important; height: 17px !important; width: 17px !important; flex: none; }
        .ws-ttitle-input:focus, .ws-ttitle-input:focus-visible { outline: none !important; box-shadow: none !important; }
        .ws-tprop-input.is-status { justify-self: start; }
        .ws-tstatus.is-review, .ws-tprop-input.is-status.is-review, .ws-tmenu i.is-review { background: #d97706; }
        .ws-tgroup { display: flex; flex-direction: column; gap: 6px; }
        .ws-tgroup-head { display: inline-flex; align-items: center; gap: 8px; border: 0; background: none; padding: 2px 0; cursor: pointer; align-self: flex-start; font: inherit; }
        .ws-tgroup-caret { display: inline-block; width: 12px; color: var(--ws-muted); transform: rotate(90deg); transition: transform .15s; font-size: 15px; line-height: 1; }
        .ws-tgroup.is-shut .ws-tgroup-caret { transform: none; }
        .ws-tgroup-pill { font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: 3px 8px; border-radius: 5px; background: #eef0f3; color: #475467; }
        .ws-tgroup.is-overdue .ws-tgroup-pill { background: #fdecec; color: #b42318; }
        .ws-tgroup.is-today .ws-tgroup-pill { background: #fff1e6; color: #c2410c; }
        .ws-tgroup.is-tomorrow .ws-tgroup-pill, .ws-tgroup.is-week .ws-tgroup-pill { background: #eaf2ff; color: #1d4ed8; }
        .ws-tgroup-count { font-size: 12px; color: var(--ws-muted); }
        .ws-ttable { background: var(--cb-glass, #fff); border: 1px solid var(--ws-border); border-radius: 12px; overflow: hidden; }
        .ws-ttable .ws-trow { border: 0; border-top: 1px solid var(--ws-border); box-shadow: none !important; }
        .ws-ttable > .ws-trow:first-child { border-top: 0; }
        .ws-task-card.ws-trow, .ws-trow { display: grid; grid-template-columns: 34px minmax(0, 1fr) 130px 160px 90px 60px 80px; align-items: center; min-height: 40px; padding: 0 12px 0 6px; border-top: 1px solid var(--ws-border); font-size: 13px; cursor: pointer; background: transparent; box-shadow: none; border-radius: 0; }
        .ws-trow:first-child { border-top: 0; }
        .ws-ttable .ws-trow:not(.is-head):hover { background: rgba(20, 32, 42, .03); }
        .ws-trow.is-head { min-height: 30px; font-size: 11px; color: var(--ws-muted); cursor: default; text-transform: none; }
        .ws-task-advance.ws-tcheck { width: 17px; height: 17px; min-width: 0; padding: 0; margin: 0 auto; border-radius: 50%; border: 1.5px solid #b8c0cc; background: #fff; cursor: pointer; transition: border-color .15s, background .15s; }
        .ws-task-advance.ws-tcheck:hover { border-color: var(--ws-success, #16a34a); background: #effbf3; }
        .ws-tname { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .ws-ttitle { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ws-text, #14202a); }
        .ws-tmeta { flex: none; font-size: 11px; color: var(--ws-muted); }
        .ws-tmeta.is-ok { color: var(--ws-success, #16a34a); }
        .ws-tclient a { color: var(--ws-text, #14202a); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: block; padding-right: 10px; }
        .ws-tclient a:hover { color: var(--ws-accent); text-decoration: underline; }
        .ws-tdue { color: var(--ws-muted); }
        .ws-trow.is-late .ws-tdue { color: #b42318; font-weight: 500; }
        .ws-tdash { color: #c3c9d1; }
        .ws-tflag { font-size: 12px; font-weight: 500; }
        .ws-tflag.is-urgent { color: #b42318; }
        .ws-tflag.is-high { color: #c2410c; }
        .ws-tmore { width: 100%; border: 0; border-top: 1px solid var(--ws-border); background: none; padding: 9px; font-size: 12.5px; color: var(--ws-muted); cursor: pointer; }
        .ws-tmore:hover { color: var(--ws-accent); }
        .ws-trow.is-leaving { opacity: .35; transition: opacity .2s; }
        @media (max-width: 720px) {
            .ws-task-card.ws-trow, .ws-trow { grid-template-columns: 30px minmax(0, 1fr) auto 52px 30px; gap: 6px; }
            .ws-trow .ws-tclient, .ws-trow .ws-tprio, .ws-trow.is-head span:nth-child(4), .ws-trow.is-head span:nth-child(7) { display: none; }
        }
        .ws-task-extra { display: grid; gap: 14px; border-top: 1px solid var(--ws-border, #eee); padding-top: 12px; }
        .ws-task-extra h3 { font-size: 13px; font-weight: 600; margin: 0 0 6px; }
        .ws-task-check-bar { height: 4px; border-radius: 4px; background: var(--ws-border, #eee); overflow: hidden; margin-bottom: 6px; }
        .ws-task-check-bar i { display: block; height: 100%; width: 0; background: var(--ws-accent, #f97316); transition: width .2s; }
        .ws-task-items ul { list-style: none; margin: 0 0 6px; padding: 0; }
        .ws-task-items li { display: flex; align-items: center; justify-content: space-between; padding: 3px 0; font-size: 13px; }
        .ws-task-items li label { display: flex; gap: 8px; align-items: center; cursor: pointer; flex: 1; }
        .ws-task-items li.is-done span { text-decoration: line-through; opacity: .55; }
        .ws-task-x { border: 0; background: none; color: inherit; opacity: .4; cursor: pointer; font-size: 16px; line-height: 1; }
        .ws-task-x:hover { opacity: .9; }
        .ws-task-inline { display: flex; gap: 6px; align-items: flex-end; }
        .ws-task-inline textarea { flex: 1; }
        .ws-task-comment { font-size: 13px; padding: 6px 0; border-bottom: 1px solid var(--ws-border, #f1f1f1); }
        .ws-task-comment p { margin: 3px 0 0; white-space: normal; }
        .ws-task-thread [data-ws-comment-list] { max-height: 220px; overflow: auto; margin-bottom: 6px; }
        .ws-tasks { padding: 14px 24px 24px; }
        .ws-tasks-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .ws-tasks-toolbar .ws-input.is-sm, .ws-tasks-toolbar .ws-select.is-sm { height: 28px; font-size: 12.5px; }
        .ws-tasks-toolbar .ws-input.is-sm { width: 200px; }
        .ws-task-sync { margin-left: auto; font-size: 12px; }
        .ws-task-filter-pill { display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 4px 0 10px; border-radius: 999px; background: var(--ws-accent-soft); color: var(--ws-accent); font-size: 12.5px; font-weight: 600; }
        .ws-task-filter-pill button { border: 0; background: transparent; color: inherit; font-size: 16px; cursor: pointer; padding: 0 6px; }
        .ws-tasks-layout { display: grid; grid-template-columns: minmax(0, 1fr) 280px; gap: 16px; align-items: start; }
        .ws-task-main { min-width: 0; }
        .ws-task-boards { display: flex; align-items: stretch; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .ws-task-boards button { min-height: 40px; padding: 0 16px; border-radius: 10px; border: 1px solid var(--ws-border); background: #fff; font: inherit; font-size: 14px; font-weight: 600; color: var(--ws-text, #1c2230); cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: var(--ws-shadow); }
        .ws-task-boards button:hover { border-color: var(--ws-border-strong); }
        .ws-task-boards button.is-active { background: var(--ws-text, #1c2230); border-color: transparent; color: #fff; }
        .ws-task-boards .ws-task-board-swatch { width: 10px; height: 10px; border-radius: 3px; flex: none; }
        .ws-task-boards .ws-task-board-count { font-size: 12px; font-weight: 600; padding: 1px 7px; border-radius: 999px; background: var(--ws-surface); color: var(--ws-muted); }
        .ws-task-boards button.is-active .ws-task-board-count { background: rgba(255, 255, 255, .16); color: #fff; }
        .ws-task-boards .is-add { border-style: dashed; box-shadow: none; color: var(--ws-muted); background: transparent; }
        .ws-task-boards .is-edit { margin-left: auto; border: 0; box-shadow: none; background: transparent; color: var(--ws-muted); font-size: 13px; text-decoration: underline; }
        .ws-board-stages { list-style: none; margin: 0 0 8px; padding: 0; display: flex; flex-direction: column; gap: 6px; }
        .ws-board-stages li { display: flex; align-items: center; gap: 8px; }
        .ws-board-stages .ws-input { flex: 1; }
        .ws-board-stages label { display: inline-flex; align-items: center; gap: 4px; font-size: 12.5px; color: var(--ws-muted); white-space: nowrap; }
        .ws-board-stages .ws-board-move { border: 0; background: transparent; cursor: pointer; color: var(--ws-faint); font-size: 14px; padding: 0 2px; }
        .ws-task-board { display: grid; grid-template-columns: repeat(var(--ws-cols, 4), minmax(220px, 1fr)); gap: 12px; overflow-x: auto; padding-bottom: 6px; }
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
        @media (max-width: 720px) { .ws-tasks { padding: 12px; } .ws-task-board { grid-template-columns: repeat(var(--ws-cols, 4), 82vw); scroll-snap-type: x mandatory; } .ws-task-col { scroll-snap-align: start; max-height: none; } }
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

            /* ---------- Boards: General (the four built-in columns) plus the workspace's own ---------- */
            const general = { id: null, name: 'General', stages: order.map((k) => ({ key: k, name: config.statuses[k], done: k === 'done' })) };
            state.pipelines = config.pipelines || [];
            const boards = () => [general].concat(state.pipelines);
            let boardId = localStorage.getItem('ws-task-board') || '';
            const boardOf = (id) => boards().find((b) => String(b.id ?? '') === String(id ?? '')) || general;
            const currentBoard = () => boardOf(boardId);
            const doneKey = (board) => (board.stages.find((st) => st.done) || board.stages[board.stages.length - 1]).key;
            const dotClass = (board, stage, i) => board.id === null ? stage.key : (stage.done ? 'done' : (i === 0 ? 'todo' : 'in_progress'));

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
                state.order = [];
                state.pipelines = data.pipelines || state.pipelines;
                (data.cards || []).forEach((card) => { state.cards[card.id] = card; state.order.push(card.id); });
                renderBoard();
                renderProfile(data.profile);
                renderLeaders(data.leaderboard);
                renderToday();

                if (config.open && state.cards[config.open]) {
                    edit(state.cards[config.open]);
                    config.open = null;
                }
            }

            function renderBoard() {
                const board = currentBoard();
                boardId = board.id === null ? '' : String(board.id);
                const all = (state.order || []).map((id) => state.cards[id]);
                const onBoard = (c, b) => (c.pipeline_id ?? null) === b.id;
                const tabs = root.querySelector('[data-ws-task-boards]');
                const swatches = ['#94a3b8', '#3b82f6', '#f97316', '#8b5cf6', '#10b981', '#ec4899', '#eab308', '#14b8a6'];
                const showing = views.current === 'board';
                // Your own boards first, General (tasks that predate boards) last.
                tabs.innerHTML = state.pipelines.concat([general]).map((b) => {
                    const on = showing && b === board;
                    const color = b.id === null ? swatches[0] : swatches[1 + (state.pipelines.indexOf(b) % (swatches.length - 1))];

                    return '<button type="button" role="tab" data-board="' + (b.id ?? '') + '" class="' + (on ? 'is-active' : '') + '" aria-selected="' + on + '" title="Open the ' + escape(b.name) + ' board">'
                        + '<span class="ws-task-board-swatch" style="background: ' + color + '"></span>' + escape(b.name)
                        + '<span class="ws-task-board-count" title="Open tasks">' + all.filter((c) => onBoard(c, b) && c.status !== 'done').length + '</span></button>';
                }).join('')
                    + (config.canEdit ? '<button type="button" class="is-add" data-board-new>+ New board</button>' + (showing && board.id !== null ? '<button type="button" class="is-edit" data-board-edit>Edit board</button>' : '') : '');
                const el = root.querySelector('[data-ws-task-board]');
                el.style.setProperty('--ws-cols', board.stages.length);
                el.innerHTML = board.stages.map(function (stage, i) {
                    const cards = all.filter((c) => onBoard(c, board) && c.column === stage.key);

                    return '<section class="ws-task-col" data-status="' + escape(stage.key) + '"><header class="ws-task-col-head"><span class="ws-task-col-dot is-' + dotClass(board, stage, i) + '"></span>'
                        + '<span class="ws-task-col-title">' + escape(stage.name) + '</span><span class="ws-task-col-count" data-count>' + cards.length + '</span>'
                        + (config.canEdit && ! stage.done ? '<button type="button" class="ws-btn is-ghost is-sm is-icon" data-ws-task-new="' + escape(stage.key) + '" aria-label="Add a task to ' + escape(stage.name) + '">+</button>' : '')
                        + '</header><div class="ws-task-list" data-list>' + (cards.length ? cards.map(cardHtml).join('') : '<div class="ws-task-empty">' + (stage.done ? 'Finished tasks land here' : 'Nothing here') + '</div>') + '</div></section>';
                }).join('');
            }

            /* ---------- Today view: open tasks grouped by when they're due ---------- */
            const views = { current: localStorage.getItem('ws-task-view') || 'today' };
            function setView(view) {
                views.current = view;
                localStorage.setItem('ws-task-view', view);
                root.querySelectorAll('[data-ws-task-view] [data-view]').forEach((b) => { const on = b.dataset.view === view; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
                root.querySelector('[data-ws-task-today]').hidden = view !== 'today';
                root.querySelector('.ws-tasks-layout').hidden = view === 'today';
                if (state.order) renderBoard();
            }
            function renderToday() {
                const box = root.querySelector('[data-ws-task-today]');
                const refocus = state.refocus; state.refocus = null;
                if (refocus) setTimeout(() => box.querySelector('[data-quick="' + refocus + '"]')?.focus(), 0);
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
                const shut = JSON.parse(localStorage.getItem('ws-task-shut') || '[]');
                box.innerHTML = counts + groups.filter((g) => g.cards.length || (g.key === 'today' && config.canEdit)).map((g) => {
                    const closed = shut.includes(g.key), more = ! closed && g.cards.length > 8 && ! state['all_' + g.key];
                    return '<section class="ws-tgroup is-' + g.key + (closed ? ' is-shut' : '') + '" data-group="' + g.key + '">'
                        + '<button type="button" class="ws-tgroup-head" data-group-toggle aria-expanded="' + ! closed + '"><span class="ws-tgroup-caret" aria-hidden="true">›</span><span class="ws-tgroup-pill">' + g.label + '</span><span class="ws-tgroup-count">' + g.cards.length + '</span></button>'
                        + (closed ? '' : '<div class="ws-ttable"><div class="ws-trow is-head" aria-hidden="true"><span></span><span>Name</span><span>Status</span><span>Client</span><span>Due</span><span>Owner</span><span>Priority</span></div>'
                            + (more ? g.cards.slice(0, 8) : g.cards).map(rowHtml).join('')
                            + (more ? '<button type="button" class="ws-tmore" data-group-more="' + g.key + '">Show ' + (g.cards.length - 8) + ' more</button>' : '')
                            + (config.canEdit && ['today', 'tomorrow', 'none'].includes(g.key) ? '<label class="ws-trow is-add"><span class="ws-tplus">+</span><input data-quick="' + g.key + '" maxlength="255" placeholder="Add task"></label>' : '') + '</div>')
                        + '</section>';
                }).join('');
            }

            function stageTone(board, key) {
                const i = board.stages.findIndex((st) => st.key === key), stage = board.stages[i];
                return ! stage ? '' : (stage.done ? 'is-done' : (i === 0 ? '' : (i === board.stages.length - 2 && board.stages.length > 3 ? 'is-review' : 'is-progress')));
            }
            function statusPill(card) {
                const board = boardOf(card.pipeline_id), stage = board.stages.find((st) => st.key === card.column) || board.stages[0];
                return '<button type="button" class="ws-tstatus ' + stageTone(board, stage.key) + '" data-status-menu="' + card.id + '" title="Change status">' + escape(stage.name) + '</button>';
            }
            let menu = null;
            function closeMenu() { menu?.remove(); menu = null; }
            document.addEventListener('click', (event) => { if (menu && ! menu.contains(event.target) && ! event.target.closest('[data-status-menu]')) closeMenu(); });
            function openStatusMenu(button) {
                closeMenu();
                const card = state.cards[button.dataset.statusMenu];
                if (! card || ! config.canEdit) return;
                const board = boardOf(card.pipeline_id);
                menu = document.createElement('div');
                menu.className = 'ws-tmenu';
                menu.innerHTML = '<div class="ws-tmenu-title">Move to</div>' + board.stages.map((st) => '<button type="button" data-key="' + escape(st.key) + '"><i class="' + stageTone(board, st.key) + '"></i>' + escape(st.name) + (st.key === card.column ? ' ✓' : '') + '</button>').join('');
                document.body.appendChild(menu);
                const r = button.getBoundingClientRect();
                menu.style.top = Math.min(r.bottom + 4, window.innerHeight - menu.offsetHeight - 8) + 'px';
                menu.style.left = Math.min(r.left, window.innerWidth - menu.offsetWidth - 8) + 'px';
                menu.addEventListener('click', (event) => {
                    const pick = event.target.closest('[data-key]');
                    if (! pick) return;
                    closeMenu();
                    if (pick.dataset.key !== card.column) move(card.id, pick.dataset.key, button, board.id);
                });
            }

            function rowHtml(card) {
                const board = boardOf(card.pipeline_id);
                const flag = { urgent: 'Urgent', high: 'High' }[card.priority];
                return '<div class="ws-task-card ws-trow' + (card.overdue ? ' is-late' : '') + '" data-id="' + card.id + '" tabindex="0" role="button">'
                    + (config.canEdit ? '<button type="button" class="ws-task-advance ws-tcheck" data-advance="done" title="Mark done" aria-label="Mark ' + escape(card.title) + ' done"></button>' : '<span></span>')
                    + '<span class="ws-tname"><span class="ws-ttitle">' + escape(card.title) + '</span>'
                    + (card.pipeline_id ? '<span class="ws-tmeta">' + escape(board.name) + '</span>' : '')
                    + (card.checklist ? '<span class="ws-tmeta' + (card.checklist.done === card.checklist.total ? ' is-ok' : '') + '">☑ ' + card.checklist.done + '/' + card.checklist.total + '</span>' : '') + '</span>'
                    + '<span>' + statusPill(card) + '</span>'
                    + '<span class="ws-tclient">' + (card.client ? '<a data-client="' + card.client.id + '" data-name="' + escape(card.client.name) + '" title="Show this client\'s tasks">' + escape(card.client.name) + '</a>' : '') + '</span>'
                    + '<span class="ws-tdue">' + (card.due_label ? escape(card.due_label) : '<span class="ws-tdash">–</span>') + '</span>'
                    + '<span class="ws-towner">' + (card.assignee ? '<span class="ws-avatar is-sm" style="background: ' + escape(card.assignee.color) + '" title="' + escape(card.assignee.name) + '">' + escape(card.assignee.initials) + '</span>' : '<span class="ws-tdash">–</span>') + '</span>'
                    + '<span class="ws-tprio">' + (flag ? '<span class="ws-tflag is-' + card.priority + '">⚑ ' + flag + '</span>' : '') + '</span>'
                    + '</div>';
            }
            root.querySelector('[data-ws-task-today]').addEventListener('keydown', async function (event) {
                const input = event.target.closest('[data-quick]');
                if (! input || event.key !== 'Enter') return;
                event.preventDefault(); event.stopPropagation();
                const title = input.value.trim();
                if (! title) return;
                const day = new Date(); if (input.dataset.quick === 'tomorrow') day.setDate(day.getDate() + 1);
                const due = input.dataset.quick === 'none' ? null : day.getFullYear() + '-' + String(day.getMonth() + 1).padStart(2, '0') + '-' + String(day.getDate()).padStart(2, '0');
                input.disabled = true;
                try {
                    await ws.request('POST', config.urls.store, { title, due, user_id: state.person || config.me, priority: 'normal' });
                    state.refocus = input.dataset.quick;
                    await load(true);
                } catch (error) { ws.toast(error.message, true); input.disabled = false; }
            });
            root.querySelector('[data-ws-task-today]').addEventListener('click', function (event) {
                const pill = event.target.closest('[data-status-menu]');
                if (pill) { event.stopPropagation(); openStatusMenu(pill); return; }
                if (event.target.closest('.ws-trow.is-add')) { event.stopPropagation(); return; }
                const toggle = event.target.closest('[data-group-toggle]');
                const more = event.target.closest('[data-group-more]');
                if (! toggle && ! more) return;
                event.stopPropagation();
                if (more) { state['all_' + more.dataset.groupMore] = true; renderToday(); return; }
                const key = toggle.closest('[data-group]').dataset.group;
                const shut = JSON.parse(localStorage.getItem('ws-task-shut') || '[]');
                localStorage.setItem('ws-task-shut', JSON.stringify(shut.includes(key) ? shut.filter((k) => k !== key) : shut.concat([key])));
                renderToday();
            });
            root.querySelectorAll('[data-ws-task-view] [data-view]').forEach((b) => b.addEventListener('click', () => setView(b.dataset.view)));
            setView(views.current);

            function cardHtml(card, today) {
                const board = boardOf(card.pipeline_id);
                const next = board.stages[board.stages.findIndex((st) => st.key === card.column) + 1];
                const where = today && card.pipeline_id ? '<span class="ws-task-chip">' + escape(board.name) + '</span>' : '';
                const due = card.due_label ? '<span class="ws-task-chip ' + (card.overdue ? 'is-overdue' : (card.due_label === 'Today' ? 'is-today' : '')) + '">' + (card.overdue ? 'Overdue · ' : 'Due ') + escape(card.due_label) + '</span>' : '';
                const client = card.client ? '<span class="ws-task-chip is-client" data-client="' + card.client.id + '" data-name="' + escape(card.client.name) + '" title="Show this client\'s tasks">' + escape(card.client.name) + '</span>' : '';
                const points = card.points_awarded !== null && card.points_awarded !== undefined
                    ? '<span class="ws-task-chip is-earned">+' + card.points_awarded + ' pts</span>'
                    : '<span class="ws-task-chip is-points">' + card.points + ' pts</span>';
                const avatar = card.assignee ? '<span class="ws-avatar is-sm" style="background: ' + escape(card.assignee.color) + '" title="' + escape(card.assignee.name) + '">' + escape(card.assignee.initials) + '</span>' : '<span class="ws-faint">Unassigned</span>';
                const advance = config.canEdit && next ? '<button type="button" class="ws-task-advance" data-advance="' + escape(next.key) + '">' + (next.done ? '✓ Done' : '→ ' + escape(next.name)) + '</button>' : '';

                return '<article class="ws-task-card is-' + card.priority + (card.status === 'done' ? ' is-done' : '') + '" data-id="' + card.id + '" draggable="' + (config.canEdit ? 'true' : 'false') + '" tabindex="0">'
                    + '<div class="ws-task-title"><span class="ws-task-prio is-' + card.priority + '" title="' + escape(config.priorities[card.priority]) + ' priority"></span>' + escape(card.title) + '</div>'
                    + ((client || due || where || card.checklist) ? '<div class="ws-task-row">' + where + client + due + (card.checklist ? '<span class="ws-task-chip' + (card.checklist.done === card.checklist.total ? ' is-earned' : '') + '" title="Checklist">☑ ' + card.checklist.done + '/' + card.checklist.total + '</span>' : '') + '</div>' : '')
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

            async function move(id, column, anchor, pipelineId) {
                const elsewhere = pipelineId !== undefined;
                const pid = elsewhere ? pipelineId : currentBoard().id;
                const list = elsewhere ? null : root.querySelector('.ws-task-col[data-status="' + column + '"] [data-list]');
                const ids = list ? Array.from(list.querySelectorAll('.ws-task-card')).map((node) => Number(node.dataset.id)) : [];
                if (! ids.includes(id)) ids.unshift(id);
                state.busy = true;
                try {
                    const data = await ws.request('PUT', url('move', id), { pipeline_id: pid, column: column, order: ids });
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

                const boardTab = event.target.closest('[data-board]');
                if (boardTab) {
                    boardId = boardTab.dataset.board;
                    localStorage.setItem('ws-task-board', boardId);
                    setView('board');

                    return;
                }
                if (event.target.closest('[data-board-new]')) { openBoardForm(null); return; }
                if (event.target.closest('[data-board-edit]')) { openBoardForm(currentBoard()); return; }
                const add = event.target.closest('[data-ws-task-new]');
                if (add && add.closest('[data-ws-task-board]')) { openForm(null, add.dataset.wsTaskNew); return; }
                if (advance && advance.closest('[data-ws-task-today]')) {
                    event.stopPropagation();
                    const node = advance.closest('.ws-task-card');
                    const task = state.cards[node.dataset.id];
                    const board = boardOf(task && task.pipeline_id);
                    node.classList.add('is-leaving');
                    move(Number(node.dataset.id), doneKey(board), node, board.id);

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
                field('pipeline_id').innerHTML = boards().map((b) => '<option value="' + (b.id ?? '') + '">' + escape(b.name) + '</option>').join('');
                field('pipeline_id').value = card ? String(card.pipeline_id ?? '') : String(currentBoard().id ?? '');
                fillColumns(card ? card.column : status);
                form.querySelector('[data-ws-task-crumb]').textContent = boardOf(field('pipeline_id').value).name + (card ? ' / Task' : ' / New task');
                field('priority').value = card ? card.priority : 'normal';
                field('points').value = card ? card.points : config.defaultPoints.normal;
                form.querySelector('[data-ws-task-meta]').textContent = card && card.points_awarded !== null && card.points_awarded !== undefined ? 'Finished: ' + card.points_awarded + ' points were awarded to ' + (card.assignee ? card.assignee.name : 'the assignee') + '.' : '';
                form.querySelectorAll('input, select, textarea').forEach((node) => { if (! config.canEdit) node.disabled = true; });
                form.querySelector('[data-ws-comment-new]').disabled = false;
                form.classList.toggle('is-new', ! card);
                if (card) loadDetails(card.id);
                ws.openModal('ws-task-modal');
            }

            function edit(card) {
                if (card) openForm(card);
            }

            /* ---------- Checklist and comments ---------- */
            const extra = form;
            const route = (name, id) => config.urls[name].replace('__ID__', id);
            function renderDetails(data) {
                const done = data.items.filter((i) => i.done).length;
                extra.querySelector('[data-ws-check-count]').textContent = data.items.length ? done + ' of ' + data.items.length : '';
                extra.querySelector('[data-ws-check-bar]').style.width = data.items.length ? (100 * done / data.items.length) + '%' : '0';
                extra.querySelector('[data-ws-check-list]').innerHTML = data.items.map((i) => '<li class="' + (i.done ? 'is-done' : '') + '"><label><input type="checkbox" data-item="' + i.id + '"' + (i.done ? ' checked' : '') + (config.canEdit ? '' : ' disabled') + '> <span>' + escape(i.title) + '</span></label>' + (config.canEdit ? '<button type="button" class="ws-task-x" data-item-remove="' + i.id + '" aria-label="Remove item">×</button>' : '') + '</li>').join('');
                const feed = data.feed || [];
                const list = extra.querySelector('[data-ws-comment-list]');
                list.innerHTML = feed.length
                    ? feed.map((f) => f.type === 'comment'
                        ? '<div class="ws-tfeed-comment"><div class="ws-tfeed-who"><strong>' + escape(f.author) + '</strong><span title="' + escape(f.at) + '">' + escape(f.when) + '</span></div><p>' + escape(f.text).replace(/\n/g, '<br>') + '</p></div>'
                        : '<div class="ws-tfeed-event"><span class="ws-tfeed-dot"></span><span><strong>' + escape(f.author) + '</strong> ' + escape(f.text) + '</span><span class="ws-tfeed-when" title="' + escape(f.at) + '">' + escape(f.when) + '</span></div>').join('')
                    : '<p class="ws-tfeed-empty">No activity yet. Changes and comments show up here.</p>';
                list.scrollTop = list.scrollHeight;
            }
            async function loadDetails(id) {
                renderDetails({ items: [], comments: [] });
                try { renderDetails(await ws.request('GET', route('details', id))); } catch (error) { ws.toast(error.message, true); }
            }
            async function detailCall(method, url, body) {
                try { renderDetails(await ws.request(method, url, body)); load(false); } catch (error) { ws.toast(error.message, true); }
            }
            const checkNew = extra.querySelector('[data-ws-check-new]');
            if (checkNew) checkNew.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                const title = checkNew.value.trim();
                if (title && editing) { checkNew.value = ''; detailCall('POST', route('items', editing.id), { title }); }
            });
            extra.addEventListener('change', (event) => {
                const box = event.target.closest('[data-item]');
                if (box) detailCall('PUT', route('item', box.dataset.item), { done: box.checked });
            });
            extra.addEventListener('click', (event) => {
                const remove = event.target.closest('[data-item-remove]');
                if (remove) detailCall('PUT', route('item', remove.dataset.itemRemove), { delete: true });
                if (event.target.closest('[data-ws-comment-send]')) {
                    const box = extra.querySelector('[data-ws-comment-new]');
                    const text = box.value.trim();
                    if (text && editing) { box.value = ''; detailCall('POST', route('comments', editing.id), { body: text }); }
                }
            });

            function fillColumns(selected) {
                const board = boardOf(field('pipeline_id').value);
                field('status').innerHTML = board.stages.map((st) => '<option value="' + escape(st.key) + '">' + escape(st.name) + '</option>').join('');
                field('status').value = board.stages.some((st) => st.key === selected) ? selected : board.stages[0].key;
                toneStatus();
            }
            function toneStatus() {
                const select = field('status'), tone = stageTone(boardOf(field('pipeline_id').value), select.value);
                select.classList.remove('is-progress', 'is-done', 'is-review');
                if (tone) select.classList.add(tone);
            }
            field('status').addEventListener('change', toneStatus);
            field('pipeline_id').addEventListener('change', () => { fillColumns(editing && String(editing.pipeline_id ?? '') === field('pipeline_id').value ? editing.column : null); });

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
                    pipeline_id: field('pipeline_id').value || null,
                };
                const board = boardOf(body.pipeline_id);
                const chosen = board.stages.find((st) => st.key === field('status').value) || board.stages[0];
                if (! editing && board.id === null) body.status = chosen.done ? 'todo' : chosen.key;
                if (! editing && board.id !== null) body.stage = chosen.key;
                const button = form.querySelector('[type=submit]');
                button.disabled = true;
                try {
                    const data = editing ? await ws.request('PUT', url('update', editing.id), body) : await ws.request('POST', config.urls.store, body);
                    ws.closeModals();
                    ws.toast(data.message);
                    if (editing && String(editing.pipeline_id ?? '') === String(board.id ?? '') && chosen.key !== editing.column) {
                        await ws.request('PUT', url('move', editing.id), { pipeline_id: board.id, column: chosen.key }).then((result) => result.earned && burst(result.earned));
                    }
                    if (! editing && chosen.done && data.id) {
                        await ws.request('PUT', url('move', data.id), { pipeline_id: board.id, column: chosen.key }).then((result) => result.earned && burst(result.earned));
                    }
                    if (! editing && board.id !== currentBoard().id) {
                        boardId = board.id === null ? '' : String(board.id);
                        localStorage.setItem('ws-task-board', boardId);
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

            /* ---------- Create / edit / delete a board ---------- */
            const boardForm = document.querySelector('[data-ws-board-form]');
            const stageList = boardForm.querySelector('[data-ws-board-stages]');
            let editingBoard = null;
            const stageRow = (stage) => '<li><button type="button" class="ws-board-move" data-up title="Move left" aria-label="Move left">↑</button>'
                + '<input class="ws-input" value="' + escape(stage.name || '') + '" data-key="' + escape(stage.key || '') + '" maxlength="40" placeholder="Column name" aria-label="Column name">'
                + '<label><input type="radio" name="done"' + (stage.done ? ' checked' : '') + '> Done</label>'
                + '<button type="button" class="ws-btn is-ghost is-sm is-icon" data-remove aria-label="Remove column">&times;</button></li>';
            function boardError(message) { const el = boardForm.querySelector('[data-ws-board-error]'); el.textContent = message || ''; el.hidden = ! message; }
            function openBoardForm(board) {
                editingBoard = board;
                boardForm.reset();
                boardError('');
                boardForm.querySelector('[data-ws-board-title]').textContent = board ? 'Edit ' + board.name : 'New board';
                boardForm.elements.name.value = board ? board.name : '';
                stageList.innerHTML = (board ? board.stages : [{ name: 'To do' }, { name: 'In progress' }, { name: 'Done', done: true }]).map(stageRow).join('');
                boardForm.querySelector('[data-ws-board-delete]').hidden = ! board;
                ws.openModal('ws-board-modal');
            }
            boardForm.querySelector('[data-ws-board-add]').addEventListener('click', function () {
                // New columns go before the finish line when it is last, so Done stays at the end.
                const last = stageList.lastElementChild;
                const before = last && last.querySelector('[type=radio]').checked;
                if (before) last.insertAdjacentHTML('beforebegin', stageRow({ name: '' })); else stageList.insertAdjacentHTML('beforeend', stageRow({ name: '' }));
                (before ? last.previousElementSibling : stageList.lastElementChild).querySelector('.ws-input').focus();
            });
            stageList.addEventListener('click', function (event) {
                const li = event.target.closest('li');
                if (event.target.closest('[data-remove]') && stageList.children.length > 2) li.remove();
                if (event.target.closest('[data-up]') && li.previousElementSibling) stageList.insertBefore(li, li.previousElementSibling);
            });
            boardForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const name = boardForm.elements.name.value.trim();
                const stages = Array.from(stageList.children).map((li) => ({ key: li.querySelector('.ws-input').dataset.key || null, name: li.querySelector('.ws-input').value.trim(), done: li.querySelector('[type=radio]').checked }));
                if (! name) { boardError('Give the board a name.'); return; }
                if (stages.some((st) => ! st.name)) { boardError('Give every column a name, or remove the empty one.'); return; }
                const button = boardForm.querySelector('[type=submit]');
                button.disabled = true;
                try {
                    const data = editingBoard
                        ? await ws.request('PUT', config.urls.pipelineUpdate.replace('__ID__', editingBoard.id), { name, stages })
                        : await ws.request('POST', config.urls.pipelineStore, { name, stages });
                    ws.closeModals();
                    ws.toast(data.message);
                    boardId = String(data.pipeline.id);
                    localStorage.setItem('ws-task-board', boardId);
                    load(true);
                } catch (error) {
                    boardError(error.message);
                } finally {
                    button.disabled = false;
                }
            });
            boardForm.querySelector('[data-ws-board-delete]').addEventListener('click', async function () {
                if (! editingBoard || ! window.confirm('Delete the ' + editingBoard.name + ' board? Its tasks move to General; nothing is deleted.')) return;
                try {
                    const data = await ws.request('DELETE', config.urls.pipelineDelete.replace('__ID__', editingBoard.id));
                    ws.closeModals();
                    ws.toast(data.message);
                    boardId = '';
                    localStorage.setItem('ws-task-board', '');
                    load(true);
                } catch (error) {
                    boardError(error.message);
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
