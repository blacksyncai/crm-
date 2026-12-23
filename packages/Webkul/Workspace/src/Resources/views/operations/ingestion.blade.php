@extends('workspace::settings._layout')
@section('title','Forms & bookings')
@section('settings')
<header><h1>Forms & bookings</h1><p>Verified server-to-server website submissions and Cal.com booking events. Existing provider calendar events are reused.</p></header>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<section class="ws-section ws-forms" style="margin:12px 0 20px">
<header>Website leads (Web3Forms)</header>
<div class="ws-section-body">
<p class="ws-muted" style="margin:0 0 10px">Each website form submission Web3Forms emails to a synced mailbox becomes a lead with its contact, a "Website" source and a follow-up task. New ones are added on their own within a few minutes. Older ones wait here, unticked: tick the real ones and add them (your own test sends can stay unticked). Job applications and your own test sends are left out.</p>
@if(empty($websiteForms))<p class="ws-muted">No Web3Forms emails in the synced mailboxes yet.</p>@else
<form method="POST" action="{{ route('admin.workspace.operations.ingestion.website') }}">@csrf
<div class="ws-table-wrap"><table class="ws-table"><thead><tr><th></th><th>Submitted</th><th>Who</th><th>Company / use case</th><th>Status</th></tr></thead><tbody>
@foreach($websiteForms as $form)@php $f = $form['fields']; @endphp
<tr><td>@if(! $form['status'] && empty($f['skip']))<input type="checkbox" name="email_ids[]" value="{{ $form['id'] }}" aria-label="Add {{ $f['name'] ?? 'this submission' }}">@endif</td>
<td>{{ \Illuminate\Support\Carbon::parse($form['at'])->format('M j, Y') }}</td>
<td><strong>{{ $f['name'] ?? '—' }}</strong><br><small>{{ $f['email'] ?? '' }}@if(!empty($f['email']) && !empty($f['phone'])) · @endif{{ $f['phone'] ?? '' }}</small></td>
<td>{{ $f['company'] ?? '' }}@if(!empty($f['product_interest']))<br><small>{{ $f['product_interest'] }}</small>@endif</td>
<td>@if($form['status'] === 'processed' && $form['organization_id'])<a href="{{ route('admin.workspace.leads.view', $form['organization_id']) }}">In the CRM</a>@elseif($form['status'])<span title="{{ $form['error'] }}">{{ ucfirst($form['status']) }}</span>@elseif(!empty($f['skip']))<span class="ws-muted">Left out: {{ $f['skip'] }}</span>@else<span class="ws-muted">Not added yet</span>@endif</td></tr>
@endforeach
</tbody></table></div>
@if(collect($websiteForms)->contains(fn ($form) => ! $form['status'] && empty($form['fields']['skip'])))<button class="ws-btn is-primary" type="submit" style="margin-top:12px" onclick="return confirm('Add the ticked submissions to the CRM as leads?')">Add ticked to the CRM</button>@endif
</form>@endif
</div></section>
@foreach($connections as $connection)<details class="ws-section" style="margin:12px 0"><summary style="padding:16px">{{ $connection->data['label']??$connection->provider }} · {{ $connection->status }}</summary><div class="ws-section-body"><p>Endpoint: <code>{{ route('workspace.ingest',$connection->address) }}</code></p><p>Last successful processing: {{ $connection->synced_at??'Not verified yet' }}</p><form method="POST" action="{{ route('admin.workspace.operations.ingestion.save') }}">@csrf<input type="hidden" name="id" value="{{ $connection->id }}">@include('workspace::operations.ingestion-fields')<button class="ws-btn" type="submit">Save routing</button></form></div></details>@endforeach
<details class="ws-section"><summary style="padding:16px">Add form or booking connection</summary><form method="POST" action="{{ route('admin.workspace.operations.ingestion.save') }}" class="ws-section-body">@csrf @include('workspace::operations.ingestion-fields',['connection'=>null])<button class="ws-btn is-primary" type="submit">Save connection</button></form></details>
<section class="ws-section" style="margin-top:20px"><header>Ingestion log</header><div class="ws-table-wrap"><table class="ws-table"><thead><tr><th>Event</th><th>Provider</th><th>Status</th><th>Attempts</th><th>Result</th></tr></thead><tbody>@forelse($events as $event)<tr><td>{{ $event->event_type }}<br><small>{{ $event->received_at }}</small></td><td>{{ $event->provider }}</td><td>{{ $event->status }}</td><td>{{ $event->attempts }}</td><td>@if($event->organization_id)<a href="{{ route('admin.workspace.leads.view',$event->organization_id) }}">Open lead</a>@else{{ $event->error }}@endif @if(in_array($event->status,['retry','dead_letter']))<form method="POST" action="{{ route('admin.workspace.operations.events.retry',$event->id) }}">@csrf<button class="ws-btn is-sm">Retry after review</button></form>@endif</td></tr>@empty<tr><td colspan="5">No verified events received yet.</td></tr>@endforelse</tbody></table></div>@include('workspace::partials.pagination',['paginator'=>$events])</section>
<p class="ws-muted" style="margin-top:16px">Website adapter: send JSON with event_id, name and email or E.164 phone. Sign the raw body with HMAC-SHA256 using your server-held signing secret in X-BlackSync-Signature. Never put the secret in a public form. Use your server-side Web3Forms flow after validating a submission; this does not assume a Web3Forms webhook feature. Cal.com uses X-Cal-Signature-256 and BOOKING_CREATED, BOOKING_RESCHEDULED or BOOKING_CANCELLED.</p>
@endsection
