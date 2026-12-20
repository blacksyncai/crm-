@php
    // Always passed in explicitly: a loop variable named $message could otherwise leak in.
    $analysis = $message->data['analysis'] ?? null;
    $isCall = $message->kind === 'call';
    $recording = $message->data['recording_url'] ?? null;
    $recording = is_string($recording) && str_starts_with($recording, 'https://') ? $recording : null;
    $seconds = (int) ($message->data['duration_seconds'] ?? 0);
    $remote = $message->direction === 'inbound' ? $message->from_number : $message->to_number;
    $digits = substr(preg_replace('/\D/', '', (string) $remote), -10);
    $who = $phoneNames[$digits] ?? null;
@endphp
<div class="ws-event ws-call-card" data-ws-timeline-kind="{{ $message->kind }}" data-ws-has-summary="{{ $analysis ? '1' : '0' }}" data-ws-search-text="{{ $who }} {{ $remote }} {{ $message->status }}">
    <span class="ws-type-icon is-{{ $isCall ? 'call' : 'note' }}">@include('workspace::partials.icon', ['name' => $isCall ? ($message->status === 'no-answer' || $message->status === 'missed' ? 'phone-missed' : 'phone') : 'chat', 'size' => 14])</span>
    <div style="min-width: 0;">
        <div class="ws-event-head">
            <span class="ws-event-title">{{ ucfirst((string) $message->direction) }} {{ $isCall ? 'call' : 'text' }}{{ $who ? ' · '.$who : '' }}</span>
            <span class="ws-tag">{{ str_replace(['-', '_'], ' ', (string) $message->status) }}</span>
            @if ($seconds)<span class="ws-muted">{{ gmdate($seconds >= 3600 ? 'G:i:s' : 'i:s', $seconds) }}</span>@endif
            <span class="ws-event-time">{{ $message->created_at?->format('M j, Y g:ia') }}</span>
        </div>
        <p class="ws-muted ws-call-numbers">{{ $message->from_number }} → {{ $message->to_number }}@if ($message->user) · {{ $message->user->name }}@endif @if (is_string($message->data['agent_name'] ?? null)) · AI agent {{ $message->data['agent_name'] }}@endif</p>

        @if ($recording)
            <div class="ws-call-player">
                <audio controls preload="none" src="{{ $recording }}"></audio>
                <a class="ws-btn is-ghost is-sm is-icon" href="{{ $recording }}" target="_blank" rel="noopener noreferrer" title="Open recording">@include('workspace::partials.icon', ['name' => 'external', 'size' => 13])</a>
            </div>
        @endif

        @if ($analysis)
            <div class="ws-call-analysis">
                <strong>@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 13]) Call summary</strong>
                @if (is_string($analysis['summary'] ?? null))<p>{{ $analysis['summary'] }}</p>@endif
                @if (is_string($analysis['outcome'] ?? null) && $analysis['outcome'] !== '')<p class="ws-muted">Outcome: {{ $analysis['outcome'] }}</p>@endif
                @if (is_array($analysis['next_steps'] ?? null) && $analysis['next_steps'])
                    <ul>@foreach ($analysis['next_steps'] as $step)@if (is_string($step))<li>{{ $step }}</li>@endif @endforeach</ul>
                @endif
            </div>
        @elseif (($message->data['analysis_status'] ?? '') === 'needs_setup')
            <p class="ws-help">Transcript saved. Connect the AI provider in Settings → Email & calling to summarize it.</p>
        @endif

        @if ($message->body)
            <details class="ws-transcript">
                <summary>{{ $isCall ? 'Transcript' : 'Message' }} <span class="ws-muted">· {{ number_format(str_word_count($message->body)) }} words</span></summary>
                <div class="ws-transcript-body">{{ $message->body }}</div>
            </details>
        @elseif ($isCall && ! $recording)
            <p class="ws-muted" style="font-size: 12px; margin: 6px 0 0;">No recording or transcript for this call.</p>
        @endif

        @if ($canEdit && $isCall)
            <details class="ws-transcript-edit"><summary class="ws-link">{{ $message->body ? 'Edit transcript' : 'Add transcript' }}</summary>
                <form method="POST" action="{{ route('admin.workspace.communications.transcript', $message->id) }}" data-ws-ajax>@csrf
                    <label class="ws-field"><textarea class="ws-textarea" name="transcript" rows="5" required maxlength="100000">{{ $message->body }}</textarea></label>
                    <button class="ws-btn is-sm" type="submit">Save & summarize</button>
                </form>
            </details>
        @endif
    </div>
</div>
