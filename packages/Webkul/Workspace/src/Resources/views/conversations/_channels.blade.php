<nav class="ws-tabs" aria-label="Conversation channels">
    @foreach (\Webkul\Workspace\Http\Controllers\ConversationController::CHANNELS as $key => $label)
        <a href="{{ route('admin.workspace.conversations.index', ['channel' => $key]) }}" class="ws-tab {{ $channel === $key ? 'is-active' : '' }}" @if ($channel === $key) aria-current="page" @endif>
            {{ $label }}@if (($counts[$key] ?? 0) > 0)<span class="ws-tab-count">{{ $counts[$key] }}</span>@endif
        </a>
    @endforeach
</nav>
