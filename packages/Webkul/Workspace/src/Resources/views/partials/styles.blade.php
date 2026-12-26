<style>
:root {
    --ws-chrome: #151a24;
    --ws-chrome-2: #1d2330;
    --ws-chrome-3: #262e3e;
    --ws-chrome-text: #c9d1de;
    --ws-chrome-muted: #7d889c;
    --ws-bg: #ffffff;
    --ws-surface: #f7f8fa;
    --ws-border: #e6e8ec;
    --ws-border-strong: #d5d9e0;
    --ws-text: #1c2230;
    --ws-muted: #6b7385;
    --ws-faint: #9aa1b0;
    --ws-link: #bd4725;
    --ws-accent: #d2522b;
    --ws-accent-hover: #b84320;
    --ws-accent-soft: #fff2ec;
    --ws-danger: #e5484d;
    --ws-warn: #f5a524;
    --ws-success: #16a34a;
    --ws-highlight: #fff6f0;
    --ws-radius: 10px;
    --ws-shadow: 0 1px 2px rgba(16, 24, 40, .06), 0 1px 3px rgba(16, 24, 40, .08);
    --ws-shadow-lg: 0 12px 32px rgba(16, 24, 40, .18), 0 2px 6px rgba(16, 24, 40, .08);
}

*, *::before, *::after { box-sizing: border-box; }
html, body { height: 100%; }
body.ws {
    margin: 0;
    font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    font-size: 13.5px;
    line-height: 1.45;
    color: var(--ws-text);
    background: var(--ws-chrome);
    -webkit-font-smoothing: antialiased;
}
a { color: inherit; text-decoration: none; }
button { font: inherit; color: inherit; cursor: pointer; }
input, select, textarea { font: inherit; color: inherit; }
.ws-icon { flex-shrink: 0; vertical-align: middle; }
[hidden] { display: none !important; }

