@php
    // $call: a call record. Shows its outcome and, with edit access, a menu to change it.
    $outcomeNow = \Webkul\Workspace\Platform\CallOutcomes::of($call);
    $canSetOutcome = bouncer()->hasPermission('workspace.edit');
    $outcomeSource = match ($outcomeNow['source'] ?? null) {
        'ai' => 'AI'.(isset($outcomeNow['confidence']) ? ' · '.round($outcomeNow['confidence'] * 100).'%' : ''),
        'network' => 'Automatic',
        'user' => 'Set by '.($outcomeNow['set_by'] ?? 'your team'),
        default => null,
    };
@endphp
<div class="ws-outcome is-{{ $outcomeNow['tone'] ?? 'none' }}" data-ws-outcome="{{ route('admin.workspace.calls.outcome', $call->id) }}">
    @if ($canSetOutcome)
        <select class="ws-outcome-select" data-ws-outcome-select aria-label="Call outcome">
            <option value="" @selected(! $outcomeNow)>Call outcome…</option>
            @foreach (\Webkul\Workspace\Platform\CallOutcomes::grouped() as $group => $options)
                <optgroup label="{{ $group }}">@foreach ($options as $code => $label)<option value="{{ $code }}" @selected(($outcomeNow['code'] ?? null) === $code)>{{ $label }}</option>@endforeach</optgroup>
            @endforeach
        </select>
    @else
        <span class="ws-outcome-pill">{{ $outcomeNow['label'] ?? 'No outcome yet' }}</span>
    @endif
    @if ($outcomeSource)<span class="ws-outcome-src" data-ws-outcome-src>{{ $outcomeSource }}</span>@endif
    @if (! empty($outcomeNow['follow_up_at']))<span class="ws-outcome-src">Follow up {{ \Carbon\Carbon::parse($outcomeNow['follow_up_at'])->format('M j, g:ia') }}</span>@endif
    @if (! empty($outcomeNow['reason']) && ($outcomeNow['source'] ?? null) === 'ai')<p class="ws-outcome-why">{{ preg_replace_callback('/\b[a-z]+(?:_[a-z]+)+\b/', fn ($m) => '"'.ucfirst(str_replace('_', ' ', $m[0])).'"', $outcomeNow['reason']) }}</p>@endif
    @if (! empty($outcomeNow['note']))<p class="ws-outcome-why">{{ $outcomeNow['note'] }}</p>@endif
</div>
