@php
    // $call: one record from CallRecords. $variant: hero (latest call, open), list (calls tab) or timeline.
    $variant = $variant ?? 'list';
    $tone = $call['outcome']['tone'] ?? 'muted';
    $isAi = $call['source'] === 'blacksync';
    $who = $call['who'] ?: ($call['number'] ?? null);
    $turns = count($call['transcript']);
    $hasBody = $call['summary'] || $call['meeting'] || $call['next_step'] || $call['details'] || $turns || $call['notes'] !== '' || $call['recording'] || $call['call_url'];
    $open = $variant === 'hero';
    $agentName = $isAi ? (trim(explode('·', (string) $call['agent'])[0]) ?: 'Agent') : ($call['agent'] ?: 'You');
@endphp
<article class="ws-cc is-{{ $variant }} {{ $turns && $variant !== 'timeline' ? 'has-side' : '' }} is-{{ $tone }} {{ $hasBody ? '' : 'is-bare' }}" data-ws-callcard data-ws-timeline-kind="call" data-ws-search-text="{{ $who }} {{ $call['agent'] }} {{ $call['outcome']['label'] ?? '' }} {{ $call['summary'] }} {{ \Illuminate\Support\Str::limit($call['transcript_text'], 4000, '') }}">
    <header class="ws-cc-head">
        <span class="ws-cc-icon {{ $isAi ? 'is-ai' : '' }} {{ $call['missed'] ? 'is-missed' : '' }}">@include('workspace::partials.icon', ['name' => $isAi ? 'sparkles' : ($call['missed'] ? 'phone-missed' : 'phone'), 'size' => 15])</span>
        <div class="ws-cc-title">
            <strong>@if ($call['sales'] ?? false){{ $call['title'] }}@else{{ $call['direction'] === 'inbound' ? 'Inbound' : 'Outbound' }} {{ $isAi ? 'AI call' : 'call' }}{{ $who ? ' · '.$who : '' }}@endif</strong>
            <span class="ws-cc-meta">
                <span>{{ $call['agent'] ? ($isAi ? $call['agent'] : 'by '.$call['agent']) : $call['source_label'] }}</span>
                @if ($call['seconds'])<span>{{ \Webkul\Workspace\Services\CallRecords::duration($call['seconds']) }}</span>@endif
                <time datetime="{{ $call['at']?->toIso8601String() }}" title="{{ $call['at']?->format('M j, Y g:ia') }}">{{ $call['at']?->isToday() ? 'Today '.$call['at']->format('g:ia') : $call['at']?->format('M j, Y g:ia') }}</time>
            </span>
        </div>
        @if ($call['outcome'])<span class="ws-cc-outcome is-{{ $tone }}">{{ $call['outcome']['label'] }}</span>@endif
        <span class="ws-cc-source {{ $isAi ? 'is-ai' : '' }}">{{ $call['source_label'] }}</span>
        @if ($variant !== 'timeline' && bouncer()->hasPermission('activities.create'))
            @include('workspace::partials.remind-me', ['remindTitle' => 'follow up on the call'.($who ? ' with '.$who : ''), 'remindOrg' => isset($organization) ? $organization->id : ($call['organization_id'] ?? null), 'remindPerson' => null, 'remindClass' => 'is-ghost'])
        @endif
    </header>

    @if ($call['recording'])
        <div class="ws-cc-player" data-ws-player>
            <button type="button" class="ws-cc-play" data-ws-play aria-label="Play recording">@include('workspace::partials.icon', ['name' => 'play', 'size' => 16])</button>
            <div class="ws-cc-track"><input type="range" min="0" max="1000" value="0" step="1" data-ws-seek aria-label="Seek"><div class="ws-cc-fill" data-ws-fill></div></div>
            <span class="ws-cc-time" data-ws-time>0:00{{ $call['seconds'] ? ' / '.\Webkul\Workspace\Services\CallRecords::duration($call['seconds']) : '' }}</span>
            <button type="button" class="ws-cc-speed" data-ws-speed title="Playback speed">1×</button>
            <a class="ws-btn is-ghost is-sm is-icon" href="{{ $call['recording'] }}" target="_blank" rel="noopener noreferrer" download title="Download recording">@include('workspace::partials.icon', ['name' => 'download', 'size' => 14])</a>
            <audio preload="none" src="{{ $call['recording'] }}"></audio>
        </div>
    @elseif ($call['recording_page'] ?? null)
        <p class="ws-cc-norec">@include('workspace::partials.icon', ['name' => 'play', 'size' => 13]) The recording for this call is a web page, not an audio file. <a href="{{ $call['recording_page'] }}" target="_blank" rel="noopener noreferrer">Open recording page</a></p>
    @elseif ($call['call_url'] && $call['connected'] && $variant !== 'timeline')
        <p class="ws-cc-norec">@include('workspace::partials.icon', ['name' => 'play', 'size' => 13]) BlackSync hasn't shared the audio for this call with the CRM yet. The summary and transcript are here. <a href="{{ $call['call_url'] }}" target="_blank" rel="noopener noreferrer">View in BlackSync</a></p>
    @endif

    @if ($call['summary'])
        <p class="ws-cc-summary">{{ $call['summary'] }}</p>
    @endif

    @if ($call['meeting'] || $call['next_step'])
        <div class="ws-cc-facts">
            @if ($call['meeting'])
                <span class="ws-cc-fact is-good">@include('workspace::partials.icon', ['name' => 'calendar', 'size' => 13]) Meeting: {{ $call['meeting'] }}@if ($call['meeting_link']) · <a href="{{ $call['meeting_link'] }}" target="_blank" rel="noopener noreferrer">link</a>@endif</span>
            @endif
            @if ($call['next_step'] && strcasecmp($call['next_step'], 'meeting booked') !== 0)
                <span class="ws-cc-fact">@include('workspace::partials.icon', ['name' => 'arrow-right', 'size' => 13]) Next: {{ $call['next_step'] }}</span>
            @endif
        </div>
    @endif
    @if ($call['evidence'])
        <blockquote class="ws-cc-quote">“{{ \Illuminate\Support\Str::limit(str_replace("\n", ' ', $call['evidence']), 240) }}”</blockquote>
    @endif

    @if (($call['sales'] ?? false) && ($call['follow_up'] !== '' || $variant !== 'timeline'))
        <div class="ws-cc-facts">
            @if ($call['follow_up'] !== '')<details class="ws-cc-sec ws-cc-followup"><summary>@include('workspace::partials.icon', ['name' => 'mail', 'size' => 13]) Follow-up drafted</summary><pre>{{ $call['follow_up'] }}</pre></details>@endif
            <a class="ws-cc-fact" href="{{ $call['sales_url'] }}">@include('workspace::partials.icon', ['name' => 'arrow-right', 'size' => 13]) Edit result, notes and follow-up</a>
        </div>
    @endif

    @if ($call['type'] === 'communication' && $variant !== 'timeline')
        @include('workspace::partials.call-outcome', ['call' => $call['record']])
    @endif

    @if ($hasBody && ($canEdit || $call['notes'] !== '' || $call['details']))
        <div class="ws-cc-sections">
            @if ($canEdit || $call['notes'] !== '')
                <details class="ws-cc-sec" data-ws-cc-notes @if ($open || $call['notes'] !== '') open @endif>
                    <summary>@include('workspace::partials.icon', ['name' => 'note', 'size' => 14]) Notes @if ($call['notes'] !== '')<span class="ws-cc-dot"></span>@endif</summary>
                    @if ($canEdit)
                        <form method="POST" action="{{ $call['notes_url'] }}" class="ws-cc-notes">
                            @csrf
                            <textarea class="ws-textarea" name="notes" rows="{{ $call['notes'] !== '' ? 3 : 2 }}" maxlength="20000" placeholder="Add notes about this call…">{{ $call['notes'] }}</textarea>
                            <div class="ws-cc-notes-foot"><span class="ws-muted" data-ws-cc-saved></span><button type="submit" class="ws-btn is-sm is-primary">Save notes</button></div>
                        </form>
                    @else
                        <div class="ws-cc-notes-text">{{ $call['notes'] }}</div>
                    @endif
                </details>
            @endif
            @if ($call['details'])
                <details class="ws-cc-sec" @if ($open) open @endif>
                    <summary>@include('workspace::partials.icon', ['name' => 'list', 'size' => 14]) Details from the call</summary>
                    <dl class="ws-cc-details">
                        @foreach ($call['details'] as [$label, $value])<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach
                    </dl>
                </details>
            @endif
        </div>
    @endif

    @if ($call['type'] === 'communication' && $canEdit && $variant === 'list')
        <details class="ws-transcript-edit"><summary class="ws-link">{{ $call['transcript_text'] !== '' ? 'Edit transcript' : 'Add transcript' }}</summary>
            <form method="POST" action="{{ route('admin.workspace.communications.transcript', $call['id']) }}" data-ws-ajax>@csrf
                <label class="ws-field"><textarea class="ws-textarea" name="transcript" rows="5" required maxlength="100000">{{ $call['transcript_text'] }}</textarea></label>
                <button class="ws-btn is-sm" type="submit">Save & summarize</button>
            </form>
        </details>
    @endif
    @if ($turns)
                <details class="ws-cc-sec ws-cc-side" data-ws-cc-transcript @if ($variant !== 'timeline') open @endif>
                    <summary>@include('workspace::partials.icon', ['name' => 'chat', 'size' => 14]) Transcript <span class="ws-muted">· {{ $turns }} {{ \Illuminate\Support\Str::plural('line', $turns) }}</span></summary>
                    <div class="ws-cc-transcript">
                        <input class="ws-input ws-cc-find" type="search" placeholder="Find in transcript" data-ws-cc-find>
                        @foreach ($call['transcript'] as $turn)
                            <div class="ws-cc-turn is-{{ $turn['side'] }}">
                                @if ($turn['side'] !== 'other')<b>{{ $turn['side'] === 'agent' ? $agentName : ($call['who'] ?: 'Contact') }}</b>@endif
                                <p>{{ $turn['text'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
</article>
