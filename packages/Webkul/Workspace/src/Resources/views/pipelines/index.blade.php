@extends('workspace::layouts.app')
@section('title', 'Pipelines & stages')
@section('content')
@php
    $current = $selected === 'new' ? null : $pipelines->firstWhere('id', (int) $selected);
    $editing = old('_pipeline_key') === ($current ? (string) $current->id : 'new');
    $stages = $editing
        ? collect(old('stages', []))
        : ($current?->stages->sortBy('sort_order')->values() ?? $templateStages ?? collect([['name' => 'New prospect', 'code' => 'new', 'probability' => 10], ['name' => 'Contacted', 'code' => 'contacted', 'probability' => 30], ['name' => 'Won', 'code' => 'won', 'probability' => 100], ['name' => 'Lost', 'code' => 'lost', 'probability' => 0]]));
    $typeOf = fn ($row) => $row->type ?? (in_array($row->code ?? '', ['won', 'lost']) ? $row->code : 'open');
@endphp
<div class="ws-page-head pl-head">
    <div>
        <h1 class="ws-page-title">Pipelines & stages</h1>
        <p class="ws-muted">Pick a pipeline to rename it, add, reorder or remove stages. Deals and their history are never lost.</p>
    </div>
    <a class="ws-btn" href="{{ route('admin.workspace.opportunities.index', $current ? ['pipeline' => $current->id] : []) }}">Open board</a>
</div>

@if ($errors->any())
    <div class="pl-errors" role="alert">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
@endif

<div class="pl-layout">
    <nav class="pl-list" aria-label="Pipelines">
        @foreach ($pipelines as $pipeline)
            @php
                $deals = $pipeline->stages->sum(fn ($s) => $stageCounts[$s->id] ?? 0);
            @endphp
            <a href="{{ route('admin.workspace.pipelines.index', ['pipeline' => $pipeline->id]) }}" class="pl-item {{ $current && $current->id === $pipeline->id ? 'is-active' : '' }}" @if ($current && $current->id === $pipeline->id) aria-current="page" @endif>
                <strong>{{ $pipeline->name }}</strong>
                <span>{{ $pipeline->stages->count() }} stages · {{ number_format($deals) }} {{ $deals === 1 ? 'deal' : 'deals' }}@if ($pipeline->is_default) · Default @endif</span>
                <span class="pl-strip" aria-hidden="true">@foreach ($pipeline->stages->sortBy('sort_order') as $s)<i class="is-{{ in_array($s->code, ['won', 'lost']) ? $s->code : 'open' }}"></i>@endforeach</span>
            </a>
        @endforeach
        <a href="{{ route('admin.workspace.pipelines.index', ['new' => 1]) }}" class="pl-item pl-new {{ ! $current ? 'is-active' : '' }}">+ New pipeline</a>
    </nav>

    <form method="POST" class="pl-editor" action="{{ $current ? route('admin.workspace.pipelines.update', $current->id) : route('admin.workspace.pipelines.store') }}" data-pipeline-editor>
        @csrf
        <input type="hidden" name="_pipeline_key" value="{{ $current ? $current->id : 'new' }}">
        @if ($current) @method('PUT') @endif

        <div class="pl-fields">
            <label class="pl-name">Pipeline name<input class="ws-input" name="name" required maxlength="100" placeholder="e.g. Seller leads" value="{{ $editing ? old('name') : ($current?->name ?? ($template ? $template['name'].' Sales' : '')) }}"></label>
            <label>Flag deals with no activity after<span class="pl-days"><input class="ws-input" name="rotten_days" type="number" required min="0" max="3650" value="{{ $editing ? old('rotten_days') : ($current?->rotten_days ?? 14) }}"> days</span></label>
        </div>

        <div class="pl-stages-head"><h2>Stages</h2><small>Drag to reorder. Win % sets each stage's weighted pipeline value.</small></div>
        <ol class="pl-stages" data-stage-rows>
            @foreach ($stages as $stage)
                @php
                    $row = (object) (is_array($stage) ? $stage : $stage->toArray());
                    $type = $typeOf($row);
                    $count = isset($row->id) ? ($stageCounts[$row->id] ?? 0) : 0;
                @endphp
                <li class="pl-stage is-{{ $type }}" data-stage-row>
                    <span class="pl-grip" title="Drag to reorder" aria-hidden="true">⋮⋮</span>
                    <input type="hidden" data-field="id" value="{{ $row->id ?? '' }}">
                    <input class="pl-stage-name" data-field="name" required maxlength="100" value="{{ $row->name }}" aria-label="Stage name">
                    @if (isset($row->id))
                        <input type="hidden" data-field="type" value="{{ $type }}"><span class="pl-type is-{{ $type }}">{{ $type === 'open' ? 'Open' : ($type === 'won' ? 'Won' : 'Lost') }}</span>
                    @else
                        <select class="pl-type-select" data-field="type" aria-label="Stage type">@foreach (['open' => 'Open', 'won' => 'Won', 'lost' => 'Lost'] as $value => $label)<option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>@endforeach</select>
                    @endif
                    <label class="pl-prob"><input type="number" data-field="probability" min="0" max="100" required value="{{ $type === 'won' ? 100 : ($type === 'lost' ? 0 : $row->probability) }}" @readonly($type !== 'open') aria-label="Win probability">%</label>
                    <span class="pl-count" title="Deals in this stage">{{ $count ? number_format($count).' '.($count === 1 ? 'deal' : 'deals') : '' }}</span>
                    <span class="pl-move"><button type="button" data-stage-up aria-label="Move up">↑</button><button type="button" data-stage-down aria-label="Move down">↓</button></span>
                    <button type="button" class="pl-remove" data-stage-remove aria-label="Remove stage" @if ($count) disabled title="Move its {{ $count }} deals first" @endif>✕</button>
                </li>
            @endforeach
        </ol>
        <button class="pl-add" type="button" data-stage-add>+ Add stage</button>

        <footer class="pl-foot">
            <small>Every pipeline needs at least one open stage, one Won and one Lost.</small>
            <button class="ws-btn is-primary" type="submit">{{ $current ? 'Save changes' : 'Create pipeline' }}</button>
        </footer>
    </form>
