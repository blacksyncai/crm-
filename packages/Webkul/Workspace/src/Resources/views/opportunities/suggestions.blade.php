@extends('workspace::layouts.app')

@section('title', 'Suggested stage moves')

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <div>
                <h1 class="ws-page-title">Suggested stage moves</h1>
                <p class="ws-muted ws-sugg-lede">Jarvis read each lead's emails and meetings and suggests where its deal belongs. Nothing moves until you approve.</p>
            </div>
            <div class="ws-page-actions">
                <a class="ws-btn is-sm" href="{{ route('admin.workspace.opportunities.index') }}">@include('workspace::partials.icon', ['name' => 'trophy', 'size' => 14]) Pipeline</a>
            </div>
        </div>
    </div>

    @if (session('success'))<p class="ws-sugg-flash" role="status">{{ session('success') }}</p>@endif

    @if ($checked < $total)
        <p class="ws-muted ws-sugg-progress">Read {{ number_format($checked) }} of {{ number_format($total) }} leads so far. More suggestions appear as the rest are read (about a hundred every five minutes).</p>
    @endif

    @if (! $suggestions)
        <div class="ws-empty ws-sugg-empty">
            <strong>No moves to suggest right now.</strong>
            <span>Every deal Jarvis has read is already at or past what its emails show.</span>
        </div>
    @else
        <form method="POST" action="{{ route('admin.workspace.opportunities.suggestions.apply') }}" class="ws-sugg" data-ws-sugg>
            @csrf
            <input type="hidden" name="confirmed" value="1">
            <div class="ws-sugg-bar">
                <label class="ws-sugg-all"><input type="checkbox" data-ws-sugg-all checked> <span>Select all ({{ count($suggestions) }})</span></label>
                <button type="submit" class="ws-btn is-primary is-sm" data-ws-sugg-go>Approve selected (<span data-ws-sugg-count>{{ count($suggestions) }}</span>)</button>
            </div>
            <ul class="ws-sugg-list">
                @foreach ($suggestions as $s)
                    <li class="ws-sugg-item">
                        <label class="ws-sugg-check"><input type="checkbox" name="deal_ids[]" value="{{ $s['deal_id'] }}" checked></label>
                        <div class="ws-sugg-main">
                            <div class="ws-sugg-head">
                                <a class="ws-sugg-company" href="{{ route('admin.workspace.leads.view', $s['organization_id']) }}">{{ $s['company'] }}</a>
                                <span class="ws-muted">{{ $s['title'] }}@if($s['contact']) · {{ $s['contact'] }}@endif · {{ $s['pipeline'] }}</span>
                            </div>
                            <div class="ws-sugg-move">
                                <span class="ws-sugg-stage">{{ $s['from_stage'] }}</span>
                                @include('workspace::partials.icon', ['name' => 'arrow-right', 'size' => 14])
                                <span class="ws-sugg-stage is-to">{{ $s['to_stage'] }}</span>
                                <span class="ws-sugg-why">{{ $s['reason'] }}</span>
                                @if ($s['waiting_on_us'])<span class="ws-sugg-flag">Waiting on your reply</span>@elseif(($s['quiet_days'] ?? 0) >= 21)<span class="ws-sugg-flag is-quiet">Quiet {{ $s['quiet_days'] }} days</span>@endif
                            </div>
                            <ol class="ws-sugg-evidence">
                                @foreach ($s['evidence'] as $e)
                                    <li><time>{{ \Webkul\Workspace\Services\StageAdvisor::day($e['at']) }}</time>
                                        @if ($e['email_id'])<a href="{{ route('admin.workspace.inbox.index', ['message' => $e['email_id']]) }}">{{ $e['text'] }}</a>@else<span>{{ $e['text'] }}</span>@endif
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        <button type="button" class="ws-btn is-ghost is-sm ws-sugg-dismiss" data-ws-sugg-dismiss="{{ route('admin.workspace.opportunities.suggestions.dismiss', $s['deal_id']) }}" title="Not right: hide this suggestion">Not right</button>
                    </li>
                @endforeach
            </ul>
        </form>
    @endif
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-ws-sugg]');
    if (!form) return;
    const boxes = () => [...form.querySelectorAll('input[name="deal_ids[]"]')];
    const count = () => { const n = boxes().filter(b => b.checked).length; form.querySelector('[data-ws-sugg-count]').textContent = n; form.querySelector('[data-ws-sugg-go]').disabled = !n; };
    form.querySelector('[data-ws-sugg-all]').addEventListener('change', e => { boxes().forEach(b => b.checked = e.target.checked); count(); });
    form.addEventListener('change', e => { if (e.target.name === 'deal_ids[]') count(); });
    form.addEventListener('submit', e => { const n = boxes().filter(b => b.checked).length; if (!confirm('Move ' + n + ' deal' + (n > 1 ? 's' : '') + ' to the suggested stages?')) e.preventDefault(); });
    form.querySelectorAll('[data-ws-sugg-dismiss]').forEach(btn => btn.addEventListener('click', async () => {
        btn.disabled = true;
        const r = await fetch(btn.dataset.wsSuggDismiss, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || form._token.value } });
        if (r.ok) { btn.closest('.ws-sugg-item').remove(); count(); } else btn.disabled = false;
    }));
})();
</script>
@endpush
