@php $type = $st['type'] ?? 'task'; $label = \Webkul\Workspace\Platform\Sequences::TYPES[$type] ?? 'Step'; @endphp
<li class="fu-step is-{{ $type }}">
    <span class="fu-step-icon">{{ is_numeric($i) ? $i + 1 : '' }}</span>
    <div class="fu-wait"><span class="fu-wait-label">{{ $i === 0 ? 'Wait after they are added' : 'Wait after the step before' }}</span>
        <input class="ws-input is-sm" type="number" min="0" max="365" name="steps[{{ $i }}][wait_days]" value="{{ (int) ($st['wait_days'] ?? 0) }}" aria-label="Days" @disabled(! $canEdit)> days
        <input class="ws-input is-sm" type="number" min="0" max="23" name="steps[{{ $i }}][wait_hours]" value="{{ (int) ($st['wait_hours'] ?? 0) }}" aria-label="Hours" @disabled(! $canEdit)> hours</div>
    <div class="fu-card">
        <div class="fu-card-head"><strong>{{ $label }}</strong><input type="hidden" name="steps[{{ $i }}][type]" value="{{ $type }}" data-fu-type>
            <span class="ws-spacer"></span>
            @if ($canEdit)<button type="button" class="fu-x" data-fu-up title="Move up">↑</button><button type="button" class="fu-x" data-fu-remove>Remove</button>@endif</div>
        <input class="ws-input fu-subject" name="steps[{{ $i }}][subject]" placeholder="Subject" maxlength="200" value="{{ $st['subject'] ?? '' }}" @if ($type !== 'email') hidden @endif @disabled(! $canEdit)>
        <textarea class="ws-textarea" name="steps[{{ $i }}][body]" rows="{{ $type === 'email' ? 5 : 3 }}" maxlength="4000" placeholder="{{ $type === 'task' ? 'What should you do? e.g. Call {first_name}' : 'Message' }}" @if ($type === 'sms') data-sms="1" @endif @disabled(! $canEdit)>{{ $st['body'] ?? '' }}</textarea>
        <span class="fu-count"></span>
    </div>
</li>
