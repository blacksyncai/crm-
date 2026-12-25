@php
    $mod = str_contains((string) request()->userAgent(), 'Mac') ? '⌘' : 'Ctrl';
    $groups = [
        'Anywhere' => [[[$mod, 'K', 'or', '/'], 'Search'], [[$mod, 'J'], 'Open Jarvis'], [['?'], 'Show these shortcuts'], [['Esc'], 'Close a window or menu']],
        'Go to' => [[['g', 'h'], 'Home'], [['g', 'i'], 'Inbox'], [['g', 'l'], 'Leads'], [['g', 'p'], 'Pipeline'], [['g', 't'], 'Tasks'], [['g', 'c'], 'Calendar']],
        'Inbox' => [[['j'], 'Next conversation'], [['k'], 'Previous conversation'], [['Enter'], 'Open it'], [['e'], 'Mark done']],
        'Jarvis on screen' => [[['help'], 'How to use Jarvis: type it in his bar, or press the ? button there'], [['Esc'], 'Stop a Jarvis run']],
    ];
    $go = ['h' => route('admin.dashboard.index'), 'i' => route('admin.workspace.inbox.index'), 'l' => route('admin.workspace.leads.index'), 'p' => route('admin.workspace.opportunities.index'), 't' => route('admin.workspace.tasks.index'), 'c' => route('admin.workspace.calendar.index')];
@endphp
<div class="ws-modal-backdrop" id="ws-shortcuts" hidden data-ws-go='{{ json_encode($go) }}'>
    <div class="ws-modal" style="width: min(520px, 100%);">
        <div class="ws-modal-head">
            <h2>Keyboard shortcuts</h2>
            <button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button>
        </div>
        <div class="ws-modal-body ws-shortcuts">
            @foreach ($groups as $title => $rows)
                <section>
                    <h3>{{ $title }}</h3>
                    <dl>
                        @foreach ($rows as [$keys, $label])
                            <div><dt>{{ $label }}</dt><dd>@foreach ($keys as $i => $key)@if ($key === 'or')<span class="ws-faint"> or </span>@continue @endif @if ($i && $keys[0] === 'g')<span class="ws-faint"> then </span>@endif<kbd>{{ $key }}</kbd>@endforeach</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>
    </div>
</div>
<style>
.ws-shortcuts section + section { margin-top: 16px; }
.ws-shortcuts h3 { font-size: 11.5px; letter-spacing: .06em; text-transform: uppercase; color: var(--ws-muted, #667); margin: 0 0 6px; }
.ws-shortcuts dl { margin: 0; display: grid; gap: 2px; }
.ws-shortcuts dl > div { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 6px 0; border-bottom: 1px solid var(--ws-line, #0000000f); }
.ws-shortcuts dt { font-size: 13.5px; }
.ws-shortcuts dd { margin: 0; display: flex; align-items: center; gap: 4px; font-size: 12px; }
.ws-shortcuts kbd { min-width: 24px; padding: 2px 7px; border-radius: 6px; border: 1px solid var(--ws-line, #00000026); border-bottom-width: 2px; font: 600 12px/1.5 ui-sans-serif, system-ui; text-align: center; background: var(--ws-surface, #fff); }
</style>
