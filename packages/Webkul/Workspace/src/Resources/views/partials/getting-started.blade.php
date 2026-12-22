@php
    // First-run checklist: each step ticks itself from real data. Hidden once all are done, or when dismissed.
    $gsUser = auth()->guard('user')->user();
    $gsSteps = [];
    if ($gsUser) {
        $gsMine = fn (string $kind) => \Illuminate\Support\Facades\DB::table('workspace_connections')->where('kind', $kind)->where('user_id', $gsUser->id)->exists();
        $gsCanEdit = bouncer()->hasPermission('workspace.edit');
        $gsSteps = array_values(array_filter([
            ['key' => 'leads', 'title' => 'Add your first leads', 'text' => 'Add a company by hand, or import a spreadsheet of leads.', 'done' => \Webkul\Contact\Models\Organization::query()->exists(),
                'actions' => array_filter([$gsCanEdit ? ['label' => 'New lead', 'open' => 'ws-new-lead'] : null, bouncer()->hasPermission('settings.data_transfer.imports.create') ? ['label' => 'Import CSV', 'url' => route('admin.settings.data_transfer.imports.create')] : null])],
            ['key' => 'email', 'title' => 'Connect your email', 'text' => 'Your conversations land on the right lead automatically.', 'done' => $gsMine('mailbox'),
                'actions' => [['label' => 'Connect Gmail', 'url' => route('admin.workspace.mailboxes.index')]]],
            ['key' => 'calendar', 'title' => 'Connect your calendar', 'text' => 'See upcoming meetings next to your pipeline.', 'done' => $gsMine('calendar'),
                'actions' => [['label' => 'Connect calendar', 'url' => route('admin.workspace.calendar.index')]]],
            bouncer()->hasPermission('workspace.team') || $gsUser->role?->permission_type === 'all'
                ? ['key' => 'team', 'title' => 'Invite your team', 'text' => 'Give each teammate their own login and leads.', 'done' => \Illuminate\Support\Facades\DB::table('users')->count() > 1 || \Illuminate\Support\Facades\DB::table('workspace_invitations')->exists(),
                    'actions' => [['label' => 'Invite people', 'url' => route('admin.workspace.settings.team.index')]]]
                : null,
            ['key' => 'call', 'title' => 'Make your first call', 'text' => 'Call from the browser and log the outcome in one place.', 'done' => \Illuminate\Support\Facades\DB::table('workspace_communications')->where('kind', 'call')->exists() || \Illuminate\Support\Facades\DB::table('activities')->where('type', 'call')->where('is_done', 1)->exists(),
                'actions' => [['label' => 'Open the dialer', 'url' => route('admin.workspace.parallel.index')]]],
            ['key' => 'jarvis', 'title' => 'Ask Jarvis what needs you', 'text' => 'Your assistant briefs you, drafts emails and makes changes you confirm.', 'done' => false, 'client' => true,
                'actions' => [['label' => 'Open Jarvis', 'event' => 'ws-agent-open']]],
        ]));
        $gsServerDone = collect($gsSteps)->reject(fn ($s) => ! empty($s['client']))->every(fn ($s) => $s['done']);
    }
@endphp
@if ($gsSteps && ! $gsServerDone)
<section class="ws-start" data-ws-start="{{ $gsUser->id }}" aria-labelledby="ws-start-title">
    <script>try{if(localStorage.getItem('ws-start-hidden-{{ $gsUser->id }}')==='1')document.currentScript.parentElement.hidden=true}catch(e){}</script>
    <header>
        <div>
            <h2 id="ws-start-title">Get started with BlackSync</h2>
            <p><span data-ws-start-count>{{ collect($gsSteps)->where('done', true)->count() }}</span> of {{ count($gsSteps) }} done. Each step ticks itself off once it's set up.</p>
        </div>
        <button type="button" class="ws-start-hide" data-ws-start-hide aria-label="Hide the getting-started checklist">Hide</button>
    </header>
    <div class="ws-start-bar"><i style="width: {{ round(collect($gsSteps)->where('done', true)->count() / count($gsSteps) * 100) }}%"></i></div>
    <ol>
        @foreach ($gsSteps as $step)
            <li class="{{ $step['done'] ? 'is-done' : '' }}" data-ws-start-step="{{ $step['key'] }}">
                <span class="ws-start-check" aria-hidden="true">@include('workspace::partials.icon', ['name' => 'check', 'size' => 13])</span>
                <div>
                    <b>{{ $step['title'] }}</b><span class="sr-only">{{ $step['done'] ? ' (done)' : '' }}</span>
                    <p>{{ $step['text'] }}</p>
                </div>
                @unless ($step['done'])
                    <div class="ws-start-actions">
                        @foreach ($step['actions'] as $i => $action)
                            @if (! empty($action['open']))
                                <button type="button" class="ws-btn is-sm {{ $i === 0 ? 'is-primary' : '' }}" data-ws-open="{{ $action['open'] }}">{{ $action['label'] }}</button>
                            @elseif (! empty($action['event']))
                                <button type="button" class="ws-btn is-sm {{ $i === 0 ? 'is-primary' : '' }}" data-ws-start-event="{{ $action['event'] }}">{{ $action['label'] }}</button>
                            @else
                                <a class="ws-btn is-sm {{ $i === 0 ? 'is-primary' : '' }}" href="{{ $action['url'] }}">{{ $action['label'] }}</a>
                            @endif
                        @endforeach
                    </div>
                @endunless
            </li>
        @endforeach
    </ol>
    <script>
    (() => {
        const root = document.currentScript.closest('[data-ws-start]'); if (!root) return;
        const id = root.dataset.wsStart, met = 'ws-jarvis-met';
        const tick = () => {
            try { if (localStorage.getItem(met) === '1') root.querySelector('[data-ws-start-step="jarvis"]')?.classList.add('is-done'); } catch (e) {}
            root.querySelectorAll('li.is-done .ws-start-actions').forEach((el) => el.remove());
            const done = root.querySelectorAll('li.is-done').length, all = root.querySelectorAll('li').length;
            root.querySelector('[data-ws-start-count]').textContent = done;
            root.querySelector('.ws-start-bar i').style.width = Math.round(done / all * 100) + '%';
        };
        tick();
        root.addEventListener('click', (e) => {
            const ev = e.target.closest('[data-ws-start-event]');
            if (ev) { window.dispatchEvent(new Event(ev.dataset.wsStartEvent)); try { localStorage.setItem(met, '1'); } catch (x) {} tick(); }
            if (e.target.closest('[data-ws-start-hide]')) { root.hidden = true; try { localStorage.setItem('ws-start-hidden-' + id, '1'); } catch (x) {} }
        });
    })();
    </script>
</section>
@endif
