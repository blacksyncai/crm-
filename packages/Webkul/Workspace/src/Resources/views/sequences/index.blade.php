@extends('workspace::layouts.app')
@section('title', 'Follow-ups')
@section('content')
@php
    $canEdit = bouncer()->hasPermission('workspace.edit');
    $isNew = $editing === 'new';
    $seq = is_object($editing) ? $editing : null;
    $steps = old('steps', $seq?->steps ?? [
        ['type' => 'sms', 'wait_days' => 0, 'wait_hours' => 0, 'subject' => '', 'body' => 'Hi {first_name}, this is {my_first_name} with {business}. Thanks for reaching out! When is a good time to talk? Reply STOP to opt out.'],
        ['type' => 'email', 'wait_days' => 1, 'wait_hours' => 0, 'subject' => 'Following up, {first_name}', 'body' => "Hi {first_name},\n\nJust following up on my text. Happy to answer any questions or set up a quick call.\n\n{my_name}\n{business}"],
        ['type' => 'task', 'wait_days' => 2, 'wait_hours' => 0, 'subject' => '', 'body' => 'Call {first_name} at {company}'],
    ]);
    $stageLabel = fn ($id) => ($s = $stages->firstWhere('id', $id)) ? ($pipelines->firstWhere('id', $s->lead_pipeline_id)?->name.' → '.$s->name) : null;
    $statusPill = ['draft' => ['Draft', ''], 'active' => ['On', 'is-ok'], 'paused' => ['Paused', 'is-warn']];
@endphp
<div class="ws-page-head fu-head">
    <div><h1>Follow-ups</h1><p class="ws-muted">Timed texts, emails and reminders for a lead. Each stops by itself when the lead replies, opts out or the deal closes. Texts and emails only go out 8am to 8pm.</p></div>
    @if ($canEdit)<a class="ws-btn is-primary" href="{{ route('admin.workspace.sequences.index', ['edit' => 'new']) }}">New follow-up</a>@endif
</div>

@if ($errors->any())<div class="fu-errors">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif

