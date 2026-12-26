@php
    $fuEngine = app(\Webkul\Workspace\Platform\Sequences::class);
    $fuRuns = $fuEngine->runsFor($organization->id);
    $fuRunning = $fuRuns->where('status', 'active');
    $fuOn = $fuEngine->all()->where('status', 'active')->reject(fn ($s) => $fuRunning->contains('sequence_id', $s->id));
    $fuSteps = $fuEngine->all()->keyBy('id');
@endphp
@if ($fuRuns->isNotEmpty() || ($canEdit && $fuOn->isNotEmpty()))
<section class="ws-card-box ws-follow-ups">
    <header class="ws-card-box-head"><span>Follow-ups</span><a class="ws-btn is-ghost is-sm" href="{{ route('admin.workspace.sequences.index') }}">Manage</a></header>
    <div class="ws-card-box-body">
        @foreach ($fuRuns->take(4) as $run)
            @php $total = count($fuSteps->get($run->sequence_id ?? 0)?->steps ?? []); @endphp
            <div class="ws-fu-run">
                <div><strong>{{ $run->title }}</strong>
                    <small class="ws-muted">@if ($run->status === 'active')Step {{ min(($run->step ?? 0) + 1, max(1, $total)) }} of {{ $total }}@if ($run->due_at) · next {{ \Carbon\Carbon::parse($run->due_at)->diffForHumans() }}@endif @elseif ($run->status === 'done')Finished @else Stopped{{ ! empty($run->stop_reason) ? ': '.$run->stop_reason : '' }}@endif</small></div>
                @if ($canEdit && $run->status === 'active')<form method="POST" action="{{ route('admin.workspace.sequences.stop', $run->id) }}">@csrf<button class="ws-btn is-ghost is-sm">Stop</button></form>@endif
            </div>
        @endforeach
        @if ($canEdit && $fuOn->isNotEmpty())
            <form method="POST" action="{{ route('admin.workspace.sequences.enroll', $organization->id) }}" class="ws-fu-add" data-ws-confirm="Start this follow-up for {{ $organization->name }}? Its texts and emails send automatically until they reply.">@csrf
                <select class="ws-select is-sm" name="sequence_id" required aria-label="Follow-up">@foreach ($fuOn as $s)<option value="{{ $s->id }}">{{ $s->title }} ({{ count($s->steps) }} steps)</option>@endforeach</select>
                <button class="ws-btn is-sm">Start</button>
            </form>
        @endif
    </div>
</section>
@endif
