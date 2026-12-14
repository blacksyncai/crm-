@extends('workspace::settings._layout')
@section('title','Lead sources')
@section('settings')
<header><h1>Lead sources</h1><p>Original acquisition is preserved. Later interactions are recorded separately.</p></header>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@foreach($sources as $source)<details class="ws-section" style="margin:12px 0"><summary style="padding:16px">{{ $source->label }} · {{ $source->active?'Active':'Hidden from new selections' }}</summary><form method="POST" action="{{ route('admin.workspace.operations.sources.save') }}" class="ws-section-body">@csrf<input type="hidden" name="id" value="{{ $source->id }}">@include('workspace::operations.source-fields')<button class="ws-btn" type="submit">Save source</button></form></details>@endforeach
<details class="ws-section"><summary style="padding:16px">Add lead source</summary><form method="POST" action="{{ route('admin.workspace.operations.sources.save') }}" class="ws-section-body">@csrf @include('workspace::operations.source-fields',['source'=>null])<button class="ws-btn is-primary" type="submit">Create source</button></form></details>
@endsection
