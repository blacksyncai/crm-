@extends('workspace::layouts.app')

@section('title', 'Calendar')

@php
    use Illuminate\Support\Carbon;

    $canEdit = bouncer()->hasPermission('workspace.edit');
    $zone = config('app.timezone') ?: 'UTC';
    $today = Carbon::now($zone)->startOfDay();
    $connected = $accounts->where('status', 'connected');
    $bookable = $accounts->first(fn ($a) => collect($a->data['calendars'] ?? [])->contains(fn ($c) => in_array($c['accessRole'] ?? '', ['owner', 'writer'])));

    // One plain array per meeting, with times in the viewer's own time zone.
    $meetings = $events->map(function ($item) use ($zone) {
        $event = $item['event'];
        $allDay = empty($event['start']['dateTime']);
        $startRaw = $event['start']['dateTime'] ?? $event['start']['date'] ?? null;
        $endRaw = $event['end']['dateTime'] ?? $event['end']['date'] ?? null;
        if (! $startRaw) {
            return null;
        }
        $start = $allDay ? Carbon::parse($startRaw, $zone) : Carbon::parse($startRaw)->setTimezone($zone);
        $end = $endRaw ? ($allDay ? Carbon::parse($endRaw, $zone)->subDay() : Carbon::parse($endRaw)->setTimezone($zone)) : null;
        $join = collect($event['conferenceData']['entryPoints'] ?? [])->firstWhere('entryPointType', 'video')['uri'] ?? ($event['hangoutLink'] ?? null);
        $attendees = collect($event['attendees'] ?? [])->reject(fn ($a) => ! empty($a['resource']))->map(fn ($a) => [
            'name' => $a['displayName'] ?? $a['email'] ?? 'Guest',
            'email' => $a['email'] ?? null,
            'self' => ! empty($a['self']),
            'status' => $a['responseStatus'] ?? null,
        ])->values();
        $editable = ! $allDay && ! empty($event['etag']) && ! empty($event['end']['dateTime']) && empty($event['recurrence']) && empty($event['recurringEventId']);
        $editZone = $event['start']['timeZone'] ?? $zone;

        return [
            'key' => $item['key'],
            'connection' => $item['connection'],
            'title' => $event['summary'] ?? 'Untitled meeting',
            'all_day' => $allDay,
            'start' => $start,
            'end' => $end,
            'day' => $start->format('Y-m-d'),
            'time' => $allDay ? 'All day' : $start->format('g:i A'),
            'until' => (! $allDay && $end) ? $end->format('g:i A') : null,
            'minutes' => (! $allDay && $end) ? $start->diffInMinutes($end) : null,
            'location' => $event['location'] ?? null,
            'join' => is_string($join) && str_starts_with($join, 'https://') ? $join : null,
            'link' => ! empty($event['htmlLink']) && str_starts_with($event['htmlLink'], 'https://') ? $event['htmlLink'] : null,
            'attendees' => $attendees,
            'editable' => $editable,
            'edit' => $editable ? [
                'key' => $item['key'], 'etag' => $event['etag'], 'summary' => $event['summary'] ?? 'Meeting', 'timezone' => $editZone,
                'start' => Carbon::parse($event['start']['dateTime'])->setTimezone($editZone)->format('Y-m-d\TH:i'),
                'end' => Carbon::parse($event['end']['dateTime'])->setTimezone($editZone)->format('Y-m-d\TH:i'),
                'update' => route('admin.workspace.calendar.update', $item['connection']->id),
            ] : null,
            'cancel' => route('admin.workspace.calendar.cancel', $item['connection']->id),
        ];
    })->filter()->values();

    $dayLabel = function (Carbon $day) use ($today) {
        $diff = (int) $today->diffInDays($day->copy()->startOfDay(), false);

        return match (true) {
            $diff === 0 => 'Today',
            $diff === 1 => 'Tomorrow',
            $diff === -1 => 'Yesterday',
            default => $day->format($day->year === $today->year ? 'l, M j' : 'l, M j, Y'),
        };
    };
    $byDay = $meetings->groupBy('day')->sortKeys();
    $upcoming = $meetings->filter(fn ($m) => $m['start']->gte($today))->count();
    $nextMeeting = $meetings->first(fn ($m) => ! $m['all_day'] && $m['start']->gte(Carbon::now($zone)));
    $initials = fn (string $name) => collect(preg_split('/[\s@._-]+/', $name))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp

