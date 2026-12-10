@extends('workspace::layouts.app')
@section('title', 'Industries')
@include('workspace::industries.styles')
@section('content')
<div class="ws-page-head"><div class="ws-page-title-row"><h1 class="ws-page-title">Industries</h1><span class="ws-tag">Industry Explorer</span></div></div>
<div class="ie-body">
<p class="ie-intro">Find your strongest markets. Explore every company, contact and deal by industry, with live pipeline performance and clear next steps.</p>
@if(session('success'))<div class="ie-flash" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ie-flash" role="alert">{{ $errors->first() }}</div>@endif
@include('workspace::industries.metrics',['metrics'=>$totals])
@if(bouncer()->hasPermission('workspace.edit'))
<div class="ie-inline"><form method="POST" action="{{ route('admin.workspace.industries.store') }}" class="ie-inline">@csrf<label for="ie-new-name" class="ws-muted">Create an industry</label><input id="ie-new-name" class="ws-input" name="name" maxlength="120" required placeholder="e.g. Healthcare"><button class="ws-btn" type="submit">Create industry</button></form><form method="POST" action="{{ route('admin.workspace.industries.classify') }}">@csrf<button class="ws-btn" type="submit">Review classification</button></form></div>
@endif
<div class="ie-grid">
@foreach($cards as $card)
<a class="ie-card" href="{{ route('admin.workspace.industries.show',$card['id']) }}" data-industry="{{ $card['name'] }}">
<h2>{{ $card['name'] }} <span aria-hidden="true">@include('workspace::partials.icon',['name'=>'external','size'=>14])</span></h2>
<div class="ie-count">{{ number_format($card['metrics']['leads']) }} <small>company leads</small></div>
<small class="ws-muted">{{ $card['metrics']['contacts'] }} contacts · {{ $card['metrics']['opportunities'] }} opportunities</small>
<div class="ie-stats">@foreach(['new'=>'New prospects','contacted'=>'Contacted','discovery'=>'Discovery booked','demo'=>'Demos sent','active'=>'Active opportunities','customers'=>'Customers','lost'=>'Lost / nurture'] as $key=>$label)<div class="ie-stat"><span>{{ $label }}</span><b>{{ $card['metrics'][$key] }}</b></div>@endforeach</div>
<div class="ie-bottom"><b>{{ \Webkul\Workspace\Services\Presenter::money($card['metrics']['pipeline_value'],true) }} pipeline</b><span>{{ $card['metrics']['conversion'] === null ? '—' : $card['metrics']['conversion'].'%' }} conversion</span></div>
<div class="ie-bottom"><span>{{ $card['metrics']['overdue'] }} overdue follow-ups</span>@if($card['id']==='unclassified')<b>Review matches →</b>@else<span>{{ $card['metrics']['win_rate'] === null ? '—' : $card['metrics']['win_rate'].'%' }} win rate</span>@endif</div>
</a>
@endforeach
</div>
@include('workspace::industries.definitions')
</div>
@endsection
