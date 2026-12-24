@extends('workspace::settings._layout')

@section('title', 'Google Drive')

@section('settings')
    <header>
        <div>
            <h1>Google Drive</h1>
            <p>Turn lists in your Drive into leads and contacts. Pick a Google Sheet, a CSV or Excel file, a table in a Google Doc, or a whole folder. New rows come in on their own, changed rows update, and nobody is added twice.</p>
        </div>
    </header>

    @if (session('success'))<p class="ws-flash" role="status">{{ session('success') }}</p>@endif
    @if (session('error'))<p class="ws-flash is-error" role="alert">{{ session('error') }}</p>@endif

    <div id="ws-drive" data-browse="{{ route('admin.workspace.drive.browse') }}" data-preview="{{ route('admin.workspace.drive.preview') }}" data-store="{{ route('admin.workspace.drive.store') }}" data-status="{{ route('admin.workspace.drive.status') }}" data-base="{{ url(request()->path()) }}">

    <section class="ws-section">
        <header>1 · Connect Google Drive</header>
        <div class="ws-section-body">
                @foreach ($accounts as $account)
                    <div class="ws-drive-account">
                        <span class="ws-drive-dot" aria-hidden="true"></span>
                        <strong>{{ $account->address }}</strong>
                        <span class="ws-muted">connected {{ $account->created_at?->diffForHumans() }}</span>
                        <button type="button" class="ws-btn is-ghost is-sm" data-drive-disconnect="{{ route('admin.workspace.drive.disconnect', $account->id) }}" data-name="{{ $account->address }}">Disconnect</button>
                    </div>
                @endforeach
            @if (! $configured)
                <p class="ws-muted">Google sign-in isn't set up for this CRM yet. An admin adds the Google client ID and secret under <a href="{{ route('admin.workspace.mailboxes.index') }}">Email &amp; calling</a>, then you can connect here.</p>
            @else
                <p class="ws-muted">The CRM only reads your Drive. It never changes, moves or deletes your files, and it only opens the lists you pick below.</p>
                <a class="ws-btn {{ $accounts->isEmpty() ? 'is-primary' : 'is-sm' }}" href="{{ route('admin.workspace.mailboxes.connect', ['google', 'drive' => 1]) }}">{{ $accounts->isEmpty() ? 'Connect Google Drive' : 'Connect another Google account' }}</a>
            @endif
        </div>
    </section>

    @if ($accounts->isNotEmpty())
        <section class="ws-section">
            <header>2 · Pick a list to sync</header>
            <div class="ws-section-body">
                <div class="ws-drive-bar">
                    @if ($accounts->count() > 1)
                        <select class="ws-select" data-drive-account aria-label="Google account">
                            @foreach ($accounts as $account)<option value="{{ $account->id }}">{{ $account->address }}</option>@endforeach
                        </select>
                    @else
                        <input type="hidden" data-drive-account value="{{ $accounts->first()->id }}">
                    @endif
                    <nav class="ws-drive-places" data-drive-places aria-label="Places">
                        <button type="button" class="is-active" data-where="root">My Drive</button>
                        <button type="button" data-where="shared">Shared with me</button>
                    </nav>
                    <form data-drive-search class="ws-drive-search"><input class="ws-input" type="search" name="q" placeholder="Search your Drive" aria-label="Search your Drive"><button class="ws-btn is-sm">Search</button></form>
                </div>
                <p class="ws-drive-crumbs" data-drive-crumbs></p>
                <ul class="ws-drive-files" data-drive-files aria-live="polite"><li class="ws-muted">Loading your Drive…</li></ul>
                <button type="button" class="ws-btn is-sm is-ghost" data-drive-more hidden>Show more</button>

                <div class="ws-drive-setup" data-drive-setup hidden>
                    <h3 data-drive-title></h3>
                    <p class="ws-muted" data-drive-summary></p>
                    <label class="ws-drive-tab" data-drive-tabwrap hidden>Tab <select class="ws-select" data-drive-tab></select></label>
                    <div class="ws-drive-map" data-drive-map></div>
                    <div class="ws-drive-options">
                        <label>New leads go to
                            <select class="ws-select" data-drive-owner>
                                @foreach ($users as $user)<option value="{{ $user->id }}" @selected($user->id === auth()->guard('user')->id())>{{ $user->name }}</option>@endforeach
                            </select>
                        </label>
                        <label>Check for changes
                            <select class="ws-select" data-drive-interval>
                                @foreach ($intervals as $minutes => $label)<option value="{{ $minutes }}" @selected($minutes === 60)>{{ $label }}</option>@endforeach
                            </select>
                        </label>
                        <label>Also add a deal to
                            <select class="ws-select" data-drive-pipeline>
                                <option value="">No pipeline (leads only)</option>
                                @foreach ($pipelines as $pipeline)<option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>@endforeach
                            </select>
                        </label>
                        <label data-drive-stagewrap hidden>Stage <select class="ws-select" data-drive-stage></select></label>
                        <label class="ws-check"><input type="checkbox" data-drive-keep checked> Save other columns as a note on the lead</label>
                    </div>
                    <p class="ws-flash is-error" data-drive-error hidden role="alert"></p>
                    <div class="ws-drive-actions">
                        <button type="button" class="ws-btn is-primary" data-drive-save>Start syncing</button>
                        <button type="button" class="ws-btn is-ghost" data-drive-cancel>Cancel</button>
                    </div>
                </div>
                <p class="ws-muted ws-drive-hint">Works with Google Sheets, CSV, Excel (.xlsx) and tables in Google Docs. The first row should be the column names. A row needs an email, phone or company so the CRM can tell people apart.</p>
            </div>
        </section>
    @endif

    <section class="ws-section">
        <header>{{ $accounts->isNotEmpty() ? '3 · ' : '' }}Lists syncing into the CRM</header>
        <div class="ws-section-body">
            @if ($sources->isEmpty())
                <p class="ws-muted">No lists yet. Once you pick one, it shows here with what came in on each sync.</p>
            @else
                <table class="ws-table ws-drive-sources">
                    <thead><tr><th>List</th><th>Leads go to</th><th>Checks</th><th>Last sync</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($sources as $source)
                        @php
                            $d = $source->data ?? [];
                            $last = $d['last_run'] ?? null;
                            $owner = $users->firstWhere('id', $source->user_id);
                        @endphp
                        <tr data-source="{{ $source->id }}">
                            <td>
                                <strong>@if (! empty($d['link']))<a href="{{ $d['link'] }}" target="_blank" rel="noopener">{{ $source->title }}</a>@else{{ $source->title }}@endif</strong>
                                <span class="ws-muted">{{ ($d['type'] ?? 'file') === 'folder' ? 'Folder: every list inside, including new ones' : (\Webkul\Workspace\Platform\GoogleDrive::LISTS[$d['mime'] ?? ''] ?? 'List') }}</span>
                                @if (! empty($d['pipeline_id']))<span class="ws-muted">Deals in {{ $pipelines->firstWhere('id', $d['pipeline_id'])?->name }}</span>@endif
                            </td>
                            <td>{{ $owner?->name ?? 'Nobody' }}</td>
                            <td>
                                <select class="ws-select is-sm" data-source-interval="{{ route('admin.workspace.drive.update', $source->id) }}" aria-label="How often">
                                    @foreach ($intervals as $minutes => $label)<option value="{{ $minutes }}" @selected((int) ($d['interval'] ?? 60) === $minutes)>{{ $label }}</option>@endforeach
                                </select>
                            </td>
                            <td data-source-state>
                                @if (! empty($d['syncing']))
                                    <span class="ws-drive-pill is-busy">Syncing…</span>
                                @elseif ($source->status === 'paused')
                                    <span class="ws-drive-pill">Paused</span>
                                @elseif ($source->status === 'error')
                                    <span class="ws-drive-pill is-error">Needs attention</span><small>{{ $d['last_error'] ?? '' }}</small>
                                @elseif ($last)
                                    <span>{{ \Carbon\Carbon::parse($d['last_synced_at'])->diffForHumans() }}</span>
                                    <small class="ws-muted">{{ $last['created'] }} new · {{ $last['updated'] }} updated · {{ $last['unchanged'] }} unchanged @if ($last['teammate'] ?? 0)· {{ $last['teammate'] }} already a teammate's @endif @if ($last['skipped'] ?? 0)· {{ $last['skipped'] }} skipped (no email, phone or company) @endif</small>
                                    @foreach ($last['notes'] ?? [] as $note)<small class="ws-muted">{{ $note }}</small>@endforeach
                                @else
                                    <span class="ws-muted">Waiting for the first sync</span>
                                @endif
                                @if (! empty($d['totals']))<small class="ws-muted">So far: {{ $d['totals']['created'] ?? 0 }} leads added, {{ $d['totals']['updated'] ?? 0 }} updates</small>@endif
                            </td>
                            <td class="ws-drive-row-actions">
                                <button type="button" class="ws-btn is-sm" data-source-sync="{{ route('admin.workspace.drive.sync', $source->id) }}">Sync now</button>
                                <button type="button" class="ws-btn is-sm is-ghost" data-source-pause="{{ route('admin.workspace.drive.update', $source->id) }}" data-paused="{{ $source->status === 'paused' ? 1 : 0 }}">{{ $source->status === 'paused' ? 'Resume' : 'Pause' }}</button>
                                @if (($d['type'] ?? 'file') === 'file')
                                    <button type="button" class="ws-btn is-sm is-ghost" data-source-columns data-account="{{ $d['connection_id'] ?? '' }}" data-file="{{ $d['file_id'] ?? '' }}" data-tab="{{ $d['tab'] ?? '' }}" data-update="{{ route('admin.workspace.drive.update', $source->id) }}" data-mapping='@json((object) ($d['mapping'] ?? []))' @disabled($accounts->isEmpty())>Columns</button>
                                @endif
                                <button type="button" class="ws-btn is-sm is-ghost" data-source-delete="{{ route('admin.workspace.drive.delete', $source->id) }}" data-name="{{ $source->title }}">Stop syncing</button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="ws-muted">Stopping a list never removes the leads and contacts it brought in. Contacts a teammate already owns are left as they are.</p>
            @endif
        </div>
    </section>
    </div>

    <script>
        (function () {
            const root = document.getElementById('ws-drive');
            if (! root) return;
            const $ = (s, el = root) => el.querySelector(s);
            const $$ = (s, el = root) => Array.from(el.querySelectorAll(s));
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const fields = @json($fields);
            const stages = @json($stages);
            const call = async (url, method = 'GET', body = null) => {
                const res = await fetch(url, { method, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : null });
                const json = await res.json().catch(() => ({}));
                if (! res.ok) throw new Error(json.message && ! json.errors ? json.message : Object.values(json.errors || {}).flat()[0] || json.message || 'Something went wrong. Try again.');
                return json;
            };
            const account = () => $('[data-drive-account]')?.value;
            const query = (params) => new URLSearchParams(Object.fromEntries(Object.entries(params).filter(([, v]) => v !== null && v !== undefined && v !== ''))).toString();

            // ---- File browser ----
            const list = $('[data-drive-files]');
            let trail = [{ where: 'root', name: 'My Drive' }];
            let next = null;
            let current = { where: 'root', q: null };
            const icon = (f) => f.kind === 'folder' ? '📁' : (f.mime.includes('spreadsheet') ? '📗' : (f.mime.includes('document') ? '📄' : '📑'));
            const crumbs = () => { const el = $('[data-drive-crumbs]'); if (el) el.innerHTML = current.q ? 'Results for “' + esc(current.q) + '”' : trail.map((t, i) => i === trail.length - 1 ? '<strong>' + esc(t.name) + '</strong>' : '<button type="button" data-crumb="' + i + '">' + esc(t.name) + '</button>').join(' › '); };
            const row = (f) => '<li class="is-' + f.kind + '"><span class="ws-drive-icon" aria-hidden="true">' + icon(f) + '</span><span class="ws-drive-name">' + (f.kind === 'folder' ? '<button type="button" data-open="' + esc(f.id) + '" data-name="' + esc(f.name) + '">' + esc(f.name) + '</button>' : esc(f.name)) + '<small>' + esc(f.type) + (f.modified ? ' · edited ' + esc(new Date(f.modified).toLocaleDateString()) : '') + (f.owner ? ' · ' + esc(f.owner) : '') + '</small></span>'
                + (f.kind === 'folder' ? '<button type="button" class="ws-btn is-sm is-ghost" data-pick="' + esc(f.id) + '">Sync whole folder</button>' : '<button type="button" class="ws-btn is-sm" data-pick="' + esc(f.id) + '">Use this list</button>') + '</li>';
            const load = async (append = false) => {
                if (! list) return;
                if (! append) list.innerHTML = '<li class="ws-muted">Loading…</li>';
                try {
                    const data = await call(root.dataset.browse + '?' + query({ account: account(), where: current.where, q: current.q, page: append ? next : null }));
                    next = data.next || null;
                    $('[data-drive-more]').hidden = ! next;
                    if (data.drives && data.drives.length) {
                        const places = $('[data-drive-places]');
                        $$('[data-drive-shared]', places).forEach((b) => b.remove());
                        data.drives.forEach((d) => places.insertAdjacentHTML('beforeend', '<button type="button" data-drive-shared data-where="' + esc(d.id) + '">' + esc(d.name) + '</button>'));
                    }
                    const html = data.files.map(row).join('');
                    if (append) list.insertAdjacentHTML('beforeend', html); else list.innerHTML = html || '<li class="ws-muted">' + (current.q ? 'Nothing matches that name.' : 'No folders, sheets or CSV files here.') + '</li>';
                } catch (e) { list.innerHTML = '<li class="ws-flash is-error">' + esc(e.message) + '</li>'; }
                crumbs();
            };
            if (list) {
                load();
                $('[data-drive-more]').addEventListener('click', () => load(true));
                $('[data-drive-account]')?.addEventListener('change', () => { trail = [{ where: 'root', name: 'My Drive' }]; current = { where: 'root', q: null }; load(); });
                $('[data-drive-places]').addEventListener('click', (e) => {
                    const b = e.target.closest('button[data-where]'); if (! b) return;
                    $$('[data-drive-places] button').forEach((x) => x.classList.toggle('is-active', x === b));
                    trail = [{ where: b.dataset.where, name: b.textContent }]; current = { where: b.dataset.where, q: null }; load();
                });
                $('[data-drive-search]').addEventListener('submit', (e) => { e.preventDefault(); const q = new FormData(e.target).get('q').trim(); current = q ? { where: current.where, q } : { where: trail[trail.length - 1].where, q: null }; load(); });
                $('[data-drive-crumbs]').addEventListener('click', (e) => { const b = e.target.closest('[data-crumb]'); if (! b) return; trail = trail.slice(0, +b.dataset.crumb + 1); current = { where: trail[trail.length - 1].where, q: null }; load(); });
                list.addEventListener('click', (e) => {
                    const open = e.target.closest('[data-open]');
                    if (open) { trail.push({ where: open.dataset.open, name: open.dataset.name }); current = { where: open.dataset.open, q: null }; load(); return; }
                    const pick = e.target.closest('[data-pick]');
                    if (pick) setup({ file: pick.dataset.pick, account: account() });
                });
            }

            // ---- Set up a list: preview, column mapping and options ----
            const panel = $('[data-drive-setup]');
            let picked = null;
            const pipelineSelect = $('[data-drive-pipeline]');
            const fillStages = () => {
                const wrap = $('[data-drive-stagewrap]'); const sel = $('[data-drive-stage]');
                const own = stages.filter((s) => String(s.lead_pipeline_id) === pipelineSelect.value);
                wrap.hidden = ! own.length; sel.innerHTML = own.map((s) => '<option value="' + s.id + '">' + esc(s.name) + '</option>').join('');
            };
            pipelineSelect?.addEventListener('change', fillStages);
            const showError = (msg) => { const el = $('[data-drive-error]'); el.textContent = msg || ''; el.hidden = ! msg; };
            const mapTable = (data, mapping) => {
                const options = (i) => '<option value="">Skip</option>' + Object.entries(fields).map(([k, label]) => '<option value="' + k + '"' + (mapping[String(i)] === k ? ' selected' : '') + '>' + esc(label) + '</option>').join('');
                return '<table class="ws-table"><thead><tr><th>Column in your list</th><th>Example</th><th>Goes into</th></tr></thead><tbody>'
                    + data.header.map((h, i) => '<tr><td><strong>' + esc(h || ('Column ' + (i + 1))) + '</strong></td><td class="ws-muted">' + esc(data.sample.map((r) => r[i]).filter(Boolean).slice(0, 2).join(' · ')) + '</td><td><select class="ws-select is-sm" data-map="' + i + '">' + options(i) + '</select></td></tr>').join('')
                    + '</tbody></table>';
            };
            async function setup({ file, account: acc, tab = null, mapping = null, update = null }) {
                if (! panel) return;
                picked = { file, account: acc, tab, update, type: 'file' };
                panel.hidden = false; showError('');
                $('[data-drive-title]').textContent = 'Reading the list…';
                $('[data-drive-summary]').textContent = ''; $('[data-drive-map]').innerHTML = '';
                $('[data-drive-save]').disabled = true;
                $$('.ws-drive-options label', panel).forEach((l) => l.hidden = !! update);
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                try {
                    const data = await call(root.dataset.preview + '?' + query({ account: acc, file, tab }));
                    $('[data-drive-title]').textContent = data.file.name;
                    if (data.files) {
                        picked.type = 'folder';
                        $('[data-drive-summary]').textContent = data.files.length + ' ' + (data.files.length === 1 ? 'list' : 'lists') + ' in this folder right now. Each one syncs, and so does any list added to the folder later. Columns are matched by their names (Email, Phone, Company…).';
                        $('[data-drive-map]').innerHTML = '<ul class="ws-drive-folderlist">' + data.files.map((f) => '<li>' + esc(f.name) + ' <small class="ws-muted">' + esc(f.type) + '</small></li>').join('') + '</ul>';
                        $('[data-drive-tabwrap]').hidden = true;
                    } else {
                        picked.tab = data.tab;
                        const wrap = $('[data-drive-tabwrap]'); const sel = $('[data-drive-tab]');
                        wrap.hidden = (data.tabs || []).length < 2;
                        sel.innerHTML = (data.tabs || []).map((t) => '<option' + (t === data.tab ? ' selected' : '') + '>' + esc(t) + '</option>').join('');
                        sel.onchange = () => setup({ file, account: acc, tab: sel.value, update });
                        $('[data-drive-summary]').textContent = data.count + ' ' + (data.count === 1 ? 'row' : 'rows') + ' found. Check where each column goes; we guessed from the column names.';
                        $('[data-drive-map]').innerHTML = data.header.length ? mapTable(data, mapping || data.mapping || {}) : '<p class="ws-muted">This list is empty.</p>';
                    }
                    $('[data-drive-save]').textContent = update ? 'Save columns and re-read the list' : 'Start syncing';
                    $('[data-drive-save]').disabled = false;
                } catch (e) { $('[data-drive-title]').textContent = 'Could not read this file'; showError(e.message); }
            }
            $('[data-drive-cancel]')?.addEventListener('click', () => { panel.hidden = true; picked = null; });
            $('[data-drive-save]')?.addEventListener('click', async (e) => {
                if (! picked) return;
                const mapping = {}; $$('[data-map]', panel).forEach((s) => { if (s.value) mapping[s.dataset.map] = s.value; });
                e.target.disabled = true; showError('');
                try {
                    if (picked.update) {
                        await call(picked.update, 'PUT', { mapping });
                        await call(picked.update.replace(/\/sources\/(\d+)$/, '/sources/$1/sync'), 'POST');
                    } else {
                        await call(root.dataset.store, 'POST', {
                            account: picked.account, file: picked.file, tab: picked.type === 'file' ? picked.tab : null, mapping: picked.type === 'file' ? mapping : null,
                            owner_id: $('[data-drive-owner]').value, interval: $('[data-drive-interval]').value,
                            pipeline_id: pipelineSelect.value || null, stage_id: pipelineSelect.value ? $('[data-drive-stage]').value : null, keep_other: $('[data-drive-keep]').checked,
                        });
                    }
                    location.reload();
                } catch (err) { showError(err.message); e.target.disabled = false; }
            });

            // ---- Lists already syncing ----
            root.addEventListener('click', async (e) => {
                const b = e.target.closest('[data-source-sync],[data-source-pause],[data-source-delete],[data-drive-disconnect],[data-source-columns]');
                if (! b) return;
                try {
                    if (b.matches('[data-source-columns]')) { setup({ file: b.dataset.file, account: b.dataset.account, tab: b.dataset.tab || null, mapping: JSON.parse(b.dataset.mapping || '{}'), update: b.dataset.update }); return; }
                    if (b.matches('[data-source-delete]') && ! confirm('Stop syncing ' + b.dataset.name + '? The leads and contacts it brought in stay in the CRM.')) return;
                    if (b.matches('[data-drive-disconnect]') && ! confirm('Disconnect ' + b.dataset.name + '? Its lists pause; imported leads stay.')) return;
                    b.disabled = true;
                    if (b.matches('[data-source-sync]')) await call(b.dataset.sourceSync, 'POST');
                    else if (b.matches('[data-source-pause]')) await call(b.dataset.sourcePause, 'PUT', { paused: b.dataset.paused !== '1' });
                    else if (b.matches('[data-source-delete]')) await call(b.dataset.sourceDelete, 'DELETE');
                    else await call(b.dataset.driveDisconnect, 'DELETE');
                    location.reload();
                } catch (err) { alert(err.message); b.disabled = false; }
            });
            $$('[data-source-interval]').forEach((s) => s.addEventListener('change', () => call(s.dataset.sourceInterval, 'PUT', { interval: s.value }).catch((err) => alert(err.message))));

            // While a list syncs, check back and refresh once it is done.
            if ($$('.ws-drive-pill.is-busy').length) {
                const poll = setInterval(async () => {
                    try {
                        const rows = await call(root.dataset.status);
                        if (! rows.some((r) => r.syncing)) { clearInterval(poll); location.reload(); }
                    } catch (e) { clearInterval(poll); }
                }, 4000);
            }
        })();
    </script>
@endsection