<div class="fu-layout {{ $editing ? 'is-editing' : '' }}">
    <aside class="fu-list">
        @forelse ($sequences as $s)
            <a href="{{ route('admin.workspace.sequences.index', ['edit' => $s->id]) }}" class="fu-item {{ $seq?->id === $s->id ? 'is-active' : '' }}">
                <span class="fu-item-top"><strong>{{ $s->title }}</strong><span class="ws-badge {{ $statusPill[$s->status][1] ?? '' }}">{{ $statusPill[$s->status][0] ?? $s->status }}</span></span>
                <span class="fu-dots">@foreach ($s->steps as $st)<i class="is-{{ $st['type'] }}" title="{{ \Webkul\Workspace\Platform\Sequences::TYPES[$st['type']] }}"></i>@endforeach</span>
                <small>{{ count($s->steps) }} steps · {{ $s->active }} running · {{ $s->done }} finished @if ($s->trigger_stage_id && $stageLabel($s->trigger_stage_id)) · starts at {{ $stageLabel($s->trigger_stage_id) }}@endif</small>
            </a>
        @empty
            <div class="fu-empty"><strong>No follow-ups yet</strong><p>Build one once, like "New lead: text now, email tomorrow, call in 2 days", then add leads from their card or start it when a deal lands in a stage.</p></div>
        @endforelse
    </aside>

    @if ($editing)
    <section class="fu-editor">
        <a class="fu-back" href="{{ route('admin.workspace.sequences.index') }}">‹ All follow-ups</a>
        @if (! $texting || ! $mailbox)
            <div class="fu-warn">
                @if (! $texting)<p>Text steps need your Twilio number. <a href="{{ route('admin.workspace.texting.index') }}">Connect texting</a></p>@endif
                @if (! $mailbox)<p>Email steps send from your connected mailbox. <a href="{{ route('admin.workspace.mailboxes.index') }}">Connect Gmail or Outlook</a></p>@endif
            </div>
        @endif
        <form method="POST" action="{{ $seq ? route('admin.workspace.sequences.update', $seq->id) : route('admin.workspace.sequences.store') }}" data-fu-form>
            @csrf @if ($seq) @method('PUT') @endif
            <div class="fu-fields">
                <label class="fu-name">Name<input class="ws-input" name="title" required maxlength="120" value="{{ old('title', $seq?->title ?? 'New lead follow-up') }}" @disabled(! $canEdit)></label>
                <label>Start automatically when a deal lands in
                    <select class="ws-select" name="trigger_stage_id" @disabled(! $canEdit)><option value="">Only when I add a lead</option>
                        @foreach ($pipelines as $p)<optgroup label="{{ $p->name }}">@foreach ($stages->where('lead_pipeline_id', $p->id) as $st)<option value="{{ $st->id }}" @selected((int) old('trigger_stage_id', $seq?->trigger_stage_id) === $st->id)>{{ $st->name }}</option>@endforeach</optgroup>@endforeach
                    </select></label>
            </div>
            <p class="ws-help">Fields fill in per lead: <code>{first_name}</code> <code>{company}</code> <code>{my_name}</code> <code>{my_first_name}</code> <code>{business}</code>. A field we don't have is left out, never guessed.</p>

            <ol class="fu-steps" data-fu-steps>
                @foreach ($steps as $i => $st)
                    @include('workspace::sequences._step', ['i' => $i, 'st' => $st, 'canEdit' => $canEdit])
                @endforeach
            </ol>
            @if ($canEdit)
                <div class="fu-add" role="group" aria-label="Add a step"><span>Add step</span>
                    @foreach (\Webkul\Workspace\Platform\Sequences::TYPES as $type => $label)<button type="button" class="ws-btn is-sm" data-fu-add="{{ $type }}">+ {{ $label }}</button>@endforeach
                </div>
                <footer class="fu-foot">
                    <button class="ws-btn is-primary">{{ $seq ? 'Save changes' : 'Save as draft' }}</button>
                    @if ($isNew)<small>New follow-ups start as drafts. Nothing sends until you turn it on.</small>@endif
                </footer>
            @endif
        </form>

        @if ($seq && $canEdit)
            <div class="fu-status">
                @if ($seq->status === 'active')
                    <form method="POST" action="{{ route('admin.workspace.sequences.status', $seq->id) }}">@csrf<input type="hidden" name="status" value="paused"><button class="ws-btn">Pause</button></form>
                    <span class="ws-muted">On. {{ $seq->active }} lead{{ $seq->active === 1 ? '' : 's' }} running.</span>
                @else
                    <form method="POST" action="{{ route('admin.workspace.sequences.status', $seq->id) }}" data-ws-confirm="Turn on “{{ $seq->title }}”? Its texts and emails will send automatically to leads you add{{ $seq->trigger_stage_id ? ' and to deals that land in '.$stageLabel($seq->trigger_stage_id) : '' }}. Deals already in that stage are not added.">@csrf<input type="hidden" name="status" value="active"><button class="ws-btn is-primary">Turn on</button></form>
                    <span class="ws-muted">{{ $seq->status === 'paused' ? 'Paused: running leads wait where they are.' : 'Draft: nothing sends yet.' }}</span>
                @endif
                <span class="ws-spacer"></span>
                <form method="POST" action="{{ route('admin.workspace.sequences.delete', $seq->id) }}" data-ws-confirm="Remove “{{ $seq->title }}”? Leads on it stop getting steps.">@csrf @method('DELETE')<button class="ws-btn is-ghost">Remove</button></form>
            </div>

            <h2 class="fu-sub">Leads on this follow-up</h2>
            @forelse ($runs as $run)
                @php $d = json_decode((string) $run->data, true) ?: []; @endphp
                <div class="fu-run">
                    <a href="{{ route('admin.workspace.leads.view', $run->organization_id) }}"><strong>{{ $run->name ?? 'Lead #'.$run->organization_id }}</strong></a>
                    <span class="ws-badge {{ $run->status === 'active' ? 'is-ok' : '' }}">{{ ['active' => 'Running', 'done' => 'Finished', 'stopped' => 'Stopped'][$run->status] ?? $run->status }}</span>
                    <small>Step {{ min(($d['step'] ?? 0) + 1, count($seq->steps)) }} of {{ count($seq->steps) }}@if ($run->status === 'active' && $run->due_at) · next {{ \Carbon\Carbon::parse($run->due_at)->diffForHumans() }}@endif @if (! empty($d['stop_reason'])) · {{ $d['stop_reason'] }}@endif</small>
                    <span class="ws-spacer"></span>
                    @if ($run->status === 'active')<form method="POST" action="{{ route('admin.workspace.sequences.stop', $run->id) }}">@csrf<button class="ws-btn is-sm is-ghost">Stop</button></form>@endif
                </div>
            @empty
                <p class="ws-muted">No leads yet. Add one from a lead's card (Follow-ups), {{ $seq->trigger_stage_id ? 'or move a deal into the trigger stage' : 'or pick a trigger stage above' }}.</p>
            @endforelse
        @endif
    </section>
    @endif
