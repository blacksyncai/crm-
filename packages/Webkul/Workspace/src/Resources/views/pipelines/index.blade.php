@extends('workspace::layouts.app')
@section('title', 'Pipelines & stages')
@section('content')
<div class="ws-page-head"><h1 class="ws-page-title">Pipelines & stages</h1><p class="ws-muted">Create pipelines and arrange their stages. Opportunity records and stage history stay intact.</p><a class="ws-btn" href="{{ route('admin.workspace.opportunities.index') }}">Back to pipeline</a></div>
@if($errors->any())<div class="ws-panel" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
@foreach($pipelines->concat([null]) as $pipeline)
@php $editing = old('_pipeline_key') === ($pipeline ? (string)$pipeline->id : 'new'); @endphp
<details class="ws-panel" style="margin:20px 0;padding:20px" id="{{ $pipeline ? 'pipeline-'.$pipeline->id : 'new-pipeline' }}" @if($editing || !$pipeline || request('pipeline') == $pipeline->id) open @endif>
<summary style="cursor:pointer;font-size:20px;font-weight:600">{{ $pipeline?->name ?? 'New pipeline' }}</summary>
<form method="POST" action="{{ $pipeline ? route('admin.workspace.pipelines.update',$pipeline->id) : route('admin.workspace.pipelines.store') }}" data-pipeline-editor>
@csrf <input type="hidden" name="_pipeline_key" value="{{ $pipeline ? $pipeline->id : 'new' }}"> @if($pipeline) @method('PUT') @endif
<div style="display:flex;flex-wrap:wrap;gap:16px;margin:20px 0"><label>Pipeline name<input class="ws-input" name="name" required maxlength="100" value="{{ $editing ? old('name') : ($pipeline?->name ?? ($template ? $template['name'].' Sales' : '')) }}"></label><label>Follow-up warning after (days)<input class="ws-input" name="rotten_days" type="number" required min="0" max="3650" value="{{ $editing ? old('rotten_days') : ($pipeline?->rotten_days ?? 14) }}"></label></div>
<p class="ws-muted">Each pipeline needs open stages, one Won outcome and one Lost outcome. Percentages determine weighted pipeline value. Stages with opportunities or history cannot be removed.</p>
<div data-stage-rows>
@foreach(($editing ? collect(old('stages', [])) : ($pipeline?->stages ?? $templateStages ?? collect([['name'=>'New prospect','code'=>'new','probability'=>10],['name'=>'Won','code'=>'won','probability'=>100],['name'=>'Lost','code'=>'lost','probability'=>0]]))) as $stage)
@php $row = (object)(is_array($stage)?$stage:$stage->toArray()); $type=$row->type ?? (in_array($row->code ?? '',['won','lost'])?$row->code:'open'); @endphp
<div data-stage-row style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin:12px 0">
<input type="hidden" data-field="id" value="{{ $row->id ?? '' }}">
<label style="flex:1;min-width:150px">Stage name<input class="ws-input" data-field="name" required maxlength="100" value="{{ $row->name }}"></label>
<label>Type @if(isset($row->id))<input type="hidden" data-field="type" value="{{ $type }}"><select class="ws-select" disabled><option>{{ ucfirst($type) }}</option></select>@else<select class="ws-select" data-field="type">@foreach(['open','won','lost'] as $option)<option value="{{ $option }}" @selected($type===$option)>{{ ucfirst($option) }}</option>@endforeach</select>@endif</label>
<label>Probability %<input class="ws-input" style="width:100px" type="number" data-field="probability" min="0" max="100" required value="{{ $row->probability }}"></label>
<button class="ws-btn is-sm" type="button" data-stage-up aria-label="Move stage up">↑</button><button class="ws-btn is-sm" type="button" data-stage-down aria-label="Move stage down">↓</button><button class="ws-btn is-sm" type="button" data-stage-remove>Remove</button>
</div>
@endforeach
</div>
<button class="ws-btn" type="button" data-stage-add>+ Add stage</button> <button class="ws-btn is-primary" type="submit">{{ $pipeline ? 'Save pipeline' : 'Create pipeline' }}</button>
</form></details>
@endforeach
<template id="new-stage-row"><div data-stage-row style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin:12px 0"><label style="flex:1;min-width:150px">Stage name<input class="ws-input" data-field="name" required maxlength="100"></label><label>Type<select class="ws-select" data-field="type"><option value="open">Open</option><option value="won">Won</option><option value="lost">Lost</option></select></label><label>Probability %<input class="ws-input" style="width:100px" type="number" data-field="probability" min="0" max="100" required value="10"></label><button class="ws-btn is-sm" type="button" data-stage-up aria-label="Move stage up">↑</button><button class="ws-btn is-sm" type="button" data-stage-down aria-label="Move stage down">↓</button><button class="ws-btn is-sm" type="button" data-stage-remove>Remove</button></div></template>
<script>
document.querySelectorAll('[data-pipeline-editor]').forEach(form=>{
 const rows=form.querySelector('[data-stage-rows]');
 const number=()=>rows.querySelectorAll('[data-stage-row]').forEach((row,index)=>row.querySelectorAll('[data-field]').forEach(input=>{input.name=`stages[${index}][${input.dataset.field}]`; if(input.dataset.field==='id')input.disabled=!input.value}));
 form.addEventListener('click',event=>{const button=event.target.closest('button');if(!button)return;const row=button.closest('[data-stage-row]');if(button.hasAttribute('data-stage-add'))rows.append(document.querySelector('#new-stage-row').content.cloneNode(true));if(row&&button.hasAttribute('data-stage-remove'))row.remove();if(row&&button.hasAttribute('data-stage-up')&&row.previousElementSibling)rows.insertBefore(row,row.previousElementSibling);if(row&&button.hasAttribute('data-stage-down')&&row.nextElementSibling)rows.insertBefore(row.nextElementSibling,row);number()});number();
});
if(location.hash==='#new-pipeline')document.querySelector('#new-pipeline').open=true;
</script>
@endsection