@section('content')
    <div class="ws-page-head">
        <div class="ws-page-title-row">
            <h1 class="ws-page-title">Calendar</h1>
            <div class="ws-page-actions">
                @if ($accounts->isEmpty())
                    <a class="ws-btn is-primary" href="{{ route('admin.workspace.calendar.connect') }}">Connect Google Calendar</a>
                @else
                    @foreach ($accounts->take(1) as $account)
                        <form method="POST" action="{{ route('admin.workspace.calendar.sync', $account->id) }}" class="ws-cal-inline">
                            @csrf
                            <button class="ws-btn" title="Fetch the latest meetings from Google">@include('workspace::partials.icon', ['name' => 'refresh', 'size' => 14]) Sync now</button>
                        </form>
                    @endforeach
                    @if ($canEdit && $bookable)
                        <button type="button" class="ws-btn is-primary" data-ws-open="ws-cal-new">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) New meeting</button>
                    @endif
                @endif
            </div>
        </div>
        @if ($nextMeeting)
            <p class="ws-muted ws-cal-sub">Next: <strong>{{ $nextMeeting['title'] }}</strong>, {{ $dayLabel($nextMeeting['start']) === 'Today' ? 'today' : $dayLabel($nextMeeting['start']) }} at {{ $nextMeeting['time'] }} <span class="ws-faint">({{ $nextMeeting['start']->diffForHumans() }})</span></p>
        @elseif ($accounts->isNotEmpty())
            <p class="ws-muted ws-cal-sub">Nothing coming up. Times show in your time zone, {{ str_replace('_', ' ', $zone) }}.</p>
        @endif
    </div>

    <div class="ws-page-body is-padded ws-cal">
        @if (session('success'))<div class="ws-callout" role="status">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="ws-callout is-danger" role="alert">{{ $errors->first() }}</div>@endif

        @if ($accounts->isEmpty())
            <div class="ws-empty ws-cal-empty">
                <div class="ws-cal-empty-icon">@include('workspace::partials.icon', ['name' => 'calendar', 'size' => 28])</div>
                <h2>See your meetings next to your leads</h2>
                <p>Connect Google Calendar to see what's coming up, join calls in one tap and book meetings with leads without leaving the CRM.</p>
                <a class="ws-btn is-primary" href="{{ route('admin.workspace.calendar.connect') }}">Connect Google Calendar</a>
            </div>
        @else
            <div class="ws-cal-accounts">
                @foreach ($accounts as $account)
                    @php $ok = $account->status === 'connected' && empty($account->data['last_error']); @endphp
                    <div class="ws-cal-account {{ $ok ? '' : 'is-error' }}">
                        <span class="ws-cal-dot"></span>
                        <span class="ws-cal-account-name">{{ $account->address }}</span>
                        <span class="ws-faint">{{ $ok ? ($account->synced_at ? 'Synced '.Carbon::parse($account->synced_at)->diffForHumans() : 'First sync running') : ($account->data['last_error'] ?? 'Needs attention') }}</span>
                        @if (! empty($account->data['calendars']))
                            <button type="button" class="ws-cal-link" data-ws-open="ws-cal-pick-{{ $account->id }}">Calendars</button>
                        @endif
                        @if (! $ok)
                            <a class="ws-cal-link" href="{{ route('admin.workspace.calendar.connect') }}">Reconnect</a>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="ws-cal-toolbar">
                <div class="ws-btn-group" role="tablist" aria-label="Calendar view" data-ws-cal-views>
                    <button type="button" class="ws-btn is-sm" data-view="agenda" role="tab">Agenda</button>
                    <button type="button" class="ws-btn is-sm" data-view="day" role="tab">Day</button>
                    <button type="button" class="ws-btn is-sm" data-view="week" role="tab">Week</button>
                    <button type="button" class="ws-btn is-sm" data-view="month" role="tab">Month</button>
                </div>
                <div class="ws-cal-nav" data-ws-cal-nav hidden>
                    <button type="button" class="ws-btn is-sm is-icon" data-step="-1" aria-label="Previous">‹</button>
                    <button type="button" class="ws-btn is-sm" data-step="0">Today</button>
                    <button type="button" class="ws-btn is-sm is-icon" data-step="1" aria-label="Next">›</button>
                    <strong class="ws-cal-range" aria-live="polite" data-ws-cal-range></strong>
                </div>
                <label class="ws-cal-past"><input type="checkbox" data-ws-cal-past> Show past</label>
            </div>

            <div class="ws-cal-agenda" data-ws-cal-agenda>
                @forelse ($byDay as $day => $items)
                    @php $date = Carbon::parse($day, $zone); @endphp
                    <section class="ws-cal-day {{ $date->lt($today) ? 'is-past' : '' }} {{ $date->isSameDay($today) ? 'is-today' : '' }}" data-day="{{ $day }}">
                        <h2 class="ws-cal-day-head"><span>{{ $dayLabel($date) }}</span>@if (in_array($dayLabel($date), ['Today', 'Tomorrow', 'Yesterday']))<span class="ws-faint">{{ $date->format('D, M j') }}</span>@endif</h2>
                        @foreach ($items as $m)
                            <article class="ws-cal-event {{ $m['end'] && $m['end']->lt(Carbon::now($zone)) && ! $m['all_day'] ? 'is-done' : '' }}">
                                <div class="ws-cal-when">
                                    <strong>{{ $m['time'] }}</strong>
                                    @if ($m['until'])<span>{{ $m['until'] }}</span>@endif
                                </div>
                                <div class="ws-cal-main">
                                    <h3 class="ws-cal-title">{{ $m['title'] }}</h3>
                                    <div class="ws-cal-meta">
                                        @if ($m['minutes'])<span>{{ $m['minutes'] >= 60 ? floor($m['minutes'] / 60).'h'.($m['minutes'] % 60 ? ' '.($m['minutes'] % 60).'m' : '') : $m['minutes'].' min' }}</span>@endif
                                        @if ($m['location'])<span class="ws-cal-ellipsis">{{ $m['location'] }}</span>@endif
                                        @if ($accounts->count() > 1)<span class="ws-cal-ellipsis">{{ $m['connection']->address }}</span>@endif
                                    </div>
                                    @if ($m['attendees']->isNotEmpty())
                                        <div class="ws-cal-people" title="{{ $m['attendees']->pluck('name')->implode(', ') }}">
                                            @foreach ($m['attendees']->take(4) as $person)
                                                <span class="ws-avatar is-sm" style="background: {{ \Webkul\Workspace\Services\Presenter::avatarColor($person['name']) }}">{{ $initials($person['name']) }}</span>
                                            @endforeach
                                            <span class="ws-cal-people-names">{{ $m['attendees']->reject(fn ($p) => $p['self'])->pluck('name')->take(2)->implode(', ') ?: 'Just you' }}{{ $m['attendees']->reject(fn ($p) => $p['self'])->count() > 2 ? ' +'.($m['attendees']->reject(fn ($p) => $p['self'])->count() - 2) : '' }}</span>
                                        </div>
                                    @endif
                                </div>
                                <div class="ws-cal-actions">
                                    @if ($m['join'])<a class="ws-btn is-primary is-sm" target="_blank" rel="noopener noreferrer" href="{{ $m['join'] }}">Join</a>@endif
                                    @if ($m['link'] || $canEdit)
                                        <div class="ws-menu">
                                            <button type="button" class="ws-btn is-ghost is-sm is-icon" data-ws-menu-toggle aria-label="More actions for {{ $m['title'] }}">⋯</button>
                                            <div class="ws-menu-list" style="right: 0; left: auto;">
                                                @if ($m['link'])<a class="ws-menu-item" target="_blank" rel="noopener noreferrer" href="{{ $m['link'] }}">Open in Google Calendar</a>@endif
                                                @if ($canEdit && $m['editable'])<button type="button" class="ws-menu-item" data-ws-cal-edit="{{ json_encode($m['edit']) }}">Edit time or title</button>@endif
                                                @if ($canEdit)<button type="button" class="ws-menu-item is-danger" data-ws-cal-cancel="{{ json_encode(['key' => $m['key'], 'url' => $m['cancel'], 'title' => $m['title']]) }}">Cancel meeting</button>@endif
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </section>
                @empty
                    <div class="ws-empty"><h2>No meetings yet</h2><p>{{ $connected->isEmpty() ? 'Reconnect your calendar to bring meetings in.' : 'Meetings from your selected calendars appear here after the first sync.' }}</p></div>
                @endforelse
                <div class="ws-empty" data-ws-cal-none hidden><h2>Nothing scheduled</h2><p>No meetings in this range.</p></div>
            </div>

            <div class="ws-cal-month" hidden></div>
            <div class="ws-cal-week" data-ws-cal-week hidden></div>
        @endif
    </div>

    {{-- Choose calendars, one sheet per account --}}
    @foreach ($accounts as $account)
        @if (! empty($account->data['calendars']))
            <div class="ws-modal-backdrop" id="ws-cal-pick-{{ $account->id }}" hidden>
                <form class="ws-modal" style="width: min(480px, 100%);" method="POST" action="{{ route('admin.workspace.calendar.select', $account->id) }}">
                    @csrf
                    <div class="ws-modal-head"><h2>Calendars to show</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
                    <div class="ws-modal-body">
                        <p class="ws-faint" style="margin-top: 0;">{{ $account->address }}. Pick up to 8.</p>
                        @foreach ($account->data['calendars'] as $cal)
                            <label class="ws-cal-check"><input type="checkbox" name="calendar_ids[]" value="{{ $cal['id'] }}" @checked(in_array($cal['id'], $account->data['selected_calendar_ids'] ?? []))> <span>{{ $cal['summary'] ?? $cal['id'] }}</span></label>
                        @endforeach
                    </div>
                    <div class="ws-modal-foot"><button type="button" class="ws-btn" data-ws-close>Close</button><button class="ws-btn is-primary">Save</button></div>
                </form>
            </div>
        @endif
    @endforeach

    @if ($canEdit && $bookable)
        <div class="ws-modal-backdrop" id="ws-cal-new" hidden @if (request('organization_id')) data-ws-autoopen @endif>
            <form class="ws-modal" style="width: min(560px, 100%);" method="POST" action="{{ route('admin.workspace.calendar.create', $bookable->id) }}" data-calendar-booking>
                @csrf
                <input type="hidden" name="request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="ws-modal-head"><h2>New meeting</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
                <div class="ws-modal-body">
                    <label class="ws-field">Title<input class="ws-input is-full" name="summary" required maxlength="255" placeholder="Discovery call"></label>
                    <div class="ws-field-row">
                        <label class="ws-field">Starts<input class="ws-input is-full" type="datetime-local" name="start" required></label>
                        <label class="ws-field">Ends<input class="ws-input is-full" type="datetime-local" name="end" required></label>
                    </div>
                    <label class="ws-field">Guests <span class="ws-faint">(emails, comma separated)</span><input class="ws-input is-full" name="attendees" maxlength="2000" inputmode="email" autocomplete="off"></label>
                    <div class="ws-field-row">
                        <label class="ws-field">Company<select class="ws-select is-full" name="organization_id"><option value="">None</option>@foreach ($organizations as $org)<option value="{{ $org->id }}" @selected((int) request('organization_id') === $org->id)>{{ $org->name }}</option>@endforeach</select></label>
                        <label class="ws-field">Calendar<select class="ws-select is-full" name="calendar_id" required>@foreach ($bookable->data['calendars'] as $cal)@if (in_array($cal['accessRole'] ?? '', ['owner', 'writer']))<option value="{{ $cal['id'] }}">{{ $cal['summary'] ?? $cal['id'] }}</option>@endif @endforeach</select></label>
                    </div>
                    <details class="ws-cal-more"><summary>Time zones and notes</summary>
                        <div class="ws-field-row">
                            <label class="ws-field">Your time zone<input class="ws-input is-full" name="timezone" required value="{{ $zone }}"></label>
                            <label class="ws-field">Their time zone<input class="ws-input is-full" name="prospect_timezone" placeholder="America/New_York"></label>
                        </div>
                        <label class="ws-field">Description<textarea class="ws-textarea" name="description" maxlength="10000" rows="3"></textarea></label>
                    </details>
                    <p class="ws-faint" data-calendar-result role="status"></p>
                    <label class="ws-cal-check"><input type="checkbox" name="confirmed" value="1" required> <span>Create it in Google Calendar and email invitations to the guests.</span></label>
                </div>
                <div class="ws-modal-foot">
                    <button type="button" class="ws-btn" data-calendar-availability="{{ route('admin.workspace.calendar.availability', $bookable->id) }}" style="margin-right: auto;">Check availability</button>
                    <button class="ws-btn is-primary">Book meeting</button>
                </div>
            </form>
        </div>
    @endif

    @if ($canEdit)
        <div class="ws-modal-backdrop" id="ws-cal-edit" hidden>
            <form class="ws-modal" style="width: min(520px, 100%);" method="POST" data-ws-cal-edit-form>
                @csrf
                <input type="hidden" name="event_key"><input type="hidden" name="etag">
                <div class="ws-modal-head"><h2>Edit meeting</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
                <div class="ws-modal-body">
                    <label class="ws-field">Title<input class="ws-input is-full" name="summary" required maxlength="255"></label>
                    <div class="ws-field-row">
                        <label class="ws-field">Starts<input class="ws-input is-full" type="datetime-local" name="start" required></label>
                        <label class="ws-field">Ends<input class="ws-input is-full" type="datetime-local" name="end" required></label>
                    </div>
                    <label class="ws-field">Time zone of these times<input class="ws-input is-full" name="timezone" required></label>
                    <p class="ws-faint">Guests, notes and the meeting link stay as they are. Other meetings are checked for clashes.</p>
                    <label class="ws-cal-check"><input type="checkbox" name="confirmed" value="1" required> <span>Update it in Google Calendar and notify the guests.</span></label>
                </div>
                <div class="ws-modal-foot"><button type="button" class="ws-btn" data-ws-close>Close</button><button class="ws-btn is-primary">Save changes</button></div>
            </form>
        </div>

        <div class="ws-modal-backdrop" id="ws-cal-cancel" hidden>
            <form class="ws-modal" style="width: min(440px, 100%);" method="POST" data-ws-cal-cancel-form>
                @csrf
                <input type="hidden" name="event_key">
                <div class="ws-modal-head"><h2>Cancel meeting?</h2><button type="button" class="ws-btn is-ghost is-icon" data-ws-close aria-label="Close">@include('workspace::partials.icon', ['name' => 'x'])</button></div>
                <div class="ws-modal-body">
                    <p data-ws-cal-cancel-title style="margin-top: 0; font-weight: 600;"></p>
                    <label class="ws-cal-check"><input type="checkbox" name="confirmed" value="1" required> <span>Cancel it in Google Calendar and notify the guests.</span></label>
                </div>
                <div class="ws-modal-foot"><button type="button" class="ws-btn" data-ws-close>Keep it</button><button class="ws-btn is-danger">Cancel meeting</button></div>
            </form>
        </div>
    @endif
