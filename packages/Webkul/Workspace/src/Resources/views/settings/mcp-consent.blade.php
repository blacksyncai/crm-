@extends('workspace::layouts.app')
@section('title', 'Authorize AI connector')
@section('content')
@php($canEdit = bouncer()->hasPermission('workspace.edit'))
<div class="ws-page-body is-padded"><section class="ws-section" style="max-width:640px;margin:32px auto"><header><h1>Connect {{ $client->data['name'] }}</h1></header><div class="ws-section-body">
<p>This application is requesting access to your BlackSync CRM as <strong>{{ auth()->guard('user')->user()->email }}</strong>. Your role and record access still apply.</p>
<form method="POST" action="{{ route('admin.workspace.mcp.accept') }}">@csrf
@foreach(request()->only(['client_id','redirect_uri','response_type','code_challenge','code_challenge_method','state','scope','resource']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
<label style="display:flex;gap:8px;align-items:flex-start;margin:12px 0"><input type="checkbox" checked disabled><span><strong>Read</strong><br><span class="ws-muted">Companies, contacts, opportunities, tasks, tickets, timelines and reports.</span></span></label>
@if($canEdit)
<label style="display:flex;gap:8px;align-items:flex-start;margin:12px 0"><input type="checkbox" name="grant_write" value="1" @checked(in_array('write',$scopes))><span><strong>Make changes</strong><br><span class="ws-muted">Create and update companies, contacts and opportunities, move deals, add notes, tasks, follow-ups and tickets, assign records.</span></span></label>
<label style="display:flex;gap:8px;align-items:flex-start;margin:12px 0"><input type="checkbox" name="grant_manage" value="1" @checked(in_array('manage',$scopes))><span><strong>Full management</strong><br><span class="ws-muted">Delete and merge records, bulk imports and design pipelines. These always ask you to confirm first and can be undone.</span></span></label>
@endif
<p class="ws-muted">It never sees passwords, API keys or connected-account secrets. Every change is logged in Settings → AI Integrations.</p>
<p class="ws-help">Callback: {{ parse_url(request('redirect_uri'), PHP_URL_HOST) }}</p>
<div style="display:flex;gap:12px;margin-top:20px"><button class="ws-btn" name="decision" value="deny">Cancel</button><button class="ws-btn is-primary" name="decision" value="allow">Allow access</button></div></form></div></section></div>
@endsection
