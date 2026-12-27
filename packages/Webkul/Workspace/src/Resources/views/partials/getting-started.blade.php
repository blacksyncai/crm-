@php
    // First-run checklist: each step ticks itself from real data. Hidden once all are done, or when dismissed.
    $gsUser = auth()->guard('user')->user();
    $gsSteps = [];
    if ($gsUser && bouncer()->hasPermission('workspace')) {
        $gsScope = app(\Webkul\Workspace\Tenancy\Tenancy::class)->key().':'.$gsUser->id;
        $gsConnected = \Illuminate\Support\Facades\DB::table('workspace_connections')
            ->where('user_id', $gsUser->id)
            ->whereIn('kind', ['calendar', 'mailbox'])
            ->where(fn ($q) => $q->where('status', 'connected')
                ->orWhere(fn ($q) => $q->whereIn('status', ['syncing', 'queued'])->whereNotNull('synced_at')))
            ->pluck('kind');
        $gsTeam = bouncer()->hasPermission('workspace.team')
            && data_get(app(\Webkul\Workspace\Repositories\RecordRepository::class)->getModel()->newQuery()
                ->where('kind', 'onboarding')->where('user_id', $gsUser->id)->first(), 'data.team_size') !== '1';
        $gsCanEdit = bouncer()->hasPermission('workspace.edit');
        $gsSteps = array_values(array_filter([
            ['key' => 'leads', 'title' => 'Add your first leads', 'text' => 'Add a company by hand, or import a spreadsheet of leads.', 'done' => $dashboardData['leads'] > 0,
                'actions' => array_filter([$gsCanEdit ? ['label' => 'New lead', 'open' => 'ws-new-lead'] : null, bouncer()->hasPermission('settings.data_transfer.imports.create') ? ['label' => 'Import CSV', 'url' => route('admin.settings.data_transfer.imports.create')] : null])],
            ['key' => 'email', 'title' => 'Connect your email', 'text' => 'Your conversations land on the right lead automatically.', 'done' => $gsConnected->contains('mailbox'),
                'actions' => [['label' => 'Connect Gmail', 'url' => route('admin.workspace.mailboxes.index')]]],
            ['key' => 'calendar', 'title' => 'Connect your calendar', 'text' => 'See upcoming meetings next to your pipeline.', 'done' => $gsConnected->contains('calendar'),
                'actions' => [['label' => 'Connect calendar', 'url' => route('admin.workspace.calendar.index')]]],
            $gsTeam
                ? ['key' => 'team', 'title' => 'Invite your team', 'text' => 'Give each teammate their own login and leads.', 'done' => \Illuminate\Support\Facades\DB::table('users')->where('id', '!=', $gsUser->id)->where('status', 1)->exists() || \Illuminate\Support\Facades\DB::table('workspace_invitations')->whereNull('accepted_at')->where('expires_at', '>', now())->exists(),
                    'actions' => [['label' => 'Invite people', 'url' => route('admin.workspace.settings.team.index')]]]
                : null,
            $gsCanEdit ? ['key' => 'call', 'title' => 'Make your first call', 'text' => 'Call from the browser and log the outcome in one place.', 'done' => \Illuminate\Support\Facades\DB::table('workspace_communications')->where('user_id', $gsUser->id)->where('kind', 'call')->where('status', 'completed')->exists() || \Illuminate\Support\Facades\DB::table('activities')->where('user_id', $gsUser->id)->where('type', 'call')->where('is_done', 1)->exists(),
                'actions' => [['label' => 'Open the dialer', 'url' => route('admin.workspace.parallel.index')]]] : null,
        ], fn ($step) => ! empty($step['actions'])));
        $gsNext = collect($gsSteps)->firstWhere('done', false);
        $gsCount = collect($gsSteps)->where('done', true)->count();
    }
@endphp
@if ($gsSteps && $gsNext)
<button class="ws-btn is-sm" type="button" data-ws-start-restore hidden aria-controls="ws-start">Resume setup · {{ $gsCount }}/{{ count($gsSteps) }}</button>
<section id="ws-start" class="ws-start" data-ws-start="{{ $gsScope }}" aria-labelledby="ws-start-title">
    <header>
        <div>
            <h2 id="ws-start-title">Workspace setup</h2>
            <p>{{ $gsCount }} of {{ count($gsSteps) }} complete</p>
        </div>
        <div>
            <button type="button" class="ws-start-hide" data-ws-start-toggle aria-expanded="false" aria-controls="ws-start-steps">All steps</button>
            <button type="button" class="ws-start-hide" data-ws-start-hide>Hide</button>
        </div>
    </header>
    <div class="ws-start-bar"><i style="width: {{ round($gsCount / count($gsSteps) * 100) }}%"></i></div>
    <ol id="ws-start-steps">
        @foreach ($gsSteps as $step)
            <li class="{{ $step['done'] ? 'is-done' : '' }}" data-ws-start-step="{{ $step['key'] }}" @if ($step['key'] === $gsNext['key']) data-next @endif>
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
        const key = 'ws-start-hidden:' + root.dataset.wsStart;
        const restore = root.previousElementSibling;
        const toggle = root.querySelector('[data-ws-start-toggle]');
        function show(visible) {
            root.hidden = !visible;
            restore.hidden = visible;
        }
        try { show(localStorage.getItem(key) !== '1'); } catch {}
        toggle.onclick = () => {
            const expanded = root.classList.toggle('is-expanded');
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.textContent = expanded ? 'Next step only' : 'All steps';
        };
        root.querySelector('[data-ws-start-hide]').onclick = () => {
            show(false);
            restore.focus();
            try { localStorage.setItem(key, '1'); } catch {}
        };
        restore.onclick = () => {
            show(true);
            toggle.focus();
            try { localStorage.removeItem(key); } catch {}
        };
    })();
    </script>
</section>
@endif
