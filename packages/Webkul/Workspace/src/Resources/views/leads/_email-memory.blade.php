{{-- What the synced mailboxes and calendars say about this lead, the channel it came through, and any stage Jarvis suggests. --}}
@php
    $m = $emailMemory;
    $day = fn ($at) => \Webkul\Workspace\Services\StageAdvisor::day($at);
    $channel = $leadProfile?->channel;
@endphp
<section class="ws-card-box ws-memory" data-ws-memory>
    <header class="ws-card-box-head">
        <span>@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14]) Email memory</span>
        @if ($channel && $channel !== 'unknown')
            <span class="ws-memory-channel is-{{ $channel }}" title="{{ $leadProfile->channel_reason }}">{{ ucfirst($channel) }}</span>
        @endif
    </header>
    <div class="ws-card-box-body">
        <p class="ws-memory-summary">{{ $m['ai_summary'] ?? $m['summary'] }}</p>
        @if ($channel && $channel !== 'unknown' && $leadProfile->channel_reason)
            <p class="ws-memory-note">{{ ucfirst($channel) }}: {{ $leadProfile->channel_reason }}</p>
        @endif

        @foreach ($m['suggestions'] ?? [] as $s)
            <form method="POST" action="{{ route('admin.workspace.opportunities.suggestions.apply') }}" class="ws-memory-suggest" onsubmit="return confirm('Move this deal to {{ e($s['to_stage']) }}?')">
                @csrf
                <input type="hidden" name="deal_ids[]" value="{{ $s['deal_id'] }}"><input type="hidden" name="confirmed" value="1">
                <div>
                    <strong>Suggested stage</strong>
                    <span>{{ $s['from_stage'] }} → <b>{{ $s['to_stage'] }}</b> · {{ $s['reason'] }}</span>
                </div>
                @if ($canEdit)<button type="submit" class="ws-btn is-sm is-primary">Approve</button>@endif
            </form>
        @endforeach

        @if (! empty($m['timeline']))
            <details class="ws-memory-more">
                <summary>Recent emails ({{ $m['facts']['emails'] }})</summary>
                <ol class="ws-memory-list">
                    @foreach (array_slice($m['timeline'], 0, 8) as $row)
                        <li>
                            <time>{{ $day($row['at']) }}</time>
                            <a href="{{ route('admin.workspace.inbox.index', ['message' => $row['id']]) }}"><span class="ws-memory-dir is-{{ $row['direction'] }}">{{ $row['direction'] === 'out' ? 'You' : 'Them' }}</span> {{ $row['subject'] ?: '(no subject)' }}</a>
                        </li>
                    @endforeach
                </ol>
                @if (! empty($m['matched_by']))<p class="ws-memory-note">Found by {{ implode(', ', $m['matched_by']) }}.</p>@endif
            </details>
        @endif
    </div>
</section>
