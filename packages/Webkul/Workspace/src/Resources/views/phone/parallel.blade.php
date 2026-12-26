@extends('workspace::layouts.app')
@section('title', 'Parallel dialer')
@section('content')
<div style="flex:none;min-width:0">
<div class="ws-page-head"><h1 class="ws-page-title">Dialer</h1><p class="ws-muted">Choose your leads, pick your lines, and call. The first answer opens the lead’s record. Voicemail can answer first.</p></div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px;margin:20px 0">
<a class="ws-dial-start" href="{{ route('admin.workspace.parallel.index',['source'=>'crm','pipeline'=>$pipeline]) }}"><span class="ws-dial-start-icon">@include('workspace::partials.icon', ['name' => 'users', 'size' => 20])</span><strong>Call a CRM list</strong><span class="ws-muted">Pick a pipeline, a stage or a saved list of leads.</span><span class="ws-dial-start-go">Choose leads →</span></a>
<a class="ws-dial-start" href="{{ route('admin.workspace.parallel.index',['source'=>'csv','pipeline'=>$pipeline]) }}"><span class="ws-dial-start-icon">@include('workspace::partials.icon', ['name' => 'sheet', 'size' => 20])</span><strong>Call from a spreadsheet</strong><span class="ws-muted">Upload a CSV, check the preview, then pick who to call.</span><span class="ws-dial-start-go">Upload CSV →</span></a>
</div>
@if($errors->any())<p class="ws-error" role="alert">{{ $errors->first() }}</p>@endif
@if($source==='choose')<p class="ws-muted ws-dial-tip">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 13]) Before you start, open the phone icon at the top to pick how you call (this browser or your phone) and your caller ID.</p>@endif
@if($source==='csv')
<section style="padding:24px;border:1px solid var(--ws-border);border-radius:24px">
<h2>Upload your leads</h2><p>Choose a CSV, then choose the pipeline and stage for new leads. You’ll review a preview before importing.</p><a class="ws-link" href="{{ route('admin.workspace.parallel.csv.template') }}">Download CSV template</a>
<form method="POST" action="{{ route('admin.workspace.parallel.csv.upload') }}" enctype="multipart/form-data">@csrf
<div class="ws-toolbar"><label>CSV file<input class="ws-input" type="file" name="csv" accept=".csv,text/csv" required></label>
<label>Pipeline<select class="ws-select" name="pipeline" data-dialer-pipeline>@foreach($pipelines as $item)<option value="{{ $item->id }}" @selected($item->id===$pipeline)>{{ $item->name }}</option>@endforeach</select></label>
<label>Starting stage<select class="ws-select" name="stage" data-dialer-stages required>@foreach($stages as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
<button class="ws-btn is-primary">Preview leads</button></div><p class="ws-muted">Up to 2,000 rows / 5 MB. Columns: company, contact_name, email, phone, notes. Phone and company or contact_name are required. Duplicate and suppressed numbers are skipped.</p></form>
</section>
@endif
@if(in_array($source,['crm','import']))
<section style="padding:22px;margin:20px 0;border:1px solid var(--ws-border);border-radius:24px">
@if(request()->boolean('intelligent'))
    <strong>Intelligent Lists · Eligible open deals across pipelines</strong>
    <p>Review the phone numbers before calling. Companies without an open deal or phone number are omitted.</p>
    <a class="ws-btn" href="{{ route('admin.workspace.intelligent.index',['definition'=>request('definition')]) }}">Back to list</a>
@else
@if($views->isNotEmpty())<form method="GET" class="ws-toolbar"><input type="hidden" name="source" value="crm"><label>Saved list / pond<select class="ws-select" name="view"><option value="">Choose a saved list</option>@foreach($views as $saved)<option value="{{ $saved->id }}" @selected(request('view')==$saved->id)>{{ $saved->name }}</option>@endforeach</select></label><button class="ws-btn">Load list</button></form>@endif
<form method="GET" class="ws-toolbar"><input type="hidden" name="source" value="crm">@foreach(['industry','close'] as $filter)@if(request($filter))<input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">@endif @endforeach<label>Pipeline<select class="ws-select" name="pipeline" data-dialer-pipeline>@foreach($pipelines as $item)<option value="{{ $item->id }}" @selected($item->id===$pipeline)>{{ $item->name }}</option>@endforeach</select></label>
<label>Stage<select class="ws-select" name="stage" data-dialer-stages><option value="">All open stages</option>@foreach($stages as $item)<option value="{{ $item->id }}" @selected(request('stage')==$item->id)>{{ $item->name }}</option>@endforeach</select></label>
<label>Owner<select class="ws-select" name="owner"><option value="">All visible owners</option><option value="me" @selected(request('owner')==='me')>Assigned to me</option>@foreach($users as $owner)<option value="{{ $owner->id }}" @selected(request('owner')==$owner->id)>{{ $owner->name }}</option>@endforeach</select></label><input class="ws-input" name="q" value="{{ request('q') }}" placeholder="Search companies or contacts"><button class="ws-btn">Find leads</button></form>
<details><summary style="cursor:pointer">Save this selection as a pond</summary><form method="POST" action="{{ route('admin.workspace.parallel.ponds.save') }}" class="ws-toolbar">@csrf<input type="hidden" name="pipeline" value="{{ $pipeline }}"><input type="hidden" name="stage" value="{{ request('stage') }}"><input type="hidden" name="owner" value="{{ request('owner') }}"><input type="hidden" name="q" value="{{ request('q') }}">@foreach(['industry','close'] as $filter)<input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">@endforeach<input class="ws-input" name="name" required maxlength="100" placeholder="Name this pond"><button class="ws-btn">Save pond</button></form></details>
@endif
</section>
<p class="ws-muted">Choose This browser or Call my phone in the phone panel. Select specific numbers below. With Call my phone, answer your phone to begin the round.</p>
<form id="parallel-form">
<div class="ws-toolbar"><label>Maximum lines<select class="ws-select" id="parallel-lines"><option value="3">3 lines</option><option value="5" selected>5 lines</option><option value="8">8 lines</option><option value="10">10 lines</option></select></label><button class="ws-btn" type="button" id="parallel-select">Select next available</button><button class="ws-btn is-primary" id="parallel-start" type="submit">Start selected calls</button><button class="ws-btn" type="button" id="parallel-stop" hidden>Stop round</button></div>
<p id="parallel-status" role="status">{{ number_format($leadPage->total()) }} opportunities match. Select the leads you want to call.</p><p id="parallel-error" class="ws-error" role="alert" hidden></p><div id="parallel-results" style="padding:16px;margin:16px 0" hidden></div>
<div style="overflow-x:auto"><table class="ws-table" style="width:100%"><thead><tr><th>Select</th><th>Company / opportunity</th><th>Contact</th><th>Phone</th><th>Stage</th></tr></thead><tbody>@forelse($leads as $lead)<tr><td><input type="checkbox" name="lead_ids[]" value="{{ $lead->id }}" data-number="{{ app(\Webkul\Workspace\Services\ParallelDialer::class)->phone($lead->person) }}" aria-label="Select {{ $lead->person->organization->name }}"></td><td><a href="{{ route('admin.workspace.leads.view',$lead->person->organization_id) }}">{{ $lead->person->organization->name }}</a><div class="ws-muted">{{ $lead->title }}</div></td><td>{{ $lead->person->name }}</td><td><select class="ws-select" data-target-number data-lead="{{ $lead->id }}" aria-label="Number for {{ $lead->person->name }}">@foreach(app(\Webkul\Workspace\Services\ParallelDialer::class)->phones($lead->person) as $number)<option value="{{ $number }}" @selected(($preferredNumbers[$lead->id]??null)===$number)>{{ $number }}</option>@endforeach</select></td><td>{{ $lead->stage?->name }}</td></tr>@empty<tr><td colspan="5">No callable open opportunities match this pipeline.</td></tr>@endforelse</tbody></table></div>
</form>
{{ $leadPage->links() }}
@endif
@if($recentImports->isNotEmpty())<details><summary>Recent CSV imports</summary>@foreach($recentImports as $recent)<p><a class="ws-link" href="{{ route('admin.workspace.parallel.csv.preview',$recent->id) }}">{{ $recent->title }}</a> · {{ $recent->status }}</p>@endforeach</details>@endif
@php $dialerStageLists=$pipelines->mapWithKeys(fn($p)=>[$p->id=>$p->stages->whereNotIn('code',['won','lost'])->map(fn($s)=>['id'=>$s->id,'name'=>$s->name])->values()]); @endphp
<script>
window.addEventListener('DOMContentLoaded',()=>{
 const form=document.querySelector('#parallel-form');
 const stageLists=@json($dialerStageLists);
 document.querySelectorAll('[data-dialer-pipeline]').forEach(select=>select.addEventListener('change',()=>{const stages=select.closest('form').querySelector('[data-dialer-stages]');stages.replaceChildren();if(!stages.required)stages.add(new Option('All open stages',''));(stageLists[select.value]||[]).forEach(stage=>stages.add(new Option(stage.name,stage.id)))}));
 if(!form)return;
 const ws=window.ws,start=document.querySelector('#parallel-start'),stop=document.querySelector('#parallel-stop'),status=document.querySelector('#parallel-status'),error=document.querySelector('#parallel-error'),results=document.querySelector('#parallel-results');
 const base=@json(route('admin.workspace.parallel.store'));
 let batchId=@json($active?->id),busy=false,opened=null,pollTimer=null,requestKey=null;
 const attempted=new Set();
 const terminal=['canceled','completed','failed','blocked','no-answer'];
 function fail(message){error.textContent=message;error.hidden=false}
 function render(data){
  batchId=data.id;
  const active=!terminal.includes(data.status);
  start.disabled=active||busy;stop.hidden=!active;
  if(['ringing','connected','completed','no-answer'].includes(data.status))data.targets.forEach(target=>attempted.add(target.lead_id));
  form.querySelectorAll('[name="lead_ids[]"]').forEach(box=>{box.disabled=active||attempted.has(Number(box.value));if(attempted.has(Number(box.value)))box.checked=false});
  status.textContent=data.mode==='bridge'&&['ready','submitting'].includes(data.status)?'Answer your own phone to begin this round.':'Round: '+data.status;
  results.hidden=false;results.replaceChildren();
  data.targets.forEach(target=>{const row=document.createElement('p');row.textContent=target.name+' · '+target.number+(data.winner?(data.winner.lead_id===target.lead_id?' · Connected':' · Canceled after first answer'):'');results.append(row)});
  if(data.winner_url&&opened!==data.winner_url){opened=data.winner_url;if(ws.openLead)ws.openLead(data.winner_url)}
  if(!active){batchId=null;requestKey=null}
  clearTimeout(pollTimer);if(active)pollTimer=setTimeout(poll,1000);
 }
 async function poll(){if(!batchId)return;try{render(await ws.request('GET',base+'/'+batchId))}catch(e){fail(e.message);pollTimer=setTimeout(poll,3000)}}
 form.querySelectorAll('[data-target-number]').forEach(select=>{const sync=()=>{form.querySelector(`[name="lead_ids[]"][value="${select.dataset.lead}"]`).dataset.number=select.value};sync();select.addEventListener('change',sync)});
 document.querySelector('#parallel-select').addEventListener('click',()=>{const max=Number(document.querySelector('#parallel-lines').value);const numbers=new Set();form.querySelectorAll('[name="lead_ids[]"]').forEach(box=>{box.checked=!box.disabled&&numbers.size<max&&!numbers.has(box.dataset.number);if(box.checked)numbers.add(box.dataset.number)})});
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(busy||batchId)return;
  const ids=[...form.querySelectorAll('[name="lead_ids[]"]:checked')].map(box=>Number(box.value));
  const destinations=Object.fromEntries(ids.map(id=>[id,form.querySelector(`[data-target-number][data-lead="${id}"]`).value]));
  if(!ids.length||ids.length>Number(document.querySelector('#parallel-lines').value)){fail('Select between 1 and '+document.querySelector('#parallel-lines').value+' leads.');return}
  busy=true;start.disabled=true;error.hidden=true;requestKey??=crypto.randomUUID();
  try{
   const data=await ws.request('POST',base,{lead_ids:ids,destinations,request_key:requestKey});batchId=data.id;
   if(data.mode==='browser'&&data.status==='ready'){
    try{if(!window.wsPhone?.dialBatch)throw Error('The browser phone is unavailable. Reload this page.');await window.wsPhone.dialBatch(batchId)}
    catch(e){await ws.request('DELETE',base+'/'+batchId);batchId=null;requestKey=null;throw e}
   }
   render(data);
  }catch(e){fail(e.message);if(!batchId)start.disabled=false;else{stop.hidden=false;poll()}}
  finally{busy=false;if(!batchId)start.disabled=false}
 });
 stop.addEventListener('click',async()=>{if(!batchId||busy)return;busy=true;try{window.wsPhone?.hangup();await ws.request('DELETE',base+'/'+batchId);clearTimeout(pollTimer);batchId=null;requestKey=null;stop.hidden=true;start.disabled=false;form.querySelectorAll('[name="lead_ids[]"]').forEach(box=>{box.disabled=attempted.has(Number(box.value))});status.textContent='Round stopped.'}catch(e){fail(e.message)}finally{busy=false}});
 if(batchId)poll();
});
</script>
</div>
@endsection
