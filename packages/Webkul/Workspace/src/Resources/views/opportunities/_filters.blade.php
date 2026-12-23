<form method="GET" class="ws-toolbar" data-ws-autosubmit>
<select class="ws-select" name="industry" aria-label="Industry"><option value="">All industries</option><option value="unclassified" @selected(request('industry')==='unclassified')>Unclassified</option>@foreach($industries as $item)<option value="{{ $item->id }}" @selected(request('industry')==$item->id)>{{ $item->name }}</option>@endforeach</select>
<select class="ws-select" name="channel" aria-label="Inbound or outbound"><option value="">Inbound &amp; outbound</option><option value="inbound" @selected(request('channel')==='inbound')>Inbound board (website leads)</option><option value="outbound" @selected(request('channel')==='outbound')>Outbound</option><option value="unknown" @selected(request('channel')==='unknown')>Not known yet</option></select>
    @if (! empty($keep))
        @foreach ($keep as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
    @endif

    <label class="ws-filter-chip">
        @include('workspace::partials.icon', ['name' => 'trophy', 'size' => 14])
        <select name="pipeline">
            @foreach ($pipelines as $option)
                <option value="{{ $option->id }}" @selected($option->id === $pipeline->id)>{{ $option->name }}</option>
            @endforeach
        </select>
    </label>

    <label class="ws-filter-chip">
        @include('workspace::partials.icon', ['name' => 'calendar', 'size' => 14])
        <span class="ws-muted">@lang('workspace::app.opportunities.close-date'):</span>
        <select name="close">
            @foreach (trans('workspace::app.opportunities.close') as $key => $label)
                <option value="{{ $key === 'all' ? '' : $key }}" @selected(($filters['close'] ?? '') === ($key === 'all' ? '' : $key))>{{ $label }}</option>
            @endforeach
        </select>
    </label>

    <label class="ws-filter-chip">
        @include('workspace::partials.icon', ['name' => 'users', 'size' => 14])
        <select name="owner">
            <option value="">@lang('workspace::app.common.all-users')</option>
            <option value="me" @selected(($filters['owner'] ?? '') === 'me')>@lang('workspace::app.common.me')</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected(($filters['owner'] ?? '') == $user->id)>{{ $user->name }}</option>
            @endforeach
        </select>
    </label>

    @if (! empty($withStage))
        <label class="ws-filter-chip">
            @include('workspace::partials.icon', ['name' => 'layers', 'size' => 14])
            <select name="stage">
                <option value="">@lang('workspace::app.opportunities.all-stages')</option>
                @foreach ($stages as $stage)
                    <option value="{{ $stage->id }}" @selected(($filters['stage'] ?? '') == $stage->id)>{{ $stage->name }}</option>
                @endforeach
            </select>
        </label>
    @endif

    <div class="ws-search-inline">
        @include('workspace::partials.icon', ['name' => 'search', 'size' => 14])
        <input class="ws-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="@lang('workspace::app.common.search')">
    </div>

    @if (array_filter(\Illuminate\Support\Arr::except($filters, ['pipeline'])))
        <a class="ws-btn is-ghost is-sm" href="{{ url()->current() }}?pipeline={{ $pipeline->id }}">@lang('workspace::app.common.clear')</a>
    @endif

    <span class="ws-spacer"></span>
    {{ $slot ?? '' }}
</form>
