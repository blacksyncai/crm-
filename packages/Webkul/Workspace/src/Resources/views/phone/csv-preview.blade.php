@extends('workspace::layouts.app')
@section('title','CSV import')
@section('content')
<div style="flex:none;min-width:0">
<div class="ws-page-head"><h1 class="ws-page-title">{{ $record->status==='preview'?'Review your leads':'Import progress' }}</h1><p>{{ $record->title }}</p><a class="ws-btn" href="{{ route('admin.workspace.parallel.index',['source'=>'csv','pipeline'=>$record->data['pipeline_id']]) }}">Back to Dialer</a></div>
<div style="padding:24px;border:1px solid var(--ws-border);border-radius:24px;margin:20px 0">
<p id="csv-import-status" role="status">{{ ucfirst($record->status) }} · {{ number_format($record->data['valid']) }} valid rows · {{ number_format($record->data['skipped']) }} skipped</p>
<p><strong>Destination:</strong> {{ $pipelineLabel }} → {{ $stageLabel }}</p>
@if($record->data['ignored_columns']??[])<p class="ws-error">These columns are not imported: {{ implode(', ',$record->data['ignored_columns']) }}. Your original CSV is unchanged.</p>@endif
<p>Existing contacts are matched by phone and email. Existing opportunities keep their stage and history. New opportunities enter your selected pipeline and stage.</p>
@if(in_array($record->status,['preview','error']))<form method="POST" action="{{ route('admin.workspace.parallel.csv.commit',$record->id) }}">@csrf<button class="ws-btn is-primary">{{ $record->status==='error'?'Resume import':'Import these leads' }}</button></form>@endif
<a class="ws-btn" id="csv-import-open" href="{{ route('admin.workspace.parallel.index',['source'=>'import','import'=>$record->id,'pipeline'=>$record->data['pipeline_id']]) }}" @if($record->status!=='completed') hidden @endif>Choose leads to call</a>
<p class="ws-muted">Importing creates CRM records only. Calls start when you select leads and press Start calls.</p>
@foreach($record->data['errors']??[] as $error)<p class="ws-muted">Row {{ $error['line'] }}: {{ $error['message'] }}</p>@endforeach
</div>
@if($rows)<p>Preview of the first {{ count($rows) }} valid rows</p><div style="overflow-x:auto"><table class="ws-table" style="width:100%"><thead><tr><th>Company</th><th>Contact</th><th>Email</th><th>Phone</th></tr></thead><tbody>@foreach($rows as $row)<tr><td>{{ $row['company'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['email'] }}</td><td>{{ $row['phone'] }}</td></tr>@endforeach</tbody></table></div>@endif
</div>
@if(in_array($record->status,['queued','importing']))
<script>document.addEventListener('DOMContentLoaded',()=>{const url=@json(route('admin.workspace.parallel.csv.progress',$record->id));async function poll(){try{const data=await window.ws.request('GET',url);document.querySelector('#csv-import-status').textContent=`${data.status} · ${data.processed} of ${data.total} rows processed · ${data.created} new opportunities · ${data.reused} reused · ${data.skipped} skipped`;if(data.status==='completed'){const open=document.querySelector('#csv-import-open');open.href=data.url;open.hidden=false}else if(data.status==='error'){location.reload()}else setTimeout(poll,2000)}catch(e){document.querySelector('#csv-import-status').textContent=e.message;setTimeout(poll,5000)}}poll()});</script>
@endif
@endsection
