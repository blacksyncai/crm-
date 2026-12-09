@php
    $analysis = $fit?->analysis ?? [];
    $tools = collect($fit?->signals['tools'] ?? []);
    $canEdit = bouncer()->hasPermission('workspace.edit');
@endphp
<section class="ws-ai-card ws-fit-card" style="margin-top: 0; margin-bottom: 16px;" data-ws-fit>
    <div class="ws-card-box-head">
        <span>@include('workspace::partials.icon', ['name' => 'bolt', 'size' => 14]) @lang('workspace::app.blacksync.card-title')</span>
        @if ($fit?->score !== null)
            <span class="ws-fit-score is-{{ $fit->fit }}" title="@lang('workspace::app.blacksync.score')">{{ $fit->score }}<small>/100</small></span>
        @endif
    </div>
    <div class="ws-card-box-body" data-ws-fit-body>
        @if ($fit?->score !== null)
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                <span class="ws-temp is-{{ $fit->fit === 'none' ? 'cold' : $fit->fit }}">@lang('workspace::app.blacksync.bands.'.$fit->fit)</span>
                <span class="ws-faint" style="font-size: 11.5px;">
                    @lang('workspace::app.blacksync.source.'.($fit->source ?? 'rules')) · {{ \Webkul\Workspace\Services\Presenter::ago($fit->analyzed_at) }}
                    @if (! empty($analysis['confidence'])) · @lang('workspace::app.blacksync.confidence', ['level' => $analysis['confidence']]) @endif
                </span>
            </div>
            <p class="ws-ai-summary">{{ $analysis['summary'] ?? '' }}</p>

            @if (! empty($analysis['use_cases']))
                <h4>@lang('workspace::app.blacksync.use-cases')</h4>
                <ul>
                    @foreach ($analysis['use_cases'] as $useCase)
                        <li><strong>{{ $useCase['title'] }}</strong> — {{ $useCase['why'] }}</li>
                    @endforeach
                </ul>
            @endif

            @if (! empty($analysis['integration_points']))
                <h4>@lang('workspace::app.blacksync.integration')</h4>
                <ul>
                    @foreach ($analysis['integration_points'] as $point)
                        <li><strong>{{ $point['system'] }}</strong> — {{ $point['how'] }}</li>
                    @endforeach
                </ul>
            @elseif ($tools->isNotEmpty())
                <h4>@lang('workspace::app.blacksync.stack')</h4>
                <p class="ws-muted" style="margin: 0;">{{ $tools->pluck('label')->implode(', ') }}</p>
            @endif

            @if (! empty($analysis['pitch']))
                <h4 style="display: flex; align-items: center; justify-content: space-between;">
                    @lang('workspace::app.blacksync.pitch')
                    <button type="button" class="ws-btn is-ghost is-sm" data-ws-copy-text="{{ $analysis['pitch'] }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 12]) @lang('workspace::app.common.copy')</button>
                </h4>
                <p class="ws-ai-summary">{{ $analysis['pitch'] }}</p>
            @endif

            @if (! empty($analysis['first_step']))
                <h4>@lang('workspace::app.blacksync.first-step')</h4>
                <p class="ws-ai-summary">{{ $analysis['first_step'] }}@if (! empty($analysis['decision_maker'])) <span class="ws-faint">· @lang('workspace::app.blacksync.decision-maker'): {{ $analysis['decision_maker'] }}</span>@endif</p>
            @endif

            @if (! empty($analysis['objections']))
                <h4>@lang('workspace::app.blacksync.objections')</h4>
                <ul>
                    @foreach ($analysis['objections'] as $objection)
                        <li>{{ $objection }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($fit->error && ! ($fit->signals['website_ok'] ?? false) && $fit->website)
                <p class="ws-faint" style="font-size: 11.5px; margin: 10px 0 0;">@lang('workspace::app.blacksync.website-unread', ['error' => \Illuminate\Support\Str::limit($fit->error, 120)])</p>
            @endif
        @else
            <p class="ws-muted" style="margin: 0;">@lang('workspace::app.blacksync.not-analyzed')</p>
        @endif

        <form class="ws-fit-form" method="POST" action="{{ route('admin.workspace.blacksync.analyze', $organization->id) }}" data-ws-fit-form>
            @csrf
            @if ($canEdit)
                <input class="ws-input is-sm" name="website" value="{{ $fit?->website }}" placeholder="@lang('workspace::app.blacksync.website-placeholder')" aria-label="@lang('workspace::app.blacksync.website')" maxlength="255">
            @endif
            <button type="submit" class="ws-btn is-ai is-sm">
                @include('workspace::partials.icon', ['name' => 'refresh', 'size' => 12]) {{ $fit?->score !== null ? trans('workspace::app.blacksync.reanalyze') : trans('workspace::app.blacksync.analyze') }}
            </button>
        </form>
    </div>
</section>