/* ---------- Shell ---------- */
.ws-shell { display: flex; height: 100vh; overflow: hidden; }
.ws-sidebar {
    width: 232px; flex-shrink: 0; display: flex; flex-direction: column;
    background: var(--ws-chrome); color: var(--ws-chrome-text);
    padding: 12px 10px; overflow-y: auto; transition: width .2s ease;
}
.ws-collapsed .ws-sidebar { width: 64px; }
.ws-collapsed .ws-sidebar .ws-hide-collapsed { display: none !important; }
.ws-org {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 6px 8px 14px; font-weight: 600; color: #fff;
}
.ws-org-name { display: flex; align-items: center; gap: 8px; min-width: 0; }
.ws-org-name span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ws-chrome-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 28px; height: 28px; border-radius: 6px; border: 0;
    background: transparent; color: var(--ws-chrome-muted);
}
.ws-chrome-btn:hover { background: var(--ws-chrome-3); color: #fff; }

.ws-nav { display: flex; flex-direction: column; gap: 1px; }
.ws-nav + .ws-nav { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--ws-chrome-3); }
.ws-nav-item {
    display: flex; align-items: center; gap: 10px; height: 32px;
    padding: 0 10px; border-radius: 7px; color: var(--ws-chrome-text);
    font-weight: 500; position: relative; white-space: nowrap;
}
.ws-nav-item:hover { background: var(--ws-chrome-2); color: #fff; }
.ws-nav-item.is-active { background: var(--ws-chrome-3); color: #fff; }
.ws-nav-item .ws-icon { color: var(--ws-chrome-muted); }
.ws-nav-item.is-active .ws-icon, .ws-nav-item:hover .ws-icon { color: #fff; }
.ws-nav-badge {
    margin-left: auto; min-width: 22px; height: 18px; padding: 0 6px; border-radius: 9px;
    background: var(--ws-accent); color: #fff; font-size: 11px; font-weight: 600;
    display: inline-flex; align-items: center; justify-content: center;
}
.ws-nav-add { margin-left: auto; color: var(--ws-chrome-muted); display: inline-flex; border-radius: 50%; }
.ws-nav-add:hover { color: #fff; }
.ws-subnav { display: flex; flex-direction: column; margin: 2px 0 6px 20px; padding-left: 10px; border-left: 1px solid var(--ws-chrome-3); }
.ws-subnav a { padding: 5px 10px; border-radius: 6px; color: var(--ws-chrome-muted); font-weight: 500; }
.ws-subnav a:hover { color: #fff; }
.ws-subnav a.is-active { color: #fff; box-shadow: inset 2px 0 0 var(--ws-accent); border-radius: 0 6px 6px 0; }
.ws-section-title {
    display: flex; align-items: center; justify-content: space-between;
    padding: 0 10px 6px; font-size: 11px; font-weight: 700; letter-spacing: .06em;
    text-transform: uppercase; color: var(--ws-chrome-muted);
}
.ws-pinned-empty { padding: 0 10px; color: var(--ws-chrome-muted); font-size: 12px; line-height: 1.5; }
.ws-pinned-item { display: flex; align-items: center; }
.ws-pinned-item .ws-nav-item { flex: 1; min-width: 0; }
.ws-pinned-item .ws-nav-item span { overflow: hidden; text-overflow: ellipsis; }
.ws-pinned-item form { display: none; }
.ws-pinned-item:hover form { display: block; }
.ws-sidebar-footer { margin-top: auto; padding-top: 14px; }
.ws-user-btn {
    width: 100%; display: flex; align-items: center; gap: 10px; padding: 6px 8px;
    border: 0; border-radius: 8px; background: transparent; color: var(--ws-chrome-text); font-weight: 500;
}
.ws-user-btn:hover { background: var(--ws-chrome-2); }

.ws-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.ws-topbar {
    height: 56px; flex-shrink: 0; display: flex; align-items: center; gap: 12px; padding: 0 16px;
}
.ws-search-trigger {
    margin: 0 auto; width: min(420px, 50vw); height: 36px; display: flex; align-items: center; gap: 10px;
    padding: 0 10px 0 12px; border-radius: 8px; border: 1px solid var(--ws-chrome-3);
    background: var(--ws-chrome-2); color: var(--ws-chrome-muted); text-align: left;
}
.ws-search-trigger:hover { border-color: #3a4559; color: var(--ws-chrome-text); }
.ws-search-trigger .ws-search-label { flex: 1; }
.ws-kbd {
    display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 5px;
    border-radius: 4px; background: var(--ws-chrome-3); color: var(--ws-chrome-text); font-size: 11px; font-weight: 600;
}
.ws-topbar-actions { display: flex; align-items: center; gap: 6px; }
.ws-chrome-pill {
    display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 12px; border-radius: 8px;
    border: 1px solid #3a4559; color: var(--ws-chrome-text); font-weight: 500; background: transparent;
}
.ws-chrome-pill:hover { color: #fff; border-color: var(--ws-accent); }

.ws-panel {
    flex: 1; min-height: 0; margin: 0 12px 12px 0; background: var(--ws-bg); border-radius: 12px;
    display: flex; flex-direction: column; overflow: hidden; box-shadow: var(--ws-shadow);
}
.ws-page-head { padding: 20px 24px 0; }
.ws-page-title-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.ws-page-title { margin: 0; font-size: 22px; font-weight: 700; letter-spacing: -.01em; }
.ws-page-actions { margin-left: auto; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.ws-page-body { flex: 1; min-height: 0; overflow: auto; }
.ws-page-body.is-padded { padding: 16px 24px 24px; }

/* ---------- Controls ---------- */
.ws-btn {
    display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 12px;
    border-radius: 7px; border: 1px solid var(--ws-border-strong); background: #fff;
    color: var(--ws-text); font-weight: 500; white-space: nowrap; text-decoration: none;
}
.ws-btn:hover { background: var(--ws-surface); border-color: #c3c9d3; }
.ws-btn.is-primary { background: var(--ws-accent); border-color: var(--ws-accent); color: #fff; }
.ws-btn.is-primary:hover { background: var(--ws-accent-hover); }
.ws-btn.is-ghost { border-color: transparent; background: transparent; }
.ws-btn.is-ghost:hover { background: var(--ws-surface); }
.ws-btn.is-danger { color: var(--ws-danger); }
.ws-btn.is-sm { height: 28px; padding: 0 9px; font-size: 12.5px; }
.ws-btn.is-icon { width: 32px; padding: 0; justify-content: center; }
.ws-btn.is-sm.is-icon { width: 28px; }
.ws-btn[disabled] { opacity: .55; pointer-events: none; }
.ws-btn-group { display: inline-flex; }
.ws-btn-group .ws-btn { border-radius: 0; margin-left: -1px; }
.ws-btn-group .ws-btn:first-child { border-radius: 7px 0 0 7px; margin-left: 0; }
.ws-btn-group .ws-btn:last-child { border-radius: 0 7px 7px 0; }
.ws-btn-group .ws-btn.is-active { background: var(--ws-accent-soft); color: var(--ws-accent); border-color: #b9cdf7; position: relative; z-index: 1; }

.ws-input, .ws-select, .ws-textarea {
    height: 32px; padding: 0 10px; border-radius: 7px; border: 1px solid var(--ws-border-strong);
    background: #fff; outline: none; min-width: 0;
}
.ws-select { padding-right: 28px; appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%236b7385' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 9px center; }
.ws-textarea { height: auto; min-height: 84px; padding: 8px 10px; resize: vertical; width: 100%; }
.ws-input:focus, .ws-select:focus, .ws-textarea:focus { border-color: var(--ws-accent); box-shadow: 0 0 0 3px rgba(37, 99, 235, .15); }
.ws-input.is-full, .ws-select.is-full { width: 100%; }
.ws-field { display: flex; flex-direction: column; gap: 5px; }
.ws-field label { font-size: 12px; font-weight: 600; color: var(--ws-muted); }
.ws-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.ws-checkbox { width: 15px; height: 15px; accent-color: var(--ws-accent); cursor: pointer; margin: 0; }

.ws-filter-chip {
    display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 10px; border-radius: 7px;
    border: 1px solid var(--ws-border-strong); background: #fff; color: var(--ws-text); font-weight: 500; white-space: nowrap;
}
.ws-filter-chip .ws-muted { font-weight: 400; }
.ws-filter-chip select { border: 0; background: transparent; outline: none; font-weight: 600; cursor: pointer; padding: 0; color: var(--ws-text); }
.ws-filter-chip:hover { border-color: #c3c9d3; }
.ws-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 14px 24px 12px; }
.ws-toolbar .ws-spacer { flex: 1; }
.ws-search-inline { position: relative; }
.ws-search-inline .ws-icon { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); color: var(--ws-faint); }
.ws-search-inline input { padding-left: 30px; width: 240px; height: 30px; }

/* ---------- Tabs ---------- */
.ws-tabs { display: flex; gap: 4px; padding: 0 24px; border-bottom: 1px solid var(--ws-border); margin-top: 14px; overflow-x: auto; }
.ws-tab {
    display: inline-flex; align-items: center; gap: 7px; padding: 9px 10px; margin-bottom: -1px;
    color: var(--ws-muted); font-weight: 500; border-bottom: 2px solid transparent; white-space: nowrap;
}
.ws-tab:hover { color: var(--ws-text); }
.ws-tab.is-active { color: var(--ws-text); border-bottom-color: var(--ws-accent); }
.ws-tab-count { font-size: 11.5px; font-weight: 600; padding: 1px 6px; border-radius: 9px; background: var(--ws-surface); color: var(--ws-muted); border: 1px solid var(--ws-border); }
.ws-tab.is-active .ws-tab-count { background: var(--ws-accent-soft); color: var(--ws-accent); border-color: #c9d9fb; }

/* ---------- Lists & tables ---------- */
.ws-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.ws-table th {
    position: sticky; top: 0; z-index: 2; background: #fff; text-align: left; font-weight: 600; font-size: 12.5px;
    color: var(--ws-muted); padding: 9px 12px; border-bottom: 1px solid var(--ws-border); white-space: nowrap;
}
.ws-table th a { display: inline-flex; align-items: center; gap: 4px; }
.ws-table th a:hover { color: var(--ws-text); }
.ws-table td { padding: 10px 12px; border-bottom: 1px solid var(--ws-border); vertical-align: middle; }
.ws-table tr:hover td { background: #fafbfc; }
.ws-table tr.is-selected td { background: var(--ws-highlight); }
.ws-table .is-check { width: 40px; padding-left: 24px; }
.ws-table td:last-child, .ws-table th:last-child { padding-right: 24px; }
.ws-table .is-num { text-align: right; font-variant-numeric: tabular-nums; }
.ws-cell-truncate { max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ws-link { color: var(--ws-link); font-weight: 500; }
.ws-link:hover { text-decoration: underline; }
.ws-muted { color: var(--ws-muted); }
.ws-faint { color: var(--ws-faint); }
.ws-strong { font-weight: 600; }
.ws-nowrap { white-space: nowrap; }

.ws-row {
    display: grid; grid-template-columns: 40px 32px minmax(160px, 260px) minmax(0, 1fr) auto auto 92px; align-items: center;
    gap: 12px; padding: 0 24px 0 24px; min-height: 48px; border-bottom: 1px solid var(--ws-border); position: relative;
    transition: opacity .25s ease, transform .25s ease, background .1s;
}
.ws-row:hover { background: #fafbfc; }
.ws-row.is-selected { background: var(--ws-highlight); box-shadow: inset 3px 0 0 var(--ws-accent); }
.ws-row.is-leaving { opacity: 0; transform: translateX(24px); }
.ws-row-who { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ws-row-what { min-width: 0; display: flex; align-items: center; gap: 8px; overflow: hidden; white-space: nowrap; }
.ws-row-what .ws-title { font-weight: 500; overflow: hidden; text-overflow: ellipsis; }
.ws-row-what .ws-snippet { color: var(--ws-muted); overflow: hidden; text-overflow: ellipsis; }
.ws-row-date { text-align: right; font-weight: 500; font-variant-numeric: tabular-nums; white-space: nowrap; }
.ws-row-actions {
    position: absolute; right: 16px; top: 50%; transform: translateY(-50%); display: none; gap: 4px;
    background: #fafbfc; padding-left: 12px;
}
.ws-row:hover .ws-row-actions, .ws-row.is-selected .ws-row-actions, .ws-row:has(.ws-menu.is-open) .ws-row-actions { display: flex; }
.ws-row:has(.ws-menu.is-open) { z-index: 20; }
.ws-row.is-selected .ws-row-actions { background: var(--ws-highlight); }

.ws-type-icon {
    width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    background: var(--ws-surface); color: var(--ws-muted); border: 1px solid var(--ws-border);
}
.ws-type-icon.is-call { color: #e5484d; background: #fff1f1; border-color: #fcd6d7; }
.ws-type-icon.is-meeting { color: #7c3aed; background: #f5f0ff; border-color: #e3d5fd; }
.ws-type-icon.is-lunch { color: #d97706; background: #fff8eb; border-color: #fde4b5; }
.ws-type-icon.is-email { color: #2563eb; background: #eef4ff; border-color: #d3e1fd; }
.ws-type-icon.is-note { color: #0891b2; background: #ecfbff; border-color: #c4eef9; }
.ws-type-icon.is-done { color: var(--ws-success); background: #effcf3; border-color: #c5ecd1; }

.ws-tag {
    display: inline-flex; align-items: center; height: 22px; padding: 0 8px; border-radius: 5px; font-size: 12px;
    font-weight: 500; border: 1px solid var(--ws-border-strong); color: var(--ws-text); background: #fff; white-space: nowrap;
}
.ws-status {
    display: inline-flex; align-items: center; gap: 6px; height: 22px; padding: 0 9px 0 8px; border-radius: 11px;
    font-size: 12px; font-weight: 500; background: var(--ws-surface); border: 1px solid var(--ws-border); white-space: nowrap; color: var(--ws-text);
}
.ws-status::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--dot, #94a3b8); }
.ws-status.is-empty { color: var(--ws-faint); }
.ws-status-picker { position: relative; display: inline-flex; }
.ws-status-picker::before { content: ""; position: absolute; left: 9px; top: 50%; width: 7px; height: 7px; margin-top: -3.5px; border-radius: 50%; background: var(--dot, #cbd5e1); pointer-events: none; }
.ws-status-picker select {
    appearance: none; cursor: pointer; outline: none; height: 24px; padding: 0 24px 0 22px; border-radius: 12px;
    border: 1px solid var(--ws-border); background: var(--ws-surface) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%239aa1b0' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") no-repeat right 8px center;
    font-size: 12px; font-weight: 500; color: var(--ws-text);
}
.ws-status-picker select:hover { border-color: var(--ws-border-strong); }
.ws-status-picker.is-empty select { color: var(--ws-faint); }
.ws-event.is-system { padding: 6px 0; }
.ws-event.is-system .ws-type-icon { width: 22px; height: 22px; margin-left: 3px; }
.ws-event.is-system .ws-event-title { font-weight: 500; color: var(--ws-muted); font-size: 12.5px; }
.ws-value-pill { display: inline-flex; align-items: center; gap: 5px; height: 22px; padding: 0 8px; border-radius: 11px; background: #fff8e6; color: #9a6700; font-weight: 600; font-size: 12px; }
.ws-due { color: var(--ws-text); }
.ws-due.is-overdue { color: var(--ws-danger); }
.ws-due.is-today { color: #d97706; }

.ws-avatar {
    width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 700; color: #fff; flex-shrink: 0; letter-spacing: .02em;
}
.ws-avatar.is-sm { width: 22px; height: 22px; font-size: 9.5px; }
.ws-avatar.is-lg { width: 40px; height: 40px; font-size: 14px; border-radius: 10px; }
.ws-avatar.is-outline { background: #fff !important; color: #c2185b; border: 1.5px solid #f3c3d6; }

.ws-empty { padding: 72px 24px; text-align: center; color: var(--ws-muted); }
.ws-empty .ws-empty-icon { width: 56px; height: 56px; border-radius: 16px; margin: 0 auto 14px; display: flex; align-items: center; justify-content: center; background: var(--ws-accent-soft); color: var(--ws-accent); }
.ws-empty h3 { margin: 0 0 4px; color: var(--ws-text); font-size: 16px; }
.ws-empty p { margin: 0; }

.ws-select-bar {
    display: flex; align-items: center; gap: 10px; padding: 8px 24px; border-bottom: 1px solid var(--ws-border); background: #fff;
    font-weight: 500; color: var(--ws-muted); min-height: 44px;
}
.ws-select-bar .ws-bulk { display: none; align-items: center; gap: 8px; }
.ws-select-bar.has-selection .ws-bulk { display: flex; }
.ws-select-bar.has-selection { background: var(--ws-highlight); color: var(--ws-text); }

.ws-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 24px; color: var(--ws-muted); }

/* ---------- Pipeline board ---------- */
.ws-board { display: flex; gap: 0; height: 100%; overflow-x: auto; overflow-y: hidden; padding: 0 12px 12px; }
.ws-col { width: 300px; flex-shrink: 0; display: flex; flex-direction: column; border-right: 1px solid var(--ws-border); }
.ws-col:last-child { border-right: 0; }
.ws-col-head { padding: 12px 12px 0; }
.ws-col-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.ws-stage-label { display: inline-flex; align-items: center; height: 22px; padding: 0 8px; border-radius: 5px; background: #ffe9a8; color: #6b4e00; font-weight: 600; font-size: 12px; }
.ws-stage-label.is-won { background: #c9f2d6; color: #0c5a27; }
.ws-stage-label.is-lost { background: #fde0e0; color: #8a1c1c; }
.ws-col-count { color: var(--ws-muted); font-weight: 600; font-size: 12.5px; }
.ws-col-sum { display: flex; justify-content: space-between; margin-top: 10px; padding: 6px 8px; border-radius: 6px; background: #eef3fb; font-size: 11px; font-weight: 600; color: var(--ws-muted); text-transform: uppercase; letter-spacing: .04em; }
.ws-col-sum strong { color: var(--ws-text); font-size: 12.5px; letter-spacing: 0; }
.ws-col-body { flex: 1; overflow-y: auto; padding: 10px 12px 24px; display: flex; flex-direction: column; gap: 8px; min-height: 80px; border-radius: 8px; transition: background .12s; }
.ws-col-body.is-over { background: var(--ws-highlight); outline: 2px dashed #a8c1f5; outline-offset: -6px; }
.ws-card {
    background: #fff; border: 1px solid var(--ws-border); border-radius: 8px; padding: 10px 12px; box-shadow: 0 1px 1px rgba(16,24,40,.04);
    cursor: grab; position: relative; transition: box-shadow .12s, border-color .12s, transform .12s;
}
.ws-card:hover { border-color: #c9d0db; box-shadow: var(--ws-shadow); }
.ws-card.is-dragging { opacity: .45; transform: rotate(1.5deg); }
.ws-card-title { display: flex; min-width:0; align-items: center; gap: 8px; font-weight: 600; color: var(--ws-link); }
.ws-card-title .ws-org-dot { width: 18px; height: 18px; border-radius: 50%; border: 1px solid var(--ws-border-strong); display: inline-flex; align-items: center; justify-content: center; font-size: 9px; color: var(--ws-muted); font-weight: 700; flex-shrink: 0; }
.ws-card-title > span:last-child { min-width:0; overflow:hidden; display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; line-height:1.35; overflow-wrap:anywhere; }
.ws-card-sub { color: var(--ws-muted); font-size: 12px; margin: 2px 0 0 26px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ws-card-meta { display: flex; align-items: center; gap: 10px; margin-top: 10px; }
.ws-card-value { font-weight: 600; font-variant-numeric: tabular-nums; }
.ws-card-prob { color: var(--ws-muted); font-size: 12px; }
.ws-card-flag { margin-left: auto; font-size: 11.5px; font-weight: 600; color: var(--ws-danger); display: inline-flex; align-items: center; gap: 3px; }
.ws-card-actions { position: static; display: flex; align-items: center; flex-wrap: wrap; gap: 4px; margin-top: 14px; padding-top: 10px; border-top: 1px solid var(--ws-border); }
.ws-card:hover .ws-card-actions { display: flex; }
.ws-card-action { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:36px; padding:6px 9px; border:1px solid transparent; border-radius:10px; font-size:12px; font-weight:600; background:transparent; color:var(--ws-text); text-decoration:none; cursor:pointer; }
.ws-card-action:hover { background:var(--ws-hover); border-color:var(--ws-border); }
.ws-card-action.is-call { background:var(--ws-text); color:var(--ws-bg); }
.ws-card-action.is-icon { width:30px; padding:6px; }
.ws-card-move { position:relative; margin-left:auto; cursor:pointer; }
.ws-card-move select { position:absolute; inset:0; width:100%; height:100%; opacity:0; cursor:pointer; font-size:16px; }
.ws-card-move:focus-within { outline:2px solid var(--ws-accent, #2563eb); outline-offset:1px; }
.ws-card.is-moved { animation: ws-moved 1.6s ease-out; }
@keyframes ws-moved { 0% { box-shadow:0 0 0 3px var(--ws-accent, #2563eb); } 100% { box-shadow:0 0 0 0 transparent; } }
.ws-card-action.is-disabled { opacity:.45; cursor:default; }
.ws-card-action.is-open { margin-left:auto; }
.ws-col-more { text-align: center; padding: 6px; font-size: 12px; }

.ws-summary { display: flex; gap: 28px; padding: 4px 24px 12px; flex-wrap: wrap; }
.ws-summary-item { display: flex; flex-direction: column; }
.ws-summary-item span { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--ws-faint); }
.ws-summary-item strong { font-size: 18px; font-weight: 700; font-variant-numeric: tabular-nums; }

/* ---------- Record page ---------- */
.ws-record { display: grid; grid-template-columns: 300px minmax(0, 1fr) 300px; height: 100%; }
.ws-record-side { border-right: 1px solid var(--ws-border); overflow-y: auto; padding: 20px; }
.ws-record-side.is-right { border-right: 0; border-left: 1px solid var(--ws-border); background: #fcfcfd; }
.ws-record-main { overflow-y: auto; padding: 20px 28px 40px; }
.ws-record-name { font-size: 20px; font-weight: 700; margin: 12px 0 8px; line-height: 1.25; }
.ws-card-box { border: 1px solid var(--ws-border); border-radius: var(--ws-radius); background: #fff; margin-top: 16px; }
.ws-card-box-head { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--ws-border); font-weight: 600; }
.ws-card-box-head .ws-count { color: var(--ws-faint); font-weight: 500; margin-left: 4px; }
.ws-card-box-body { padding: 4px 14px; }
.ws-card-box-body > .ws-empty-line { padding: 10px 0; color: var(--ws-faint); }
.ws-contact { padding: 10px 0; border-bottom: 1px solid var(--ws-border); }
.ws-contact:last-child { border-bottom: 0; }
.ws-contact-name { font-weight: 600; }
.ws-contact-line { display: flex; align-items: center; gap: 6px; color: var(--ws-muted); margin-top: 3px; font-size: 12.5px; overflow: hidden; }
.ws-contact-line a { color: var(--ws-link); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ws-contact-actions { display: flex; gap: 6px; margin-top: 8px; }
.ws-kv { display: grid; grid-template-columns: 90px minmax(0, 1fr); gap: 6px 10px; padding: 10px 0; font-size: 12.5px; }
.ws-kv dt { color: var(--ws-muted); }
.ws-kv dd { margin: 0; overflow: hidden; text-overflow: ellipsis; }
.ws-opp { padding: 10px 0; border-bottom: 1px solid var(--ws-border); }
.ws-opp:last-child { border-bottom: 0; }
.ws-opp-top { display: flex; justify-content: space-between; gap: 10px; }
.ws-opp-bottom { display: flex; align-items: center; gap: 8px; margin-top: 6px; font-size: 12px; color: var(--ws-muted); }
.ws-app-logo { flex: none; display: inline-grid; place-items: center; border-radius: 12px; background: color-mix(in srgb, var(--logo) 12%, #fff); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--logo) 18%, transparent); }
.ws-app-logo.is-plain { background: #f2f4f7; color: #344054; box-shadow: inset 0 0 0 1px #e4e7ec; }
.ws-app-logo.is-solid { background: var(--logo); color: #fff; font-weight: 800; letter-spacing: -.02em; box-shadow: none; }
/* A popup window owns the screen: the floating Jarvis bar steps aside so it can't cover the popup's buttons. */
body:has(.ws-modal-backdrop:not([hidden])) #ws-agent { visibility: hidden; }
.ws-comms-switch { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin: 0 0 14px; }
.ws-comms-tab { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 16px; background: var(--ws-surface, #fff); border: 1px solid var(--ws-border, #e4e7ec); color: inherit; text-decoration: none; transition: border-color .15s, box-shadow .15s; }
.ws-comms-tab:hover { border-color: var(--ws-border-strong, #d0d5dd); }
.ws-comms-tab.is-active { background: #14202a; border-color: #14202a; color: #fff; }
.ws-comms-icon { flex: none; width: 38px; height: 38px; display: grid; place-items: center; border-radius: 12px; background: var(--tone-bg); color: var(--tone); }
.ws-comms-tab.is-email { --tone: #2563eb; --tone-bg: #eaf1ff; }
.ws-comms-tab.is-calls { --tone: #16a34a; --tone-bg: #e8f7ee; }
.ws-comms-tab.is-texts { --tone: #9333ea; --tone-bg: #f4ebff; }
.ws-comms-tab.is-missed { --tone: #dc2626; --tone-bg: #fdecec; }
.ws-comms-tab.is-active .ws-comms-icon { background: rgba(255,255,255,.14); color: #fff; }
.ws-comms-text { display: grid; min-width: 0; }
.ws-comms-text strong { font-size: 15px; }
.ws-comms-text small { font-size: 12px; color: var(--ws-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ws-comms-tab.is-active .ws-comms-text small { color: rgba(255,255,255,.7); }
@media (max-width: 720px) { .ws-comms-switch { gap: 6px; } .ws-comms-tab { flex-direction: column; gap: 6px; padding: 10px 4px; text-align: center; } .ws-comms-text strong { font-size: 13px; } .ws-comms-icon { width: 32px; height: 32px; } }
.ws-deal-photo { margin: -10px -12px 10px; pointer-events: none; height: 118px; overflow: hidden; border-radius: inherit; border-bottom-left-radius: 0; border-bottom-right-radius: 0; background: #eef1f4; }
.ws-deal-photo img { display: block; width: 100%; height: 100%; object-fit: cover; }
.re-ws-photo { display: block; width: 100%; height: 170px; object-fit: cover; border-radius: 12px; margin-bottom: 12px; background: #eef1f4; }
.ws-hub-logos { display: flex; gap: 6px; }
.ws-hub-name { font-size: 15px; }
.ws-opp-move { display: flex; align-items: center; gap: 8px; margin-top: 8px; font-size: 12px; }
.ws-opp-move select { flex: 1; min-width: 0; max-width: 260px; }
.ws-progress { height: 4px; border-radius: 2px; background: var(--ws-border); overflow: hidden; flex: 1; }
.ws-progress > div { height: 100%; background: var(--ws-accent); }

.ws-composer { border: 1px solid var(--ws-border-strong); border-radius: var(--ws-radius); background: #fff; box-shadow: var(--ws-shadow); }
.ws-composer-tabs { display: flex; gap: 2px; padding: 6px 6px 0; border-bottom: 1px solid var(--ws-border); }
.ws-composer-tab { display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border: 0; background: none; color: var(--ws-muted); font-weight: 500; border-bottom: 2px solid transparent; margin-bottom: -1px; }
.ws-composer-tab.is-active { color: var(--ws-text); border-bottom-color: var(--ws-accent); }
.ws-composer-body { padding: 12px; display: flex; flex-direction: column; gap: 10px; }
.ws-composer-body .ws-textarea { border: 0; box-shadow: none; padding: 4px 2px; min-height: 70px; }
.ws-composer-foot { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 10px 12px; border-top: 1px solid var(--ws-border); background: var(--ws-surface); border-radius: 0 0 var(--ws-radius) var(--ws-radius); }
.ws-composer-foot .ws-select, .ws-composer-foot .ws-input { height: 30px; font-size: 12.5px; }
.ws-composer-foot .ws-spacer { flex: 1; }

.ws-timeline { margin-top: 24px; }
.ws-timeline-head { font-size: 12px; font-weight: 700; color: var(--ws-faint); text-transform: uppercase; letter-spacing: .06em; margin: 0 0 10px; }
.ws-event { display: grid; grid-template-columns: 28px minmax(0, 1fr); gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--ws-border); }
.ws-event-head { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
.ws-event-title { font-weight: 600; }
.ws-event-time { color: var(--ws-faint); font-size: 12px; margin-left: auto; white-space: nowrap; }
.ws-event-body { color: #3b4252; margin-top: 4px; white-space: pre-line; word-break: break-word; }

.ws-task { display: flex; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--ws-border); }
.ws-task:last-child { border-bottom: 0; }
.ws-task-check { width: 18px; height: 18px; border-radius: 50%; border: 1.5px solid var(--ws-border-strong); background: #fff; flex-shrink: 0; padding: 0; display: inline-flex; align-items: center; justify-content: center; color: transparent; margin-top: 1px; }
.ws-task-check:hover { border-color: var(--ws-success); color: var(--ws-success); }
.ws-task-title { font-weight: 500; }
.ws-task-meta { font-size: 12px; color: var(--ws-muted); margin-top: 2px; }

/* ---------- Reports ---------- */
.ws-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.ws-kpi { border: 1px solid var(--ws-border); border-radius: var(--ws-radius); padding: 14px 16px; background: #fff; }
.ws-kpi-label { font-size: 12px; color: var(--ws-muted); font-weight: 500; }
.ws-kpi-value { font-size: 24px; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; letter-spacing: -.01em; }
.ws-kpi-delta { font-size: 12px; font-weight: 600; margin-top: 2px; display: inline-flex; align-items: center; gap: 2px; }
.ws-kpi-delta.is-up { color: var(--ws-success); }
.ws-kpi-delta.is-down { color: var(--ws-danger); }
.ws-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 16px; margin-top: 16px; }
.ws-chart-card { border: 1px solid var(--ws-border); border-radius: var(--ws-radius); background: #fff; padding: 16px; }
.ws-chart-card h3 { margin: 0 0 14px; font-size: 14px; }
.ws-hbar { display: grid; grid-template-columns: 120px minmax(0, 1fr) 110px; gap: 10px; align-items: center; padding: 5px 0; font-size: 12.5px; }
.ws-hbar-label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ws-muted); }
.ws-hbar-track { height: 18px; background: var(--ws-surface); border-radius: 4px; overflow: hidden; }
.ws-hbar-fill { height: 100%; background: var(--ws-accent); border-radius: 4px; min-width: 2px; }
.ws-hbar-value { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
.ws-columns-chart { display: flex; align-items: flex-end; gap: 14px; height: 180px; padding-top: 10px; }
.ws-columns-chart .ws-colbar { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 6px; height: 100%; justify-content: flex-end; }
.ws-columns-chart .ws-colbar-fill { width: 100%; max-width: 46px; background: var(--ws-accent); border-radius: 4px 4px 0 0; min-height: 2px; }
.ws-columns-chart .ws-colbar span { font-size: 11.5px; color: var(--ws-muted); }
.ws-columns-chart .ws-colbar strong { font-size: 11.5px; font-variant-numeric: tabular-nums; }
.ws-stack { display: flex; height: 14px; border-radius: 7px; overflow: hidden; background: var(--ws-surface); }
.ws-legend { display: flex; flex-wrap: wrap; gap: 8px 16px; margin-top: 12px; font-size: 12.5px; }
.ws-legend span { display: inline-flex; align-items: center; gap: 6px; }
.ws-legend i { width: 9px; height: 9px; border-radius: 2px; display: inline-block; }

/* ---------- Overlays ---------- */
.ws-menu { position: relative; display: inline-block; }
.ws-menu-list {
    position: absolute; right: 0; top: calc(100% + 4px); z-index: 50; min-width: 190px; padding: 5px;
    background: #fff; border: 1px solid var(--ws-border); border-radius: 9px; box-shadow: var(--ws-shadow-lg); display: none;
}
.ws-menu.is-open .ws-menu-list { display: block; }
.ws-menu-list.is-up { top: auto; bottom: calc(100% + 4px); left: 0; right: auto; }
.ws-menu-item { width: 100%; display: flex; align-items: center; gap: 8px; padding: 7px 9px; border-radius: 6px; border: 0; background: none; text-align: left; color: var(--ws-text); white-space: nowrap; }
.ws-menu-item:hover { background: var(--ws-surface); }
.ws-menu-sep { height: 1px; background: var(--ws-border); margin: 4px 0; }

.ws-modal-backdrop { position: fixed; inset: 0; z-index: 80; background: rgba(12, 16, 24, .55); display: flex; align-items: flex-start; justify-content: center; padding: 10vh 16px 16px; }
.ws-modal { width: min(560px, 100%); max-height: 80vh; overflow: auto; background: #fff; border-radius: 12px; box-shadow: var(--ws-shadow-lg); }
.ws-modal-head { display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; border-bottom: 1px solid var(--ws-border); }
.ws-modal-head h2 { margin: 0; font-size: 16px; }
.ws-modal-body { padding: 18px 20px; display: flex; flex-direction: column; gap: 14px; }
.ws-modal-section { font-size: 11.5px; font-weight: 700; color: var(--ws-faint); text-transform: uppercase; letter-spacing: .06em; margin-top: 4px; }
.ws-modal-section em { text-transform: none; font-style: normal; letter-spacing: 0; font-weight: 500; }
.ws-modal-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 14px 20px; border-top: 1px solid var(--ws-border); background: var(--ws-surface); }
.ws-error { color: var(--ws-danger); font-size: 12px; }

.ws-palette { width: min(620px, 100%); background: #fff; border-radius: 12px; box-shadow: var(--ws-shadow-lg); overflow: hidden; }
.ws-palette-input { display: flex; align-items: center; gap: 10px; padding: 0 16px; border-bottom: 1px solid var(--ws-border); }
.ws-palette-input input { flex: 1; height: 52px; border: 0; outline: none; font-size: 15px; }
.ws-palette-results { max-height: 50vh; overflow-y: auto; padding: 6px; }
.ws-palette-result { display: flex; align-items: center; gap: 12px; padding: 9px 10px; border-radius: 8px; }
.ws-palette-result.is-active, .ws-palette-result:hover { background: var(--ws-highlight); }
.ws-palette-result .ws-tag { margin-left: auto; }
.ws-palette-empty { padding: 22px; text-align: center; color: var(--ws-muted); }

.ws-toasts { position: fixed; right: 20px; bottom: 20px; z-index: 100; display: flex; flex-direction: column; gap: 8px; }
.ws-toast { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 9px; background: #1c2230; color: #fff; box-shadow: var(--ws-shadow-lg); font-weight: 500; animation: ws-in .2s ease; max-width: 380px; }
.ws-toast.is-error { background: #b42318; }
@keyframes ws-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

@media (max-width: 1200px) {
    .ws-record { grid-template-columns: 280px minmax(0, 1fr); }
    .ws-record-side.is-right { grid-column: 1 / -1; border-left: 0; border-top: 1px solid var(--ws-border); }
}
@media (max-width: 900px) {
    .ws-sidebar { width: 64px; }
    .ws-sidebar .ws-hide-collapsed { display: none !important; }
    .ws-row { grid-template-columns: 32px 28px minmax(0, 1fr) 80px; }
    .ws-row > .ws-hide-sm { display: none; }
    .ws-record { grid-template-columns: 1fr; }
    .ws-record-side { border-right: 0; border-bottom: 1px solid var(--ws-border); }
}

/* ---------- Notifications bell ---------- */
.ws-bell { position: relative; }
.ws-bell .ws-chrome-btn { position: relative; }
.ws-bell-count {
    position: absolute; top: -3px; right: -4px; min-width: 16px; height: 16px; padding: 0 4px; border-radius: 8px;
    background: var(--ws-danger); color: #fff; font-size: 10px; font-weight: 700; line-height: 16px; text-align: center;
    box-shadow: 0 0 0 2px var(--ws-chrome);
}
.ws-bell-panel {
    position: absolute; right: 0; top: calc(100% + 8px); width: 380px; max-width: calc(100vw - 24px); z-index: 60;
    background: #fff; color: var(--ws-text); border-radius: 12px; box-shadow: var(--ws-shadow-lg); border: 1px solid var(--ws-border);
    overflow: hidden; animation: ws-in .15s ease;
}
.ws-bell-head { display: flex; align-items: center; justify-content: space-between; padding: 10px 12px 10px 16px; border-bottom: 1px solid var(--ws-border); }
.ws-bell-list { max-height: 420px; overflow: auto; }
.ws-bell-list .ws-empty-line { padding: 28px 16px; text-align: center; }
.ws-bell-item { display: grid; grid-template-columns: 30px 1fr auto; gap: 10px; padding: 11px 16px; border-bottom: 1px solid var(--ws-border); align-items: start; }
.ws-bell-item:hover { background: var(--ws-surface); }
.ws-bell-item.is-unread { background: var(--ws-highlight); }
.ws-bell-item.is-unread .ws-bell-title { font-weight: 600; }
.ws-bell-icon { width: 30px; height: 30px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; background: var(--ws-surface); color: var(--ws-muted); }
.ws-bell-icon.is-deal_won, .ws-bell-icon.is-sync_completed { background: #e8f7ee; color: var(--ws-success); }
.ws-bell-icon.is-sync_failed { background: #fdecec; color: var(--ws-danger); }
.ws-bell-icon.is-task_due, .ws-bell-icon.is-task_assigned { background: #fff5e6; color: #b76e00; }
.ws-bell-icon.is-email_received { background: var(--ws-accent-soft); color: var(--ws-accent); }
.ws-bell-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ws-bell-title { line-height: 1.35; }
.ws-bell-body { color: var(--ws-muted); font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ws-bell-time { color: var(--ws-faint); font-size: 11.5px; white-space: nowrap; }
.ws-bell-foot { display: flex; justify-content: space-between; padding: 10px 16px; font-size: 12.5px; background: var(--ws-surface); }
.ws-bell-foot a { color: var(--ws-link); font-weight: 500; }

/* ---------- Settings ---------- */
.ws-settings { display: grid; grid-template-columns: 220px minmax(0, 1fr); flex: 1; min-height: 0; }
.ws-settings-nav { border-right: 1px solid var(--ws-border); padding: 20px 12px; display: flex; flex-direction: column; gap: 2px; background: var(--ws-surface); }
.ws-settings-nav h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: var(--ws-faint); margin: 0 10px 10px; }
.ws-settings-nav a { display: flex; align-items: center; gap: 9px; padding: 8px 10px; border-radius: 7px; color: var(--ws-muted); font-weight: 500; }
.ws-settings-nav a:hover { background: #fff; color: var(--ws-text); }
.ws-settings-nav a.is-active { background: #fff; color: var(--ws-text); box-shadow: var(--ws-shadow); }
.ws-settings-main { overflow: auto; padding: 24px 32px 40px; }
.ws-settings-main > header { display: flex; align-items: flex-start; gap: 16px; margin-bottom: 20px; }
.ws-settings-main > header h1 { margin: 0; font-size: 22px; font-weight: 700; }
.ws-settings-main > header p { margin: 6px 0 0; color: var(--ws-muted); max-width: 720px; }
.ws-settings-main > header .ws-page-actions { margin-left: auto; }
.ws-section { border: 1px solid var(--ws-border); border-radius: var(--ws-radius); background: #fff; margin-bottom: 18px; }
.ws-section > header { display: flex; align-items: center; gap: 10px; padding: 14px 18px; border-bottom: 1px solid var(--ws-border); }
.ws-section > header h2 { margin: 0; font-size: 14.5px; font-weight: 600; }
.ws-section > header .ws-spacer { flex: 1; }
.ws-section-body { padding: 16px 18px; }
.ws-section .ws-table th { position: static; }
.ws-badge { display: inline-flex; align-items: center; gap: 5px; height: 22px; padding: 0 8px; border-radius: 11px; font-size: 11.5px; font-weight: 600; background: var(--ws-surface); color: var(--ws-muted); border: 1px solid var(--ws-border); white-space: nowrap; }
.ws-badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
.ws-badge.is-ok, .ws-badge.is-completed, .ws-badge.is-active { background: #e8f7ee; color: #15803d; border-color: #bfe8cf; }
.ws-badge.is-failed { background: #fdecec; color: #c4262e; border-color: #f6c8ca; }
.ws-badge.is-running, .ws-badge.is-queued { background: var(--ws-accent-soft); color: var(--ws-accent); border-color: #c9d9fb; }
.ws-badge.is-running::before { animation: ws-pulse 1s infinite ease-in-out; }
.ws-badge.is-inactive { background: #f3f4f6; color: #6b7385; }
@keyframes ws-pulse { 50% { opacity: .25; } }
.ws-provider-logo { width: 36px; height: 36px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 15px; color: #fff; flex: none; }
.ws-provider-logo.is-close { background: #1463ff; }
.ws-provider-logo.is-hubspot { background: #ff7a59; }
.ws-provider-logo.is-pipedrive { background: #1a1a1a; }
.ws-integration-meta { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ws-integration-meta strong { font-size: 14.5px; }
.ws-integration-error { margin: 0 18px 14px; padding: 10px 12px; border-radius: 8px; background: #fdecec; color: #a3141d; font-size: 12.5px; }
.ws-integration-progress { margin: 0 18px 14px; padding: 10px 12px; border-radius: 8px; background: var(--ws-accent-soft); color: var(--ws-accent); font-size: 12.5px; font-weight: 500; }
.ws-run-stats { display: flex; gap: 6px; flex-wrap: wrap; }
.ws-run-stats span { font-size: 11.5px; padding: 1px 7px; border-radius: 6px; background: var(--ws-surface); border: 1px solid var(--ws-border); color: var(--ws-muted); }
.ws-provider-tabs { display: flex; gap: 8px; margin-bottom: 16px; }
.ws-provider-tab { flex: 1; display: flex; align-items: center; gap: 10px; padding: 10px 12px; border: 1px solid var(--ws-border-strong); border-radius: 10px; background: #fff; font-weight: 600; text-align: left; }
.ws-provider-tab .ws-provider-logo { width: 28px; height: 28px; font-size: 12px; border-radius: 7px; }
.ws-provider-tab.is-active { border-color: var(--ws-accent); box-shadow: 0 0 0 3px rgba(37, 99, 235, .15); }
.ws-help { font-size: 12.5px; color: var(--ws-muted); background: var(--ws-surface); border: 1px solid var(--ws-border); border-radius: 8px; padding: 10px 12px; margin: 0; }
.ws-check-row { display: flex; align-items: flex-start; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--ws-border); }
.ws-check-row:last-child { border-bottom: 0; }
.ws-check-row label { flex: 1; cursor: pointer; }
.ws-check-row small { display: block; color: var(--ws-muted); margin-top: 2px; }
.ws-status-line { display: flex; align-items: flex-start; gap: 12px; }
.ws-status-line + .ws-status-line { margin-top: 14px; }
.ws-status-line p { margin: 3px 0 0; color: var(--ws-muted); }
.ws-callout { display: flex; gap: 10px; padding: 12px 14px; border-radius: 9px; background: #fff8eb; border: 1px solid #f7dca9; color: #7a4b00; font-size: 13px; margin-bottom: 16px; }
.ws-member { display: flex; align-items: center; gap: 10px; }
.ws-member small { display: block; color: var(--ws-muted); }
.ws-mini-select { height: 28px; font-size: 12.5px; }

/* ---------- Notifications page ---------- */
.ws-notification-row { display: grid; grid-template-columns: 34px 1fr auto; gap: 12px; padding: 14px 24px; border-bottom: 1px solid var(--ws-border); align-items: start; }
.ws-notification-row.is-unread { background: var(--ws-highlight); }
.ws-notification-row.is-unread .ws-notification-title { font-weight: 600; }
.ws-notification-row .ws-bell-icon { width: 34px; height: 34px; }
.ws-notification-row p { margin: 2px 0 0; color: var(--ws-muted); }

/* ---------- AI ---------- */
.ws-ai-card { border: 1px solid #ddd6fe; border-radius: var(--ws-radius); background: linear-gradient(180deg, #faf7ff, #fff 60%); margin-top: 16px; }
.ws-ai-card .ws-card-box-head { border-bottom-color: #ede9fe; }
.ws-ai-card .ws-card-box-head span:first-child { display: inline-flex; align-items: center; gap: 6px; color: #6d28d9; }
.ws-ai-card.is-loading [data-ws-brief-body] { opacity: .45; }
.ws-ai-card .ws-card-box-body { padding: 12px 14px 14px; }
.ws-ai-card h4 { margin: 12px 0 6px; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: var(--ws-muted); }
.ws-ai-card ul { margin: 0; padding-left: 18px; }
.ws-ai-card li { margin: 3px 0; }
.ws-ai-summary { margin: 0; line-height: 1.55; }
.ws-temp { display: inline-flex; align-items: center; height: 20px; padding: 0 8px; border-radius: 10px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
.ws-temp.is-hot { background: #fde8e8; color: #c81e1e; }
.ws-temp.is-warm { background: #fff3e0; color: #b45309; }
.ws-temp.is-cold { background: #e0f2fe; color: #0369a1; }
.ws-steps { margin: 0; padding-left: 20px; line-height: 1.6; }
.ws-steps li { margin: 4px 0; }
.ws-fit-score { display: inline-flex; align-items: baseline; justify-content: center; min-width: 42px; height: 26px; padding: 0 8px; border-radius: 13px; font-weight: 800; font-size: 13px; background: #f1f5f9; color: #475569; }
.ws-fit-score small { font-weight: 600; font-size: 10px; opacity: .7; margin-left: 1px; }
.ws-fit-score.is-hot { background: #fde8e8; color: #c81e1e; }
.ws-fit-score.is-warm { background: #fff3e0; color: #b45309; }
.ws-fit-score.is-cold { background: #e0f2fe; color: #0369a1; }
.ws-fit-card.is-loading [data-ws-fit-body] { opacity: .45; }
.ws-fit-form { display: flex; gap: 6px; margin-top: 12px; }
.ws-fit-form .ws-input { flex: 1; min-width: 0; height: 30px; }
.ws-btn.is-ai { border-color: #ddd6fe; color: #6d28d9; background: #faf7ff; }
.ws-btn.is-ai:hover { background: #f3edff; border-color: #c4b5fd; }
.ws-email-fields { display: flex; flex-direction: column; gap: 0; border-bottom: 1px solid var(--ws-border); }
.ws-email-field { display: flex; align-items: center; gap: 8px; padding: 0 12px; border-bottom: 1px solid var(--ws-border); }
.ws-email-field:last-child { border-bottom: 0; }
.ws-email-field label { width: 56px; font-size: 12.5px; color: var(--ws-muted); font-weight: 500; }
.ws-email-field input { flex: 1; border: 0; outline: none; height: 36px; background: transparent; }
.ws-ai-bar { display: flex; gap: 8px; align-items: center; padding: 8px 12px; background: #faf7ff; border-bottom: 1px solid #ede9fe; }
.ws-ai-bar input { flex: 1; height: 30px; }

/* ---------- Join page ---------- */
.ws-auth { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; background: radial-gradient(circle at 20% 20%, #253048, var(--ws-chrome) 60%); }
.ws-auth-card { width: min(440px, 100%); background: #fff; border-radius: 16px; box-shadow: var(--ws-shadow-lg); padding: 32px; }
.ws-auth-card h1 { margin: 0 0 6px; font-size: 22px; }
.ws-auth-card p { margin: 0 0 20px; color: var(--ws-muted); }
.ws-auth-card form { display: flex; flex-direction: column; gap: 14px; }
.ws-auth-card .ws-input { height: 38px; width: 100%; }
.ws-auth-card .ws-btn { height: 40px; justify-content: center; }

@media (max-width: 900px) {
    .ws-settings { grid-template-columns: 1fr; }
    .ws-settings-nav { flex-direction: row; overflow-x: auto; border-right: 0; border-bottom: 1px solid var(--ws-border); padding: 10px; }
    .ws-settings-nav h2 { display: none; }
    .ws-settings-main { padding: 18px; }
}
/* Daily focus: actionable counts stay visible above the inbox. */
.ws-focus { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; padding: 18px 24px 0; }
.ws-focus-card { display: flex; flex-direction: column; gap: 8px; padding: 14px 16px; border: 1px solid var(--ws-border); border-radius: 10px; color: var(--ws-muted); background: var(--ws-surface); }
.ws-focus-card strong { font-size: 25px; line-height: 1; color: var(--ws-text); font-variant-numeric: tabular-nums; }
.ws-focus-card:hover, .ws-focus-card.is-active { border-color: var(--ws-accent); background: var(--ws-accent-soft); }
.ws-focus-card.is-urgent strong { color: #b42318; }
.ws-focus-filter { display: flex; gap: 14px; padding: 12px 24px 0; }
:focus-visible { outline: 2px solid var(--ws-accent); outline-offset: 3px; }
.ws-toasts { max-width: min(480px, calc(100vw - 32px)); bottom: 92px; z-index: 1200; }
@media (max-width: 720px) { .ws-toasts { right: 16px; left: 16px; bottom: calc(150px + env(safe-area-inset-bottom)); align-items: stretch; } }
.ws-toast { overflow-wrap: anywhere; }
@media (max-width: 650px) {
    .ws-topbar { padding: 0 10px; gap: 8px; }
    .ws-search-trigger { flex: 1; min-width: 0; width: auto; margin: 0; }
    .ws-search-trigger .ws-kbd { display: none; }
    .ws-topbar-actions { flex-shrink: 0; }
    .ws-topbar-actions > a.ws-chrome-btn { display: none; }
    .ws-chrome-pill { white-space: nowrap; }
    .ws-focus { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; padding: 12px 16px 0; }
    .ws-focus-card { padding: 10px 12px; }
    .ws-focus-card strong { font-size: 21px; }
}
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; scroll-behavior: auto !important; }
}
</style>
<style>
.ws-record{grid-template-columns:320px minmax(0,1fr)}.ws-lead-actionbar{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px}.ws-lead-overlay{position:fixed;inset:0;z-index:1200}.ws-lead-overlay[hidden]{display:none}.ws-lead-shade{position:absolute;inset:0;background:#11182766}.ws-lead-panel{position:absolute;right:0;top:0;bottom:0;width:max(55vw,760px);max-width:100%;background:#fff;box-shadow:-12px 0 40px #0003;display:flex;flex-direction:column}.ws-lead-panel>header{display:flex;gap:12px;align-items:center;padding:12px 18px;border-bottom:1px solid #ddd}.ws-lead-panel>header strong{margin-right:auto}.ws-lead-panel iframe{border:0;flex:1;width:100%}.ws-embedded .ws-sidebar,.ws-embedded .ws-topbar{display:none}.ws-embedded .ws-shell{padding:0;margin:0;grid-template-columns:1fr}.ws-embedded .ws-main{margin:0;width:100%}.ws-embedded .ws-record{grid-template-columns:260px minmax(0,1fr)}.ws-call-analysis{background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:12px}.ws-event-body{white-space:pre-wrap}@media(max-width:700px){.ws-record,.ws-embedded .ws-record{display:block}.ws-lead-panel{width:100%}}
</style>
<style>.ws-labels{display:flex;gap:5px;flex-wrap:wrap}.ws-label{font-size:11px;border-radius:5px;background:#fff0e5;color:#9a3412;padding:3px 7px}.ws-client-record{padding:10px 0;border-bottom:1px solid var(--ws-border)}.ws-client-record small{display:block;margin-top:5px}.ws-module-row{display:flex;gap:20px;align-items:flex-start;padding:20px;border:1px solid var(--ws-border);border-radius:10px;margin-top:12px}.ws-module-row h2{font-size:15px;margin:0 0 6px}.ws-event[hidden]{display:none}@media(max-width:650px){.ws-module-row{display:block}.ws-module-row form{margin-top:12px}}
/* ---------- Phone panel (top bar) ---------- */
.ws-phone [hidden] { display: none !important; }
.ws-phone { position: relative; }
.ws-phone-toggle { position: relative; }
.ws-phone-toggle.is-live { color: #fff; background: var(--ws-success); }
.ws-phone-live { position: absolute; top: 4px; right: 4px; width: 8px; height: 8px; border-radius: 50%; background: var(--ws-success); box-shadow: 0 0 0 2px var(--ws-chrome); }
.ws-phone-panel { position: fixed; right: 20px; top: 84px; width: 380px; max-height:calc(100dvh - 108px); overflow-y:auto; max-width: calc(100vw - 24px); z-index: 70; background: var(--ws-bg); color: var(--ws-text); border: 1px solid var(--ws-border); border-radius: 16px; box-shadow: var(--ws-shadow-lg); animation: ws-in .15s ease; }
.ws-phone-head { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border-bottom: 1px solid var(--ws-border); font-size: 12px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--ws-muted); }
.ws-phone-icon-link { color: var(--ws-muted); display: inline-flex; }
.ws-phone-icon-link:hover { color: var(--ws-text); }
.ws-phone-setup { padding: 18px; display: grid; gap: 10px; justify-items: start; }
[data-ws-phone-body] { padding: 6px 18px 12px; max-height: 60vh; overflow: auto; }
.ws-phone-row { display: grid; gap: 6px; padding: 12px 0; border-bottom: 1px solid var(--ws-border); }
.ws-phone-row.is-inline { grid-template-columns: 1fr auto; align-items: center; }
.ws-phone-label { font-weight: 600; font-size: 14px; }
.ws-phone-segment { display: grid; grid-template-columns: 1fr 1fr; border: 1px solid var(--ws-border-strong); border-radius: 10px; overflow: hidden; }
.ws-phone-segment button { padding: 8px; background: transparent; border: 0; font: inherit; color: var(--ws-muted); cursor: pointer; }
.ws-phone-segment button[aria-checked="true"] { background: var(--ws-text); color: var(--ws-bg); }
.ws-switch { position: relative; display: inline-block; width: 44px; height: 24px; }
.ws-switch input { position: absolute; opacity: 0; inset: 0; margin: 0; cursor: pointer; z-index: 1; }
.ws-switch span { position: absolute; inset: 0; border-radius: 999px; background: var(--ws-border-strong); transition: background .15s; }
.ws-switch span::after { content: ""; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: var(--ws-shadow); transition: transform .15s; }
.ws-switch input:checked + span { background: #2563eb; }
.ws-switch input:checked + span::after { transform: translateX(20px); }
.ws-switch input:focus-visible + span { outline: 2px solid #2563eb; outline-offset: 2px; }
.ws-phone-subhead { font-size: 14px; margin: 14px 0 6px; }
.ws-phone-device { display: grid; grid-template-columns: 92px 1fr 28px; align-items: center; gap: 8px; padding: 4px 0; font-size: 14px; color: var(--ws-muted); }
.ws-phone-play { width: 28px; height: 28px; border-radius: 50%; border: 1px solid var(--ws-border-strong); background: transparent; color: var(--ws-text); font-size: 10px; cursor: pointer; }
.ws-phone-meter { display: grid; grid-template-columns: repeat(10, 1fr); gap: 3px; margin: 6px 0 2px 100px; margin-right: 36px; }
.ws-phone-meter i { height: 5px; border-radius: 2px; background: var(--ws-border-strong); }
.ws-phone-meter i.is-on { background: var(--ws-success); }
.ws-phone-dialer { display: grid; grid-template-columns: 1fr auto; gap: 10px; padding: 14px 18px; border-top: 1px solid var(--ws-border); background: var(--ws-surface); }
.ws-phone-dial { width: 46px; height: 42px; border: 0; border-radius: 12px; background: #2563eb; color: #fff; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
.ws-phone-dial:disabled { opacity: .5; cursor: default; }
.ws-phone-call { text-align: center; padding: 16px 0 12px; border-bottom: 1px solid var(--ws-border); }
.ws-phone-call-who { display: grid; gap: 2px; }
.ws-phone-call-who strong { font-size: 20px; }
.ws-phone-incoming { text-align: center; padding: 16px 0 14px; border-bottom: 1px solid var(--ws-border); background: linear-gradient(180deg, #ecfdf3, transparent); border-radius: 10px; animation: ws-phone-ring 1.2s ease-in-out infinite alternate; }
.ws-phone-incoming .ws-phone-call-actions { justify-content: center; margin-top: 12px; }
.ws-phone-incoming-label { font-size: 12px; font-weight: 700; color: var(--ws-success); text-transform: uppercase; letter-spacing: .06em; }
@keyframes ws-phone-ring { from { box-shadow: 0 0 0 0 rgba(22, 163, 74, .0); } to { box-shadow: 0 0 0 6px rgba(22, 163, 74, .15); } }
.ws-phone-call-who span { color: var(--ws-muted); font-size: 13px; }
.ws-phone-call-time { font-variant-numeric: tabular-nums; font-size: 13px; color: var(--ws-muted); margin: 6px 0 10px; }
.ws-phone-call-actions { display: flex; gap: 8px; justify-content: center; }
.ws-btn.is-danger { background: var(--ws-danger); border-color: var(--ws-danger); color: #fff; }
.ws-btn.is-active { background: var(--ws-text); color: var(--ws-bg); }
.ws-phone-keypad { display: grid; grid-template-columns: repeat(3, 56px); gap: 8px; justify-content: center; margin: 4px 0 12px; }
.ws-phone-keypad button { height: 44px; border-radius: 12px; border: 1px solid var(--ws-border); background: var(--ws-surface); font: inherit; font-size: 18px; cursor: pointer; }
@media (max-width: 520px) { .ws-phone-panel { position: fixed; left: 12px; right: 12px; top: 64px; width: auto; } }

.ws-outcome{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:6px 0 8px}
.ws-outcome-select,.ws-outcome-pill{font:inherit;font-size:12px;font-weight:600;border-radius:999px;padding:4px 10px;border:1px solid transparent;background:var(--cb-well,#f3f4f6);color:var(--cb-text,#374151);cursor:pointer;max-width:100%}
.ws-outcome-select:hover{border-color:var(--cb-line-2,#d1d5db)}
.ws-outcome.is-good .ws-outcome-select,.ws-outcome.is-good .ws-outcome-pill{background:var(--cb-up-soft,#dcfce7);color:var(--cb-up,#15803d)}
.ws-outcome.is-bad .ws-outcome-select,.ws-outcome.is-bad .ws-outcome-pill{background:var(--cb-down-soft,#fee2e2);color:var(--cb-down,#b42318)}
.ws-outcome.is-warn .ws-outcome-select,.ws-outcome.is-warn .ws-outcome-pill{background:#fef3c7;color:#92400e}
.ws-outcome.is-info .ws-outcome-select,.ws-outcome.is-info .ws-outcome-pill{background:var(--cb-primary-soft,#dbeafe);color:var(--cb-primary-ink,#1d4ed8)}
.ws-outcome.is-none .ws-outcome-select{border:1px dashed var(--cb-line-2,#d1d5db);background:transparent;color:var(--cb-muted,#6b7280)}
.ws-outcome-src{font-size:11px;color:var(--cb-muted,#6b7280);font-weight:600}
.ws-outcome-why{flex-basis:100%;margin:0;font-size:12px;color:var(--cb-muted,#6b7280)}
.ws-outcome.is-saving{opacity:.6}
.ws-after-call{position:fixed;right:20px;bottom:20px;z-index:1300;width:min(380px,calc(100vw - 24px));background:#fff;backdrop-filter:blur(24px);color:var(--cb-text,#111);border:1px solid var(--cb-rim,#e5e7eb);border-radius:20px;box-shadow:0 20px 50px rgba(0,0,0,.22);padding:16px}
body[data-theme=dark] .ws-after-call,html.dark .ws-after-call{background:#1b1f27;color:#f3f4f6}
.ws-after-call h3{margin:0 0 2px;font-size:15px}
.ws-after-call p{margin:0 0 10px;font-size:12px;color:var(--cb-muted,#6b7280)}
.ws-after-call .ws-chips{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px}
.ws-after-call .ws-chips button{font:inherit;font-size:12px;font-weight:600;border-radius:999px;padding:6px 10px;border:1px solid var(--cb-line,#e5e7eb);background:transparent;color:inherit;cursor:pointer}
.ws-after-call .ws-chips button.is-on{background:var(--cb-pill,#111);color:var(--cb-on-pill,#fff);border-color:transparent}
.ws-after-call .ws-chips button.is-ai{border-color:var(--cb-primary,#2563eb)}
.ws-after-call select,.ws-after-call input{width:100%;margin-bottom:8px}
.ws-after-call footer{display:flex;justify-content:flex-end;gap:8px}

.ws-incoming-card{position:fixed;top:18px;left:50%;transform:translateX(-50%);z-index:1400;width:min(420px,calc(100vw - 24px));padding:16px;border-radius:22px;background:#fff;color:var(--cb-text,#111);border:1px solid var(--cb-rim,#e5e7eb);box-shadow:0 24px 60px rgba(0,0,0,.28);animation:ws-ic-in .25s ease-out}
@keyframes ws-ic-in{from{opacity:0;transform:translate(-50%,-12px)}to{opacity:1;transform:translate(-50%,0)}}
body[data-theme=dark] .ws-incoming-card,html.dark .ws-incoming-card{background:#1b1f27;color:#f3f4f6}
.ws-ic-top{display:flex;align-items:center;gap:8px;margin-bottom:10px}.ws-ic-top small{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#16a34a}
.ws-ic-pulse{width:9px;height:9px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:ws-ic-pulse 1.2s infinite}
@keyframes ws-ic-pulse{to{box-shadow:0 0 0 10px rgba(34,197,94,0)}}
.ws-ic-who{display:flex;align-items:center;gap:12px}.ws-ic-who strong{display:block;font-size:18px}.ws-ic-who span{font-size:12.5px;color:var(--cb-muted,#6b7280)}
.ws-ic-avatar{flex:none;width:46px;height:46px;border-radius:50%;display:grid;place-items:center;font-weight:700;font-size:16px;background:var(--cb-pill,#111);color:var(--cb-on-pill,#fff)!important}.ws-ic-avatar.is-unknown{background:var(--cb-well,#f3f4f6);color:var(--cb-muted,#6b7280)!important}
.ws-ic-facts{display:grid;grid-template-columns:86px 1fr;gap:6px 10px;margin:14px 0 0;font-size:12.5px}.ws-ic-facts dt{color:var(--cb-muted,#6b7280);font-weight:600}.ws-ic-facts dd{margin:0}.ws-ic-facts small{color:var(--cb-muted,#6b7280)}
.ws-ic-muted{margin:12px 0 0;font-size:12.5px;color:var(--cb-muted,#6b7280)}
.ws-incoming-card footer{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:14px}
</style>

<style>
.ws-tab-count{display:inline-grid;place-items:center;min-width:18px;height:18px;margin-left:6px;padding:0 5px;border-radius:999px;background:#ef4444;color:#fff;font-size:11px;font-weight:700}
.ws-tabs.is-sub{border-bottom:0;padding-top:0}.ws-tabs.is-sub .ws-tab{font-size:12.5px}
.ws-convo-feed{padding:4px 0 24px}
.ws-convo-day{margin:18px 0 6px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--ws-muted,#6b7280)}
.ws-convo-item{border:1px solid var(--ws-border,#e5e7eb);border-radius:14px;margin-bottom:8px;background:var(--ws-surface,#fff);overflow:hidden}
.ws-convo-item[open]{box-shadow:0 10px 30px -18px rgba(15,23,42,.35)}
a.ws-convo-row{border:1px solid var(--ws-border,#e5e7eb);border-radius:14px;margin-bottom:8px;background:var(--ws-surface,#fff);color:inherit;text-decoration:none}
.ws-convo-row{display:grid;grid-template-columns:34px minmax(150px,230px) minmax(0,1fr) auto 72px;gap:12px;align-items:center;padding:11px 14px;cursor:pointer;list-style:none}
.ws-convo-row::-webkit-details-marker{display:none}
.ws-convo-row:hover{background:var(--ws-hover,rgba(15,23,42,.03))}
.ws-convo-icon{width:34px;height:34px;border-radius:11px;display:grid;place-items:center;background:#eef2ff;color:#4338ca}
.ws-convo-icon.is-call{background:#e0f2fe;color:#0369a1}.ws-convo-icon.is-missed{background:#fee2e2;color:#b91c1c}.ws-convo-icon.is-voicemail{background:#fef3c7;color:#92400e}.ws-convo-icon.is-text{background:#dcfce7;color:#15803d}.ws-convo-icon.is-email{background:#f3e8ff;color:#7e22ce}
.ws-convo-who{display:grid;min-width:0}.ws-convo-who b,.ws-convo-who small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ws-convo-who small{color:var(--ws-muted,#6b7280);font-size:12px}
.ws-convo-what{min-width:0;font-size:13.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ws-convo-snippet{display:block;color:var(--ws-muted,#6b7280);font-size:12.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ws-convo-meta{display:flex;gap:8px;align-items:center;justify-content:flex-end}
.ws-convo-time{text-align:right;font-size:12px;color:var(--ws-muted,#6b7280);font-variant-numeric:tabular-nums}
.ws-outcome-chip{display:inline-flex;border-radius:999px;padding:3px 9px;font-size:11.5px;font-weight:600;background:#f1f5f9;color:#334155;white-space:nowrap}
.ws-outcome-chip.is-good{background:#dcfce7;color:#15803d}.ws-outcome-chip.is-bad{background:#fee2e2;color:#b91c1c}.ws-outcome-chip.is-warn{background:#fef3c7;color:#92400e}.ws-outcome-chip.is-info{background:#dbeafe;color:#1d4ed8}
.ws-convo-detail{border-top:1px solid var(--ws-border,#e5e7eb);padding:12px 16px 16px 60px}
.ws-convo-actions{display:flex;gap:8px;margin-bottom:10px}
.ws-convo-detail .ws-call-card{display:block;border:0;padding:0;background:none}.ws-convo-detail .ws-event-head{display:none}.ws-convo-detail .ws-call-card>.ws-type-icon{display:none}
@media (max-width:760px){.ws-convo-row{grid-template-columns:34px minmax(0,1fr) auto}.ws-convo-what,.ws-convo-meta{display:none}.ws-convo-detail{padding-left:16px}}
</style>
