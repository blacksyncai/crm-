@extends('workspace::layouts.app')
@section('title', $industry?->name ?? 'Unclassified')
@include('workspace::industries.styles')
@section('content')
<div class="ws-page-head"><div class="ws-page-title-row"><div><a href="{{ route('admin.workspace.industries.index') }}" class="ws-muted">Industries /</a><h1 class="ws-page-title">{{ $industry?->name ?? 'Unclassified' }}</h1></div><a class="ws-btn" href="{{ route('admin.workspace.industries.index') }}">All industries</a></div></div>
<div class="ie-body">
@if(session('success'))<div class="ie-flash" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ie-flash" role="alert">{{ $errors->first() }}</div>@endif
@if(!$industry)<p class="ie-intro">These records need a clearer industry signal. Review their evidence, then select records and assign an industry. Your manual decisions stay in place during automatic reviews.</p>@endif
@if($industry && bouncer()->hasPermission('workspace.edit'))<details class="ie-edit"><summary>Rename industry</summary><form class="ie-inline" method="POST" action="{{ route('admin.workspace.industries.update',$industry->id) }}">@csrf @method('PUT')<label for="ie-rename">Industry name</label><input id="ie-rename" class="ws-input" name="name" value="{{ $industry->name }}" maxlength="120" required><button class="ws-btn" type="submit">Save name</button></form></details>@endif
@include('workspace::industries.metrics')
<form class="ie-filters" method="GET">
<input type="hidden" name="tab" value="{{ $tab }}">
<label>Search<input class="ws-input" name="q" value="{{ $filters['q']??'' }}" placeholder="Company or contact"></label>
<label>Pipeline stage<select class="ws-select" name="stage"><option value="">All stages</option>@foreach($stages as $stage)<option value="{{ $stage->id }}" @selected(($filters['stage']??'')==$stage->id)>{{ $stage->pipeline }} · {{ $stage->name }}</option>@endforeach</select></label>
<label>Lead status<select class="ws-select" name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status->id }}" @selected(($filters['status']??'')==$status->id)>{{ $status->name }}</option>@endforeach</select></label>
<label>Tag<select class="ws-select" name="tag"><option value="">All tags</option>@foreach($tags as $tag)<option @selected(($filters['tag']??'')===$tag)>{{ $tag }}</option>@endforeach</select></label>
<label>Assigned owner<select class="ws-select" name="owner"><option value="">All owners</option>@foreach($owners as $owner)<option value="{{ $owner['id'] }}" @selected(($filters['owner']??'')==$owner['id'])>{{ $owner['name'] }}</option>@endforeach</select></label>
<label>Lead source<select class="ws-select" name="source"><option value="">All sources</option>@foreach($sources as $source)<option value="{{ $source->id }}" @selected(($filters['source']??'')==$source->id)>{{ $source->name }}</option>@endforeach</select></label>
<label>Last contact from<input class="ws-input" type="date" name="last_from" value="{{ $filters['last_from']??'' }}"></label>
<label>Last contact through<input class="ws-input" type="date" name="last_to" value="{{ $filters['last_to']??'' }}"></label>
<label>Contact history<select class="ws-select" name="never_contacted"><option value="">Any history</option><option value="1" @selected($filters['never_contacted']??false)>Never contacted</option></select></label>
<label>Missing information<select class="ws-select" name="missing"><option value="">Any contact info</option>@foreach(['email'=>'No email','phone'=>'No phone','any'=>'Email or phone missing','contact'=>'No contact person'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['missing']??'')===$value)>{{ $label }}</option>@endforeach</select></label>
<div class="ie-inline"><button class="ws-btn is-primary" type="submit">Apply filters</button><a class="ws-btn" href="{{ route('admin.workspace.industries.show',$industryKey) }}">Clear</a></div>
</form>
<nav class="ie-tabs" aria-label="Industry records">@foreach(['companies'=>'Companies','contacts'=>'Contacts','opportunities'=>'Opportunities'] as $key=>$label)<a class="ws-btn" href="{{ request()->fullUrlWithQuery(['tab'=>$key,'page'=>null]) }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
<form method="POST" action="{{ route('admin.workspace.industries.bulk') }}" id="ie-bulk-form">@csrf
@if(bouncer()->hasPermission('workspace.edit'))
<details class="ie-edit" id="ie-bulk"><summary>Bulk edit selected records</summary><p class="ie-definition">Select rows below. Industry changes apply to the company and all its linked records. Tags and lead status apply to company rows only. Owner edits apply to the selected company or standalone record.</p>
<div class="ie-edit-grid"><label>Industry<select class="ws-select" name="industry_id"><option value="">Unclassified</option>@foreach($industries as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label><label>Apply industry<select class="ws-select" name="set_industry"><option value="0">Keep current industry</option><option value="1">Use selected industry</option></select></label><label>Lead status<select class="ws-select" name="status_id"><option value="">Keep status</option>@foreach($statuses as $status)<option value="{{ $status->id }}">{{ $status->name }}</option>@endforeach</select></label><label>Assigned owner<select class="ws-select" name="owner_id"><option value="">Keep owner</option>@foreach($owners as $owner)<option value="{{ $owner['id'] }}">{{ $owner['name'] }}</option>@endforeach</select></label><label>Add tags<input class="ws-input" name="add_tags" placeholder="Comma separated"></label><label>Remove tags<input class="ws-input" name="remove_tags" placeholder="Comma separated"></label></div><button class="ws-btn is-primary" type="submit">Update selected records</button>
</details>
@endif
<div class="ie-table"><table class="ws-table"><thead><tr>@if(bouncer()->hasPermission('workspace.edit'))<th><input type="checkbox" id="ie-select-all" aria-label="Select all visible records"></th>@endif<th>{{ $tab==='companies'?'Company':($tab==='contacts'?'Contact':'Opportunity') }}</th>@if($tab==='contacts')<th>Email</th><th>Phone</th>@elseif($tab==='opportunities')<th>Stage</th><th>Value</th>@else<th>Status / tags</th><th>Contacts / deals</th>@endif<th>Owner / last contact</th><th>Classification evidence</th></tr></thead><tbody>
@forelse($rows as $row)
@php $g=$tab==='companies'?$row:$row['group']; $url=$g['type']==='organization'?route('admin.workspace.leads.view',$g['id']):($g['type']==='person'?route('admin.contacts.persons.view',$g['id']):route('admin.leads.view',$g['id'])); @endphp
<tr>@if(bouncer()->hasPermission('workspace.edit'))<td><input type="checkbox" name="records[]" value="{{ $g['key'] }}" aria-label="Select {{ $tab==='companies'?$g['name']:($row['name']??$row['title']) }}"></td>@endif
<td><a href="{{ $url }}" @if($g['type']==='organization') data-ws-lead-open="{{ $url }}" @endif><strong>{{ $tab==='companies'?$g['name']:($row['name']??$row['title']) }}</strong></a>@if($tab!=='companies')<br><small class="ws-muted">{{ $g['type']==='organization'?$g['name']:'Standalone record' }}</small>@endif</td>
@if($tab==='contacts')<td>{{ $row['email']??'Missing email' }}</td><td>{{ $row['phone']??'Missing phone' }}</td>@elseif($tab==='opportunities')<td>{{ $row['stage']?:'No stage' }}</td><td>{{ \Webkul\Workspace\Services\Presenter::money($row['value']) }}</td>@else<td>{{ $g['status']?:'No status' }}<br>@foreach($g['tags'] as $tag)<span class="ie-badge">{{ $tag }}</span>@endforeach</td><td>{{ count($g['contacts']) }} contacts · {{ count($g['opportunities']) }} deals</td>@endif
<td>{{ $g['owner'] }}<br><small class="ws-muted">{{ $g['last_contact'] ? substr($g['last_contact'],0,10) : 'Never contacted' }}</small></td><td><details class="ie-evidence"><summary>{{ ucfirst($g['method']) }} · view evidence</summary>@forelse($g['evidence'] as $proof)<p>{{ ucfirst($proof['source']) }}: {{ $proof['match'] }}</p>@empty<p>Awaiting industry review.</p>@endforelse</details></td></tr>
@empty<tr><td colspan="7"><div class="ws-empty"><h3>No matching {{ $tab }}</h3><p>Try clearing the filters or assign records from Unclassified.</p></div></td></tr>@endforelse
</tbody></table></div>
</form>
@include('workspace::partials.pagination',['paginator'=>$rows])
@include('workspace::industries.definitions')
</div>
@endsection
@push('scripts')
<script>document.getElementById('ie-select-all')?.addEventListener('change',function(){document.querySelectorAll('#ie-bulk-form input[name="records[]"]').forEach(input=>input.checked=this.checked)});</script>
@endpush
