{{-- Email, calls and texts side by side at the top of the inbox and the conversations feed. --}}
@php
    $switchCounts = \Webkul\Workspace\Http\Controllers\ConversationController::switchCounts(bouncer()->getAuthorizedUserIds(), $unreadEmail ?? null);
    $switchItems = [
        'email' => ['Email', 'mail', route('admin.workspace.inbox.index'), 'unread'],
        'calls' => ['Calls', 'phone', route('admin.workspace.conversations.index', ['channel' => 'calls']), 'today'],
        'texts' => ['Texts', 'chat', route('admin.workspace.conversations.index', ['channel' => 'texts']), 'new'],
        'missed' => ['Missed', 'phone-missed', route('admin.workspace.conversations.index', ['channel' => 'missed']), 'to call back'],
    ];
@endphp
<nav class="ws-comms-switch" aria-label="Inbox channels">
    @foreach ($switchItems as $key => [$label, $icon, $href, $hint])
        <a href="{{ $href }}" class="ws-comms-tab is-{{ $key }} {{ ($active ?? '') === $key ? 'is-active' : '' }}" @if (($active ?? '') === $key) aria-current="page" @endif>
            <span class="ws-comms-icon">@include('workspace::partials.icon', ['name' => $icon, 'size' => 18])</span>
            <span class="ws-comms-text"><strong>{{ $label }}</strong>@if (($switchCounts[$key] ?? 0) > 0)<small>{{ $switchCounts[$key] > 999 ? '999+' : $switchCounts[$key] }} {{ $hint }}</small>@endif</span>
        </a>
    @endforeach
</nav>