</div>

<template id="fu-step-template">@include('workspace::sequences._step', ['i' => '__I__', 'st' => ['type' => '__TYPE__', 'wait_days' => 1, 'wait_hours' => 0, 'subject' => '', 'body' => ''], 'canEdit' => true])</template>

<style>
.fu-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}.fu-head p{max-width:720px}
.fu-errors{margin:12px 0;padding:10px 14px;border-radius:14px;background:#fee2e2;color:#991b1b;font-size:13px}.fu-errors p{margin:2px 0}
.fu-layout{display:grid;grid-template-columns:320px minmax(0,1fr);gap:16px;align-items:start;margin-top:16px}.fu-layout:not(.is-editing){grid-template-columns:minmax(0,640px)}
.fu-list{display:grid;gap:6px;padding:8px;border-radius:20px;background:var(--cb-glass,#fff);border:1px solid var(--cb-line,#e5e7eb)}
.fu-item{display:grid;gap:6px;padding:12px;border-radius:14px;color:inherit;text-decoration:none;border:1px solid transparent}.fu-item:hover,.fu-item.is-active{background:var(--cb-well,#f3f4f6)}.fu-item.is-active{border-color:var(--cb-line-2,#d1d5db)}
.fu-item-top{display:flex;justify-content:space-between;gap:8px;align-items:center}.fu-item small{color:var(--cb-muted,#6b7280);font-size:11.5px}
.fu-dots{display:flex;gap:3px}.fu-dots i{width:18px;height:5px;border-radius:3px;background:#94a3b8}.fu-dots i.is-sms{background:#e8590c}.fu-dots i.is-email{background:#3b82f6}.fu-dots i.is-task{background:#94a3b8}
.fu-empty{padding:18px}.fu-empty p{color:var(--cb-muted,#6b7280);font-size:13px}
.fu-editor{padding:20px;border-radius:20px;background:var(--cb-glass,#fff);border:1px solid var(--cb-line,#e5e7eb)}
.fu-warn{padding:10px 14px;border-radius:14px;background:#fff7ed;color:#9a3412;font-size:13px;margin-bottom:14px}.fu-warn p{margin:2px 0}
.fu-fields{display:flex;gap:14px;flex-wrap:wrap}.fu-fields label{display:grid;gap:5px;font-size:12px;font-weight:600;color:var(--cb-muted,#6b7280);min-width:240px}.fu-name{flex:1}.fu-name input{font-size:16px;font-weight:600}
.fu-steps{list-style:none;margin:14px 0 0;padding:0;display:grid;gap:0}
.fu-step{position:relative;padding:0 0 14px 34px}.fu-step::before{content:"";position:absolute;left:12px;top:30px;bottom:0;width:2px;background:var(--cb-line,#e5e7eb)}.fu-step:last-child::before{display:none}
.fu-step-icon{position:absolute;left:0;top:10px;width:26px;height:26px;border-radius:50%;display:grid;place-items:center;font-size:12px;font-weight:700;color:#fff;background:#94a3b8}
.fu-step.is-sms .fu-step-icon{background:#e8590c}.fu-step.is-email .fu-step-icon{background:#3b82f6}
.fu-wait{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--cb-muted,#6b7280);margin:0 0 6px}.fu-wait input{width:56px}
.fu-card{border:1px solid var(--cb-line,#e5e7eb);border-radius:14px;padding:12px;background:var(--cb-surface,#fff);display:grid;gap:8px}
.fu-card-head{display:flex;align-items:center;gap:8px}.fu-card-head strong{font-size:13px}.fu-card-head .ws-spacer{flex:1}
.fu-card button.fu-x{border:0;background:none;color:var(--cb-muted,#6b7280);cursor:pointer;font-size:12px;padding:4px 6px;border-radius:8px}.fu-card button.fu-x:hover{background:var(--cb-well,#f3f4f6)}
.fu-count{font-size:11px;color:var(--cb-muted,#6b7280)}
.fu-add{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:4px 0 0 34px;font-size:12px;color:var(--cb-muted,#6b7280)}
.fu-foot{display:flex;align-items:center;gap:12px;margin-top:16px;padding-top:14px;border-top:1px solid var(--cb-line,#e5e7eb)}.fu-foot small{color:var(--cb-muted,#6b7280)}
.fu-status{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:16px;padding:12px;border-radius:14px;background:var(--cb-well,#f3f4f6)}
.fu-sub{font-size:14px;margin:20px 0 8px}.fu-run{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:9px 0;border-bottom:1px solid var(--cb-line,#e5e7eb);font-size:13px}.fu-run small{color:var(--cb-muted,#6b7280)}.fu-run a{color:inherit}
@media(max-width:900px){.fu-layout,.fu-layout.is-editing{grid-template-columns:1fr}.fu-layout.is-editing .fu-list{display:none}.fu-back{display:inline-block}}
.fu-back{display:none;margin:0 0 12px;font-size:13px;font-weight:600;color:var(--cb-muted,#5b6670);text-decoration:none}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-fu-form]'); if (!form) return;
    const list = form.querySelector('[data-fu-steps]'), tpl = document.getElementById('fu-step-template').innerHTML;
    const labels = { sms: 'Text', email: 'Email', task: 'Task for me' };
    const renumber = () => [...list.children].forEach((li, n) => {
        li.querySelector('.fu-step-icon').textContent = n + 1;
        li.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/steps\[[^\]]*\]/, 'steps[' + n + ']'));
        const w = li.querySelector('.fu-wait-label'); if (w) w.textContent = n === 0 ? 'Wait after they are added' : 'Wait after the step before';
    });
    const count = box => { const out = box.closest('.fu-card').querySelector('.fu-count'); if (out) out.textContent = box.value.length + ' characters' + (box.dataset.sms ? ' · ' + Math.max(1, Math.ceil(box.value.length / (box.value.length > 160 ? 153 : 160))) + ' text(s)' : ''); };
    form.addEventListener('click', e => {
        const add = e.target.closest('[data-fu-add]');
        if (add) { const type = add.dataset.fuAdd; list.insertAdjacentHTML('beforeend', tpl.replaceAll('__I__', list.children.length).replaceAll('__TYPE__', type)); const li = list.lastElementChild; li.className = 'fu-step is-' + type; li.querySelector('[data-fu-type]').value = type; li.querySelector('.fu-card-head strong').textContent = labels[type]; li.querySelector('.fu-subject').hidden = type !== 'email'; if (type === 'sms') li.querySelector('textarea').dataset.sms = '1'; renumber(); li.querySelector('textarea').focus(); }
        const x = e.target.closest('[data-fu-remove]'); if (x) { x.closest('.fu-step').remove(); renumber(); }
        const up = e.target.closest('[data-fu-up]'); if (up) { const li = up.closest('.fu-step'); if (li.previousElementSibling) list.insertBefore(li, li.previousElementSibling); renumber(); }
    });
    form.addEventListener('input', e => { if (e.target.matches('.fu-card textarea')) count(e.target); });
    list.querySelectorAll('.fu-card textarea').forEach(count); renumber();
});
</script>
@endsection
