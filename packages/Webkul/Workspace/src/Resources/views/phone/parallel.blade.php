@extends('workspace::layouts.app')
@section('title', 'Parallel dialer')
@section('content')
<div style="flex:none;min-width:0">
<div class="ws-page-head"><h1 class="ws-page-title">Parallel dialer</h1><p class="ws-muted">Ring up to ten selected leads. The first answer connects to you and the other calls are canceled. Voicemail can answer first.</p><a class="ws-btn" href="{{ route('admin.workspace.opportunities.index',['pipeline'=>$pipeline]) }}">Back to pipeline</a></div>
<div style="padding:20px;margin:20px 0;border:1px solid var(--ws-border);border-radius:20px"><p>Choose This browser or Call my phone and a caller ID in the phone panel. With Call my phone, answer your own phone to begin ringing the selected leads.</p><form method="GET" class="ws-toolbar"><label>Pipeline<select class="ws-select" name="pipeline">@foreach($pipelines as $item)<option value="{{ $item->id }}" @selected($item->id==$pipeline)>{{ $item->name }}</option>@endforeach</select></label><input class="ws-input" name="q" value="{{ request('q') }}" placeholder="Search opportunities"><button class="ws-btn">Filter</button></form></div>
<div class="ws-toolbar">
@if(bouncer()->hasPermission('leads.create'))<a class="ws-btn" href="{{ route('admin.leads.create') }}">+ Add lead to a pipeline</a>@endif
@if(bouncer()->hasPermission('settings.automation.data_transfer.imports.create'))<a class="ws-btn" href="{{ route('admin.settings.data_transfer.imports.create') }}">Upload leads CSV</a>@endif
</div>
<p class="ws-muted">Add or import opportunities into the pipeline selected above, then select their phone numbers below. Choose Leads in the import wizard and use its sample CSV for the required columns.</p>
<form id="parallel-form">
<div class="ws-toolbar"><label>Maximum lines<select class="ws-select" id="parallel-lines"><option value="3">3 lines</option><option value="5" selected>5 lines</option><option value="8">8 lines</option><option value="10">10 lines</option></select></label><button class="ws-btn" type="button" id="parallel-select">Select next available</button><button class="ws-btn is-primary" id="parallel-start" type="submit">Start selected calls</button><button class="ws-btn" type="button" id="parallel-stop" hidden>Stop round</button></div>
<p id="parallel-status" role="status">Select leads below. Up to 200 open opportunities are shown.</p><p id="parallel-error" class="ws-error" role="alert" hidden></p><div id="parallel-results" style="padding:16px;margin:16px 0" hidden></div>
<div style="overflow-x:auto"><table class="ws-table" style="width:100%"><thead><tr><th>Select</th><th>Company / opportunity</th><th>Contact</th><th>Phone</th><th>Stage</th></tr></thead><tbody>@forelse($leads as $lead)<tr><td><input type="checkbox" name="lead_ids[]" value="{{ $lead->id }}" data-number="{{ app(\Webkul\Workspace\Services\ParallelDialer::class)->phone($lead->person) }}" aria-label="Select {{ $lead->person->organization->name }}"></td><td><a href="{{ route('admin.workspace.leads.view',$lead->person->organization_id) }}">{{ $lead->person->organization->name }}</a><div class="ws-muted">{{ $lead->title }}</div></td><td>{{ $lead->person->name }}</td><td>{{ app(\Webkul\Workspace\Services\ParallelDialer::class)->phone($lead->person) }}</td><td>{{ $lead->stage?->name }}</td></tr>@empty<tr><td colspan="5">No callable open opportunities match this pipeline.</td></tr>@endforelse</tbody></table></div>
</form>
<script>
window.addEventListener('DOMContentLoaded',()=>{
 const ws=window.ws,form=document.querySelector('#parallel-form'),start=document.querySelector('#parallel-start'),stop=document.querySelector('#parallel-stop'),status=document.querySelector('#parallel-status'),error=document.querySelector('#parallel-error'),results=document.querySelector('#parallel-results');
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
 document.querySelector('#parallel-select').addEventListener('click',()=>{const max=Number(document.querySelector('#parallel-lines').value);const numbers=new Set();form.querySelectorAll('[name="lead_ids[]"]').forEach(box=>{box.checked=!box.disabled&&numbers.size<max&&!numbers.has(box.dataset.number);if(box.checked)numbers.add(box.dataset.number)})});
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(busy||batchId)return;
  const ids=[...form.querySelectorAll('[name="lead_ids[]"]:checked')].map(box=>Number(box.value));
  if(!ids.length||ids.length>Number(document.querySelector('#parallel-lines').value)){fail('Select between 1 and '+document.querySelector('#parallel-lines').value+' leads.');return}
  busy=true;start.disabled=true;error.hidden=true;requestKey??=crypto.randomUUID();
  try{
   const data=await ws.request('POST',base,{lead_ids:ids,request_key:requestKey});batchId=data.id;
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
