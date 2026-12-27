@extends('workspace::layouts.app')
@php $titles = ['ticket' => 'Client tickets', 'workflow' => 'Workflows', 'voice_agent' => 'Voice agents', 'object_schema' => 'Custom object types', 'object' => 'Custom objects']; @endphp
@section('title', $titles[$kind])
@php $wsNewLabel = ['ticket' => 'New ticket', 'workflow' => 'New workflow', 'voice_agent' => 'New voice agent', 'object_schema' => 'New object type', 'object' => 'New record'][$kind] ?? 'New'; @endphp
@section('content')
<header class="ws-page-head"><div class="ws-page-title-row"><h1 class="ws-page-title">{{ $titles[$kind] }}</h1><div class="ws-page-actions">
@if ($kind === 'object')<a class="ws-btn" href="{{ route('admin.workspace.platform.index', 'object_schema') }}">Manage object types</a>@endif
@if (bouncer()->hasPermission('workspace.edit') && (in_array($kind, ['ticket','object']) || bouncer()->hasPermission('workspace.settings')))<button class="ws-btn is-primary" data-ws-open="ws-platform-new">{{ $wsNewLabel }}</button>@endif
</div></div>
<p class="ws-muted" style="margin: 10px 0 18px">{{ ['ticket'=>'Track client requests, owners and resolution alongside the lead.', 'workflow'=>'Reusable internal follow-up sequences. Activate a workflow, then enroll a lead from its workspace.', 'voice_agent'=>'Create AI phone-assistant instructions. Activate an agent and connect Plivo and your AI provider to use it.', 'object_schema'=>'Define the fields your team needs for subscriptions, locations, implementations or other records.', 'object'=>'Structured records attached to a lead, using your custom object types.'][$kind] }}</p></header>
<div class="ws-page-body is-padded ws-records">
@if($kind==='workflow')<p class="ws-help" style="margin-bottom: 16px">Workflow steps create internal tasks, notes or tickets. They do not automatically contact people. Use <code>2|task:Follow up with @{{lead}}</code> for a task due in two days.</p>@endif
@if($kind==='voice_agent')<p class="ws-help" style="margin-bottom: 16px">Voice calls start only when someone presses Call, or when an inbound number is routed to an active agent in Connections.</p>@endif
@forelse($records as $record)
<article class="ws-module-row">
<div style="flex:1;min-width:0"><h2>{{ $record->title }}</h2><p class="ws-muted">{{ ucfirst(str_replace('_',' ', $record->status)) }} @if($record->organization_id) · <a class="ws-link" data-ws-record-link href="{{ route('admin.workspace.leads.view', $record->organization_id) }}">{{ $record->organization?->name }}</a> @endif @if($record->due_at) · {{ $record->due_at->format('M j, Y') }} @endif</p>
@if($record->data['body'] ?? false)<details><summary class="ws-link">Details</summary><p style="white-space:pre-wrap">{{ $record->data['body'] }}</p></details>@endif
@if($kind==='object')<dl class="ws-kv">@foreach($record->data['values']??[] as $field=>$value)<dt>{{ $field }}</dt><dd>{{ $value }}</dd>@endforeach</dl>@endif
@if($kind==='object_schema')<p>{{ implode(', ', $record->data['fields']??[]) }}</p>@endif
</div>
@if(bouncer()->hasPermission('workspace.edit'))
<form method="POST" action="{{ route('admin.workspace.platform.update', $record->id) }}" data-ws-ajax>@csrf @method('PUT')
<select name="status" class="ws-select" aria-label="Record status">@foreach(in_array($kind,['workflow','voice_agent'])?['draft','active','paused']:['open','in_progress','waiting','resolved'] as $status)<option @selected($record->status===$status) value="{{ $status }}">{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select><button class="ws-btn" type="submit">Save</button></form>
@endif
</article>
@empty<div class="ws-empty">
    <span class="ws-record-icon" aria-hidden="true">@include('workspace::partials.icon', ['name' => ['ticket'=>'chat','workflow'=>'bolt','voice_agent'=>'phone'][$kind] ?? 'layers', 'size'=>26])</span>
    <h2>No {{ strtolower($titles[$kind]) }} yet</h2><p>{{ ['ticket' => 'When a client asks for something, log it here so the request, owner and fix stay with the lead.', 'workflow' => 'Build a follow-up sequence once, then enroll any lead in it from the lead page.', 'voice_agent' => 'Write the instructions for an AI phone assistant, then activate it.', 'object_schema' => 'Add a type such as Subscription or Location, with the fields your team needs.', 'object' => 'Records you add on a lead page, using your custom types, appear here.'][$kind] ?? '' }}</p>@if (bouncer()->hasPermission('workspace.edit') && (in_array($kind, ['ticket','object']) || bouncer()->hasPermission('workspace.settings')))<button class="ws-btn is-primary" data-ws-open="ws-platform-new">{{ $wsNewLabel }}</button>@endif</div>@endforelse
@include('workspace::partials.pagination',['paginator'=>$records])
</div>
<div class="ws-modal-backdrop" id="ws-platform-new" hidden><form class="ws-modal" method="POST" action="{{ route('admin.workspace.platform.store',$kind) }}" data-ws-ajax>@csrf
<div class="ws-modal-head"><h2>{{ $wsNewLabel }}</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
<div class="ws-modal-body">
<label class="ws-field">Title<input class="ws-input" name="title" required maxlength="255" autofocus></label>
@if(in_array($kind,['ticket','object']))<label class="ws-field">Lead<select class="ws-select" name="organization_id" required>@foreach($organizations as $organization)<option value="{{ $organization->id }}">{{ $organization->name }}</option>@endforeach</select></label>@endif
@if($kind==='object')<label class="ws-field">Object type<select class="ws-select" name="schema_id" data-ws-object-schema required><option value="">Choose a type</option>@foreach($schemas as $schema)<option value="{{ $schema->id }}" data-fields='@json($schema->data["fields"]??[])'>{{ $schema->title }}</option>@endforeach</select></label><div data-ws-object-fields></div>
@else
@if($kind==='object_schema')<label class="ws-field">Field names, separated by commas<input class="ws-input" name="fields" placeholder="Plan, Renewal date, Account manager" required></label>@endif
@if($kind==='voice_agent')<label class="ws-field">Opening greeting<input class="ws-input" name="greeting" value="Hello, I’m BlackSync’s AI assistant. How can I help?" maxlength="1000" required></label>@endif
<label class="ws-field">{{ $kind==='workflow' ? 'Steps, one per line' : ($kind==='voice_agent' ? 'Business instructions and conversation goals' : 'Description') }}<textarea class="ws-textarea" name="body" rows="5" @if(in_array($kind,['workflow','voice_agent'])) required @endif></textarea></label>
@if($kind==='ticket')<div class="ws-field-row"><label class="ws-field">Priority<select class="ws-select" name="priority">@foreach(['normal','low','high','urgent'] as $priority)<option>{{ $priority }}</option>@endforeach</select></label><label class="ws-field">Due date<input class="ws-input" name="due_at" type="date"></label></div>@endif
@endif
</div><div class="ws-modal-foot"><button class="ws-btn" type="button" data-ws-close>Cancel</button><button class="ws-btn is-primary" type="submit">Create</button></div></form></div>
@endsection
