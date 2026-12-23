@extends('workspace::settings._layout')
@section('title', 'Sync status')
@section('settings')
<header><h1>Sync status</h1><p>Every sync at a glance: working or not, when it last worked, and what went wrong. This page only reads; it changes nothing.</p></header>
<div class="ws-sync-summary">
    <span class="is-up">{{ $summary['up'] }} working</span>
    <span class="is-warn">{{ $summary['warn'] }} need a look</span>
    <span class="is-down">{{ $summary['down'] }} down</span>
    <span class="is-off">{{ $summary['off'] }} off</span>
</div>
@foreach($rows as $group => $items)
<section class="ws-section ws-sync-group">
    <header>{{ $group }}</header>
    <ul class="ws-sync-list">
        @foreach($items as $row)
        <li class="ws-sync-row is-{{ $row['state'] }}">
            <span class="ws-sync-dot" aria-hidden="true"></span>
            <div class="ws-sync-main">
                <strong>{{ $row['name'] }}</strong>
                <small>{{ $row['detail'] }}</small>
                @if($row['error'])<p class="ws-sync-error">{{ $row['error'] }}</p>@endif
            </div>
            <div class="ws-sync-meta">
                <span class="ws-sync-state">{{ ['up' => 'Working', 'warn' => 'Check', 'down' => 'Down', 'off' => 'Off'][$row['state']] }}</span>
                <small>@if($row['last_ok'])Last worked {{ $row['last_ok']->diffForHumans() }}<br><time datetime="{{ $row['last_ok']->toIso8601String() }}">{{ $row['last_ok']->copy()->setTimezone(config('app.display_timezone', config('app.timezone')))->format('M j, g:i A') }}</time>@else No success recorded @endif</small>
            </div>
        </li>
        @endforeach
    </ul>
</section>
@endforeach
@endsection
