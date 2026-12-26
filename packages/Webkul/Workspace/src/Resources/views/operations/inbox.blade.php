@extends('workspace::layouts.app')
@section('title', 'Inbox')
@section('page-class', 'ws-conversations ws-mail-app')
@push('styles')
    @vite(['resources/js/inbox.tsx'], 'build')
@endpush
@section('content')
    @if(session('success'))<p class="ws-mail-flash" role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<p class="ws-mail-flash is-error" role="alert">{{ $errors->first() }}</p>@endif
    @include('workspace::partials.comms-switch', ['active' => 'email', 'unreadEmail' => $data['unread'] ?? null])
    <div id="blacksync-inbox" class="bs-mail-root">
        <noscript>
            <h1>Inbox</h1>
            @foreach($data['threads'] as $thread)<p><a href="{{ route('admin.workspace.inbox.index', ['message' => $thread['id']]) }}">{{ $thread['subject'] }}</a> · {{ $thread['from'] }}</p>@endforeach
        </noscript>
    </div>
    <script type="application/json" id="blacksync-inbox-data">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