@endsection

@push('styles')
    <style>
        .ws-cal-sub { margin: 6px 0 0; }
        .ws-cal-inline { display: inline; margin: 0; }
        .ws-cal-accounts { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
        .ws-cal-account { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 8px 12px; border: 1px solid var(--ws-border); border-radius: 999px; background: #fff; font-size: 13px; max-width: 100%; }
        .ws-cal-account-name { font-weight: 600; overflow-wrap: anywhere; }
        .ws-cal-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ws-success); flex: none; }
        .ws-cal-account.is-error { border-color: #f6c4c6; background: #fff7f7; }
        .ws-cal-account.is-error .ws-cal-dot { background: var(--ws-danger); }
        .ws-cal-link { border: 0; background: none; padding: 0; color: var(--ws-link); font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .ws-cal-toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
        .ws-cal-nav { display: inline-flex; align-items: center; gap: 6px; }
        .ws-cal-range { font-size: 14px; margin-left: 4px; }
        .ws-cal-past { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--ws-muted); min-height: 32px; }
        .ws-cal-day { margin-bottom: 18px; }
        .ws-cal-day.is-past { display: none; }
        .ws-cal.show-past .ws-cal-day.is-past { display: block; }
        .ws-cal-day-head { display: flex; align-items: baseline; gap: 8px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--ws-muted); margin: 0 0 8px; }
        .ws-cal-day.is-today .ws-cal-day-head span:first-child { color: var(--ws-accent); }
        .ws-cal-day-head .ws-faint { text-transform: none; letter-spacing: 0; font-weight: 500; }
        .ws-cal-event { display: grid; grid-template-columns: 84px minmax(0, 1fr) auto; gap: 12px; align-items: start; padding: 12px 14px; background: #fff; border: 1px solid var(--ws-border); border-left: 3px solid var(--ws-accent); border-radius: 12px; margin-bottom: 8px; box-shadow: var(--ws-shadow); }
        .ws-cal-event.is-done { opacity: .62; border-left-color: var(--ws-border-strong); }
        .ws-cal-when { display: flex; flex-direction: column; font-size: 13px; line-height: 1.35; }
        .ws-cal-when span { color: var(--ws-muted); }
        .ws-cal-title { font-size: 15px; font-weight: 600; margin: 0 0 4px; overflow-wrap: anywhere; }
        .ws-cal-meta { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 12.5px; color: var(--ws-muted); min-width: 0; }
        .ws-cal-ellipsis { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ws-cal-people { display: flex; align-items: center; gap: 4px; margin-top: 8px; min-width: 0; }
        .ws-cal-people .ws-avatar { margin-right: -6px; border: 2px solid #fff; }
        .ws-cal-people-names { margin-left: 10px; font-size: 12.5px; color: var(--ws-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
        .ws-cal-actions { display: flex; align-items: center; gap: 4px; }
        .ws-cal-check { display: flex; align-items: flex-start; gap: 10px; padding: 8px 0; font-size: 14px; min-height: 44px; }
        .ws-cal-check input { margin-top: 3px; width: 18px; height: 18px; flex: none; }
        .ws-cal-more { margin: 4px 0 8px; }
        .ws-cal-more summary { cursor: pointer; color: var(--ws-link); font-weight: 600; font-size: 13px; padding: 6px 0; }
        .ws-cal [hidden] { display: none !important; }
        .ws-cal-month {
            display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 1px;
            background: var(--ws-border); border: 1px solid var(--ws-border); border-radius: 16px; overflow: hidden;
        }
        .ws-cal-month > * { background: var(--ws-surface); padding: 8px; }
        .ws-cal-month > strong { text-align: center; color: var(--ws-muted); font-size: 12px; }
        .ws-cal-cell {
            display: flex; flex-direction: column; gap: 4px; min-height: 112px; min-width: 0;
            color: inherit; font: inherit; font-size: 13px; text-align: start; border: none; cursor: pointer;
        }
        .ws-cal-cell:hover, .ws-cal-cell:focus-visible { box-shadow: inset 0 0 0 2px var(--ws-accent); }
        .ws-cal-cell.is-outside { color: var(--ws-muted); background: color-mix(in srgb, var(--ws-surface) 86%, transparent); }
        .ws-cal-cell b { display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; }
        .ws-cal-cell[aria-current] b { background: var(--ws-accent); color: white; }
        .ws-cal-chip {
            overflow: hidden; white-space: nowrap; text-overflow: ellipsis; border-radius: 5px;
            color: var(--ws-link); background: color-mix(in srgb, currentColor 10%, transparent);
            padding: 3px 5px; font-size: 12px; font-weight: 600;
        }
        .ws-cal-count { display: none; }
        @media (max-width: 900px) {
            .ws-cal-month > * { padding: 5px 0; }
            .ws-cal-cell { min-height: 66px; align-items: center; }
            .ws-cal-chip, .ws-cal-more { display: none; }
            .ws-cal-count { display: block; font-size: 12px; color: var(--ws-link); }
            .ws-cal-count::before { content: "• "; }
        }
        .ws-cal-week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
        .ws-cal-week-col { background: var(--ws-surface); border: 1px solid var(--ws-border); border-radius: 12px; padding: 8px; min-height: 180px; min-width: 0; }
        .ws-cal-week-col.is-today { border-color: var(--ws-accent); }
        .ws-cal-week-col > h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: var(--ws-muted); margin: 2px 2px 8px; }
        .ws-cal-week-col .ws-cal-event { grid-template-columns: 1fr; gap: 4px; padding: 8px; }
        .ws-cal-week-col .ws-cal-when { flex-direction: row; gap: 4px; font-size: 12px; }
        .ws-cal-week-col .ws-cal-title { font-size: 13px; }
        .ws-cal-week-col .ws-cal-people, .ws-cal-week-col .ws-cal-meta { display: none; }
        .ws-cal-week-col .ws-cal-actions { justify-content: flex-start; }
        .ws-cal-empty { text-align: center; padding: 48px 16px; }
        .ws-cal-empty-icon { width: 56px; height: 56px; border-radius: 16px; background: var(--ws-accent-soft); color: var(--ws-accent); display: grid; place-items: center; margin: 0 auto 12px; }
        .ws-callout.is-danger { background: #fff3f3; border-color: #f6c4c6; color: var(--ws-danger); }
        @media (max-width: 900px) {
            .ws-cal-week { grid-template-columns: 1fr; }
            .ws-cal-week-col { min-height: 0; }
            .ws-cal-week-col:not(:has(.ws-cal-event)) { display: none; }
        }
        @media (max-width: 640px) {
            .ws-cal-event { grid-template-columns: 64px minmax(0, 1fr); padding: 12px; }
            .ws-cal-actions { grid-column: 1 / -1; justify-content: flex-end; }
            .ws-cal-actions .ws-btn { min-height: 40px; min-width: 44px; }
            .ws-cal-past { margin-left: 0; }
            .ws-cal-account { border-radius: 14px; }
        }
    </style>
@endpush

@push('scripts')
    <script>
        (function () {
            const root = document.querySelector('.ws-cal');
            if (! root || ! root.querySelector('[data-ws-cal-nav]')) return;
            const agenda = root.querySelector('[data-ws-cal-agenda]');
            const week = root.querySelector('[data-ws-cal-week]');
            const nav = root.querySelector('[data-ws-cal-nav]');
            const none = root.querySelector('[data-ws-cal-none]');
            const days = Array.from(root.querySelectorAll('.ws-cal-day'));
            const todayKey = @json($today->format('Y-m-d'));
            const pad = (n) => String(n).padStart(2, '0');
            const keyOf = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
            const parse = (k) => { const [y, m, d] = k.split('-').map(Number); return new Date(y, m - 1, d); };
            const state = { view: localStorage.getItem('ws-cal-view') || (window.innerWidth < 700 ? 'agenda' : 'agenda'), anchor: parse(todayKey) };
            const pastBox = root.querySelector('[data-ws-cal-past]');

            const month = root.querySelector('.ws-cal-month');
            const byDate = new Map(days.map(day => [day.dataset.day, day]));

            function renderMonth(range) {
                const first = new Date(state.anchor);
                first.setDate(1);
                range.textContent = first.toLocaleDateString([], { month: 'long', year: 'numeric' });
                const date = new Date(first);
                date.setDate(1 - (first.getDay() + 6) % 7);
                month.replaceChildren();

                function add(parent, tag, text, className = '') {
                    const node = document.createElement(tag);
                    node.textContent = text;
                    node.className = className;
                    parent.append(node);
                    return node;
                }

                for (let i = 0; i < 7; i++) {
                    const weekday = new Date(date);
                    weekday.setDate(date.getDate() + i);
                    add(month, 'strong', weekday.toLocaleDateString([], { weekday: 'short' }));
                }

                do {
                    const key = keyOf(date);
                    const events = byDate.get(key)?.querySelectorAll('.ws-cal-event') || [];
                    const cell = add(month, 'button', '', 'ws-cal-cell');
                    cell.type = 'button';
                    cell.dataset.date = key;
                    cell.classList.toggle('is-outside', date.getMonth() !== first.getMonth());
                    if (key === todayKey) cell.setAttribute('aria-current', 'date');
                    const label = date.toLocaleDateString([], { dateStyle: 'full' });
                    cell.setAttribute('aria-label', label + ', ' + events.length + (events.length === 1 ? ' meeting' : ' meetings'));
                    add(cell, 'b', date.getDate());
                    for (const event of Array.from(events).slice(0, 2)) {
                        const time = event.querySelector('.ws-cal-when strong').textContent;
                        const title = event.querySelector('.ws-cal-title').textContent;
                        add(cell, 'span', time + ' · ' + title, 'ws-cal-chip').title = time + ' · ' + title;
                    }
                    if (events.length > 2) add(cell, 'small', '+' + (events.length - 2) + ' more', 'ws-cal-more');
                    if (events.length) add(cell, 'span', events.length, 'ws-cal-count');
                    date.setDate(date.getDate() + 1);
                } while (date.getMonth() === first.getMonth() || date.getDay() !== 1);
            }

            month.addEventListener('click', (e) => {
                const cell = e.target.closest('[data-date]');
                if (! cell) return;
                state.anchor = parse(cell.dataset.date);
                const dayTab = root.querySelector('[data-view="day"]');
                dayTab.click();
                dayTab.focus();
            });

            function render() {
                root.querySelectorAll('[data-ws-cal-views] [data-view]').forEach((b) => { const on = b.dataset.view === state.view; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on); });
                nav.hidden = state.view === 'agenda';
                pastBox.closest('label').hidden = state.view !== 'agenda';
                week.hidden = state.view !== 'week';
                month.hidden = state.view !== 'month';
                agenda.hidden = ! week.hidden || ! month.hidden;
                week.innerHTML = '';
                days.forEach((d) => { d.style.display = ''; });
                none.hidden = true;
                const range = root.querySelector('[data-ws-cal-range]');
                if (state.view === 'month') {
                    renderMonth(range);
                } else if (state.view === 'day') {
                    const key = keyOf(state.anchor);
                    let shown = 0;
                    days.forEach((d) => { const on = d.dataset.day === key; d.style.display = on ? 'block' : 'none'; shown += on ? 1 : 0; });
                    none.hidden = shown > 0;
                    range.textContent = state.anchor.toLocaleDateString([], { weekday: 'long', month: 'short', day: 'numeric' });
                } else if (state.view === 'week') {
                    const start = new Date(state.anchor); start.setDate(start.getDate() - ((start.getDay() + 6) % 7));
                    for (let i = 0; i < 7; i++) {
                        const d = new Date(start); d.setDate(start.getDate() + i);
                        const key = keyOf(d);
                        const col = document.createElement('section');
                        col.className = 'ws-cal-week-col' + (key === todayKey ? ' is-today' : '');
                        col.innerHTML = '<h3>' + d.toLocaleDateString([], { weekday: 'short', day: 'numeric' }) + '</h3>';
                        const source = days.find((x) => x.dataset.day === key);
                        if (source) source.querySelectorAll('.ws-cal-event').forEach((e) => col.append(e.cloneNode(true)));
                        week.append(col);
                    }
                    const end = new Date(start); end.setDate(start.getDate() + 6);
                    range.textContent = start.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ' to ' + end.toLocaleDateString([], { month: 'short', day: 'numeric' });
                    if (! week.querySelector('.ws-cal-event')) { week.innerHTML += '<div class="ws-empty" style="grid-column: 1 / -1;"><h2>Nothing scheduled</h2><p>No meetings this week.</p></div>'; }
                } else {
                    const upcoming = days.filter((d) => ! d.classList.contains('is-past'));
                    none.hidden = ! days.length || upcoming.length > 0 || root.classList.contains('show-past');
                    if (! none.hidden) none.querySelector('p').textContent = 'No upcoming meetings. Tick "Show past" to see earlier ones.';
                }
            }

            root.querySelectorAll('[data-ws-cal-views] [data-view]').forEach((b) => b.addEventListener('click', () => { state.view = b.dataset.view; localStorage.setItem('ws-cal-view', state.view); render(); }));
            nav.addEventListener('click', (e) => {
                const b = e.target.closest('[data-step]');
                if (! b) return;
                const step = Number(b.dataset.step) * (state.view === 'week' ? 7 : 1);
                if (step === 0) {
                    state.anchor = parse(todayKey);
                } else if (state.view === 'month') {
                    state.anchor.setMonth(state.anchor.getMonth() + step, 1);
                } else {
                    state.anchor.setDate(state.anchor.getDate() + step);
                }
                render();
            });
            pastBox?.addEventListener('change', () => { root.classList.toggle('show-past', pastBox.checked); render(); });

            document.addEventListener('click', (e) => {
                const edit = e.target.closest('[data-ws-cal-edit]');
                const cancel = e.target.closest('[data-ws-cal-cancel]');
                if (edit) {
                    const d = JSON.parse(edit.dataset.wsCalEdit);
                    const f = document.querySelector('[data-ws-cal-edit-form]');
                    f.action = d.update;
                    f.elements.event_key.value = d.key; f.elements.etag.value = d.etag; f.elements.summary.value = d.summary;
                    f.elements.start.value = d.start; f.elements.end.value = d.end; f.elements.timezone.value = d.timezone;
                    f.elements.confirmed.checked = false;
                    ws.openModal('ws-cal-edit');
                }
                if (cancel) {
                    const d = JSON.parse(cancel.dataset.wsCalCancel);
                    const f = document.querySelector('[data-ws-cal-cancel-form]');
                    f.action = d.url; f.elements.event_key.value = d.key; f.elements.confirmed.checked = false;
                    f.querySelector('[data-ws-cal-cancel-title]').textContent = d.title;
                    ws.openModal('ws-cal-cancel');
                }
                const availability = e.target.closest('[data-calendar-availability]');
                if (availability) {
                    const form = availability.closest('form'), result = form.querySelector('[data-calendar-result]');
                    availability.disabled = true;
                    ws.request('POST', availability.dataset.calendarAvailability, Object.fromEntries(new FormData(form)))
                        .then((r) => { result.textContent = r.message + ' Your time: ' + r.user_time + '. Their time: ' + r.prospect_time + '.'; })
                        .catch((error) => { result.textContent = error.message; })
                        .finally(() => { availability.disabled = false; });
                }
            });

            const auto = document.querySelector('#ws-cal-new[data-ws-autoopen]');
            if (auto) ws.openModal('ws-cal-new');
            render();
        })();
    </script>
@endpush
