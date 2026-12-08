@if ($brief)
    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
        <span class="ws-temp is-{{ $brief['temperature'] ?? 'warm' }}">@lang('workspace::app.ai.brief.temperature.'.($brief['temperature'] ?? 'warm'))</span>
        @if (! empty($generatedAt))
            <span class="ws-faint" style="font-size: 11.5px;">@lang('workspace::app.ai.brief.generated', ['time' => \Webkul\Workspace\Services\Presenter::ago($generatedAt), 'name' => $generatedBy ?? '—'])</span>
        @endif
    </div>
    <p class="ws-ai-summary">{{ $brief['summary'] ?? '' }}</p>
    @if (! empty($brief['next_steps']))
        <h4>@lang('workspace::app.ai.brief.next-steps')</h4>
        <ul>
            @foreach ($brief['next_steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ul>
    @endif
    @if (! empty($brief['risks']))
        <h4>@lang('workspace::app.ai.brief.risks')</h4>
        <ul>
            @foreach ($brief['risks'] as $risk)
                <li>{{ $risk }}</li>
            @endforeach
        </ul>
    @endif
@else
    <p class="ws-muted" style="margin: 0;">@lang('workspace::app.ai.brief.empty')</p>
@endif
