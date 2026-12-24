@php
    // A "Remind me" menu: creates a follow-up task due at the chosen time; the CRM notifies 15 minutes before.
    // $remindTitle: what the reminder says. $remindOrg / $remindPerson: the lead and contact it belongs to (optional).
    $remindTitle = \Illuminate\Support\Str::limit($remindTitle ?? 'Follow up', 200, '');
    // Reminders are follow-ups: they land on the Sales and follow-up board when the workspace has one.
    $remindBoard = app(\Webkul\Workspace\Repositories\TaskPipelineRepository::class)->forRole('sales');
@endphp
<details class="ws-remind" data-ws-remind data-url="{{ route('admin.workspace.activities.store') }}" data-title="{{ $remindTitle }}" data-org="{{ $remindOrg ?? '' }}" data-person="{{ $remindPerson ?? '' }}" data-board="{{ $remindBoard ?? '' }}">
    <summary class="ws-btn is-sm {{ $remindClass ?? '' }}" title="Set a reminder">@include('workspace::partials.icon', ['name' => 'bell', 'size' => 14]) Remind me</summary>
    <div class="ws-remind-menu" role="menu">
        <button type="button" role="menuitem" data-ws-remind-at="1h">In 1 hour</button>
        <button type="button" role="menuitem" data-ws-remind-at="3h">In 3 hours</button>
        <button type="button" role="menuitem" data-ws-remind-at="tomorrow">Tomorrow 9 AM</button>
        <button type="button" role="menuitem" data-ws-remind-at="3d">In 3 days</button>
        <button type="button" role="menuitem" data-ws-remind-at="week">Next week</button>
        <label class="ws-remind-custom">Pick a time <input class="ws-input" type="datetime-local" data-ws-remind-custom></label>
        <input class="ws-input" type="text" maxlength="200" placeholder="Note (optional)" data-ws-remind-note>
        <button type="button" class="ws-btn is-primary is-sm" data-ws-remind-save hidden>Set reminder</button>
    </div>
</details>