</div>

@php
    $stageName = function (int $id) use ($pipelines) {
        foreach ($pipelines as $p) { if ($s = $p->stages->firstWhere('id', $id)) { return $p->name.' → '.$s->name; } }
        return 'A removed stage';
    };
@endphp
<section class="pl-rules" id="move-rules">
    <div class="pl-rules-head"><h2>Move rules</h2><small>When a deal lands in a stage, move it to a stage in another pipeline. For example: AI agents → Appointment booked goes to SMB sales → Discovery call. Rules act only on deals that land there after you save; deals already sitting in a stage stay put.</small></div>
    @forelse ($rules as $rule)
        <div class="pl-rule {{ $rule->active ? '' : 'is-paused' }}">
            <span class="pl-rule-from">{{ $stageName($rule->from_stage_id) }}</span><span aria-hidden="true">⟶</span><span class="pl-rule-to">{{ $stageName($rule->to_stage_id) }}</span>
            <small>{{ $rule->active ? 'On' : 'Paused' }} · moved {{ $rule->moved }}</small>
            <span class="ws-spacer"></span>
            <form method="POST" action="{{ route('admin.workspace.pipelines.rules.toggle', $rule->id) }}">@csrf<button class="ws-btn is-sm">{{ $rule->active ? 'Pause' : 'Turn on' }}</button></form>
            <form method="POST" action="{{ route('admin.workspace.pipelines.rules.delete', $rule->id) }}" data-ws-confirm="Remove this move rule? Deals it already moved stay where they are.">@csrf @method('DELETE')<button class="ws-btn is-sm is-ghost">Remove</button></form>
        </div>
    @empty
        <p class="ws-muted">No move rules yet.</p>
    @endforelse
    @if ($pipelines->count() > 1)
    <form method="POST" action="{{ route('admin.workspace.pipelines.rules.store') }}" class="pl-rule-form">@csrf
        <label>When a deal lands in<select class="ws-select" name="from_stage_id" required><option value="">Pick a stage</option>@foreach ($pipelines as $p)<optgroup label="{{ $p->name }}">@foreach ($p->stages as $s)<option value="{{ $s->id }}" @selected(old('from_stage_id') == $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>
        <label>Move it to<select class="ws-select" name="to_stage_id" required><option value="">Pick a stage</option>@foreach ($pipelines as $p)<optgroup label="{{ $p->name }}">@foreach ($p->stages as $s)<option value="{{ $s->id }}" @selected(old('to_stage_id') == $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>
        <button class="ws-btn is-primary">Add rule</button>
    </form>
    @else
        <p class="ws-muted">Create a second pipeline to add move rules.</p>
    @endif
</section>

<template id="new-stage-row"><li class="pl-stage is-open is-new" data-stage-row><span class="pl-grip" aria-hidden="true">⋮⋮</span><input class="pl-stage-name" data-field="name" required maxlength="100" placeholder="Stage name" aria-label="Stage name"><select class="pl-type-select" data-field="type" aria-label="Stage type"><option value="open">Open</option><option value="won">Won</option><option value="lost">Lost</option></select><label class="pl-prob"><input type="number" data-field="probability" min="0" max="100" required value="20" aria-label="Win probability">%</label><span class="pl-count"></span><span class="pl-move"><button type="button" data-stage-up aria-label="Move up">↑</button><button type="button" data-stage-down aria-label="Move down">↓</button></span><button type="button" class="pl-remove" data-stage-remove aria-label="Remove stage">✕</button></li></template>

<style>
.pl-rules{margin-top:16px;padding:20px;border-radius:20px;background:var(--cb-glass,#fff);border:1px solid var(--cb-line,#e5e7eb)}
.pl-rules-head{display:grid;gap:4px;margin-bottom:12px}.pl-rules-head h2{margin:0;font-size:15px}.pl-rules-head small{color:var(--cb-muted,#6b7280);max-width:760px}
.pl-rule{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 12px;border-radius:14px;border:1px solid var(--cb-line,#e5e7eb);margin-bottom:6px;font-size:13.5px}
.pl-rule.is-paused{opacity:.6}.pl-rule-from,.pl-rule-to{font-weight:600}.pl-rule small{color:var(--cb-muted,#6b7280)}
.pl-rule-form{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.pl-rule-form label{display:grid;gap:5px;font-size:12px;font-weight:600;color:var(--cb-muted,#6b7280);min-width:220px}
.pl-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}
.pl-errors{margin:12px 0;padding:10px 14px;border-radius:14px;background:#fee2e2;color:#991b1b;font-size:13px}.pl-errors p{margin:2px 0}
.pl-layout{display:grid;grid-template-columns:280px minmax(0,1fr);gap:16px;align-items:start;margin-top:16px}
.pl-list{display:grid;gap:6px;padding:8px;border-radius:20px;background:var(--cb-glass,#fff);border:1px solid var(--cb-line,#e5e7eb);position:sticky;top:12px}
.pl-item{display:grid;gap:3px;padding:11px 12px;border-radius:14px;color:inherit;text-decoration:none;border:1px solid transparent}
.pl-item:hover{background:var(--cb-well,#f3f4f6)}.pl-item.is-active{background:var(--cb-well,#f3f4f6);border-color:var(--cb-line-2,#d1d5db)}
.pl-item strong{font-size:13.5px}.pl-item span{font-size:11.5px;color:var(--cb-muted,#6b7280)}
.pl-strip{display:flex!important;gap:2px;margin-top:4px}.pl-strip i{flex:1;height:4px;border-radius:2px;background:#93c5fd}.pl-strip i.is-won{background:#22c55e}.pl-strip i.is-lost{background:#f87171}
.pl-new{font-weight:600;font-size:13px;color:var(--cb-text,#111)}
.pl-editor{padding:20px;border-radius:20px;background:var(--cb-glass,#fff);border:1px solid var(--cb-line,#e5e7eb)}
.pl-fields{display:flex;flex-wrap:wrap;gap:14px;margin-bottom:18px}.pl-fields label{display:grid;gap:5px;font-size:12px;font-weight:600;color:var(--cb-muted,#6b7280)}
.pl-name{flex:1;min-width:240px}.pl-name input{font-size:16px;font-weight:600}
.pl-days{display:flex;align-items:center;gap:6px;color:var(--cb-text,#111);font-weight:500}.pl-days input{width:80px}
.pl-stages-head{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin-bottom:8px}.pl-stages-head h2{margin:0;font-size:15px}.pl-stages-head small{color:var(--cb-muted,#6b7280);font-size:12px}
.pl-stages{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.pl-stage{display:flex;align-items:center;gap:10px;padding:8px 10px 8px 6px;border-radius:14px;border:1px solid var(--cb-line,#e5e7eb);background:var(--cb-surface,#fff);border-left:4px solid #93c5fd}
.pl-stage.is-won{border-left-color:#22c55e}.pl-stage.is-lost{border-left-color:#f87171}.pl-stage.is-dragging{opacity:.4}.pl-stage.is-over{box-shadow:0 -2px 0 var(--cb-primary,#2563eb)}
.pl-grip{cursor:grab;color:var(--cb-muted,#9ca3af);font-size:13px;letter-spacing:-3px;padding:0 4px;user-select:none}
.pl-stage-name{flex:1;min-width:120px;border:1px solid transparent;background:transparent;border-radius:9px;padding:7px 9px;font:inherit;font-size:14px;font-weight:600;color:inherit}
.pl-stage-name:hover{border-color:var(--cb-line,#e5e7eb)}.pl-stage-name:focus{outline:0;border-color:var(--cb-primary,#2563eb);background:var(--cb-surface,#fff)}
.pl-type{font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;background:#dbeafe;color:#1d4ed8}.pl-type.is-won{background:#dcfce7;color:#15803d}.pl-type.is-lost{background:#fee2e2;color:#b91c1c}
.pl-type-select{font:inherit;font-size:12px;border:1px solid var(--cb-line,#e5e7eb);border-radius:999px;padding:4px 8px;background:transparent;color:inherit}
.pl-prob{display:flex;align-items:center;gap:3px;font-size:12px;color:var(--cb-muted,#6b7280)}.pl-prob input[readonly]{opacity:.55}.pl-prob input{width:52px;font:inherit;font-size:13px;text-align:right;border:1px solid var(--cb-line,#e5e7eb);border-radius:9px;padding:5px 6px;background:transparent;color:var(--cb-text,#111)}
.pl-count{min-width:62px;text-align:right;font-size:11.5px;color:var(--cb-muted,#6b7280)}
.pl-move button,.pl-remove{border:0;background:none;cursor:pointer;color:var(--cb-muted,#6b7280);font-size:13px;padding:5px 6px;border-radius:8px}
.pl-move button:hover,.pl-remove:hover{background:var(--cb-well,#f3f4f6);color:var(--cb-text,#111)}.pl-remove:disabled{opacity:.3;cursor:not-allowed}
.pl-add{margin-top:8px;width:100%;padding:10px;border-radius:14px;border:1px dashed var(--cb-line-2,#d1d5db);background:transparent;font:inherit;font-size:13px;font-weight:600;color:var(--cb-muted,#6b7280);cursor:pointer}.pl-add:hover{color:var(--cb-text,#111);border-color:var(--cb-text,#111)}
.pl-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:18px;padding-top:14px;border-top:1px solid var(--cb-line,#e5e7eb)}.pl-foot small{color:var(--cb-muted,#6b7280)}
@media(max-width:860px){.pl-layout{grid-template-columns:1fr}.pl-list{position:static}.pl-move{display:none}.pl-count{display:none}}
</style>
<script>
document.querySelectorAll('[data-pipeline-editor]').forEach(form => {
    const rows = form.querySelector('[data-stage-rows]');
    const number = () => rows.querySelectorAll('[data-stage-row]').forEach((row, index) => {
        row.querySelectorAll('[data-field]').forEach(input => { input.name = `stages[${index}][${input.dataset.field}]`; if (input.dataset.field === 'id') input.disabled = ! input.value; });
        const type = row.querySelector('[data-field="type"]');
        const kind = type ? type.value : 'open', prob = row.querySelector('[data-field="probability"]');
        row.classList.remove('is-open', 'is-won', 'is-lost'); row.classList.add('is-' + kind);
        prob.readOnly = kind !== 'open'; if (kind === 'won') prob.value = 100; if (kind === 'lost') prob.value = 0;
    });
    form.addEventListener('click', event => {
        const button = event.target.closest('button'); if (! button) return;
        const row = button.closest('[data-stage-row]');
        if (button.hasAttribute('data-stage-add')) {
            rows.append(document.querySelector('#new-stage-row').content.cloneNode(true));
            // New stages go above Won / Lost so the outcomes stay last.
            const added = rows.lastElementChild, firstOutcome = [...rows.children].find(r => ! r.classList.contains('is-open') && r !== added);
            if (firstOutcome) rows.insertBefore(added, firstOutcome);
            added.querySelector('input').focus();
        }
        if (row && button.hasAttribute('data-stage-remove')) row.remove();
        if (row && button.hasAttribute('data-stage-up') && row.previousElementSibling) rows.insertBefore(row, row.previousElementSibling);
        if (row && button.hasAttribute('data-stage-down') && row.nextElementSibling) rows.insertBefore(row.nextElementSibling, row);
        number();
    });
    form.addEventListener('change', event => { if (event.target.matches('[data-field="type"]')) number(); });
    let dragged = null;
    rows.addEventListener('pointerdown', e => { const row = e.target.closest('[data-stage-row]'); if (row) row.draggable = !! e.target.closest('.pl-grip'); });
    rows.addEventListener('dragstart', e => { dragged = e.target.closest('[data-stage-row]'); dragged?.classList.add('is-dragging'); });
    rows.addEventListener('dragover', e => { e.preventDefault(); const over = e.target.closest('[data-stage-row]'); rows.querySelectorAll('.is-over').forEach(r => r.classList.remove('is-over')); if (over && over !== dragged) over.classList.add('is-over'); });
    rows.addEventListener('drop', e => { e.preventDefault(); const over = e.target.closest('[data-stage-row]'); if (dragged && over && over !== dragged) rows.insertBefore(dragged, over); number(); });
    rows.addEventListener('dragend', () => { if (dragged) dragged.draggable = false; dragged?.classList.remove('is-dragging'); rows.querySelectorAll('.is-over').forEach(r => r.classList.remove('is-over')); dragged = null; });
    number();
});
</script>
@endsection
