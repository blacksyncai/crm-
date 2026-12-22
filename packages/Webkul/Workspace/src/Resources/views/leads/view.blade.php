@extends('workspace::layouts.app')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $canEdit = bouncer()->hasPermission('workspace.edit');
    $typeIcons = ['call' => 'phone', 'meeting' => 'calendar', 'lunch' => 'task', 'note' => 'note', 'email' => 'mail', 'file' => 'file', 'system' => 'bolt'];
    $status = $statuses->firstWhere('id', $statusId);
    $address = is_array($organization->address) ? collect($organization->address)->only(['address', 'city', 'state', 'postcode', 'country'])->filter(fn ($value) => is_string($value) && $value !== '')->implode(', ') : null;
    $openValue = $opportunities->filter(fn ($lead) => ! in_array($lead->stage?->code, ['won', 'lost']))->sum('lead_value');
    $defaultFrom = now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i');
    // Last 10 digits of each contact number → name (pairs first: flatMap would renumber numeric keys).
    $phoneNames = $organization->persons->flatMap(fn ($person) => collect($person->contact_numbers)->pluck('value')->filter()->map(fn ($number) => [substr(preg_replace('/\D/', '', (string) $number), -10), $person->name]))->filter(fn ($pair) => strlen($pair[0]) >= 7)->mapWithKeys(fn ($pair) => [$pair[0] => $pair[1]])->all();
    $calls = \Webkul\Workspace\Services\CallRecords::forLead($profileActivities, $communications, $phoneNames);
    $callsByKey = $calls->keyBy('key');
    $texts = $communications->where('kind', '!=', 'call');
    $callFeed = $calls->map(fn ($call) => ['call' => $call, 'at' => $call['at']])
        ->concat($texts->map(fn ($text) => ['text' => $text, 'at' => $text->created_at]))->sortByDesc(fn ($row) => $row['at']?->getTimestamp() ?? 0)->values();
    $latestCall = $calls->first(fn ($call) => $call['connected'] && ($call['summary'] || $call['transcript'] || $call['recording'] || $call['notes'] !== '')) ?? $calls->first();
    $defaultTo = now()->addDay()->setTime(10, 30)->format('Y-m-d\TH:i');
@endphp

@section('title', $organization->name)

@section('content')
    <a href="{{ route('admin.workspace.leads.index') }}" class="ws-btn is-ghost is-sm ws-profile-back">@include('workspace::partials.icon', ['name' => 'chevron-left', 'size' => 14]) @lang('workspace::app.leads.title')</a>
    @include('workspace::leads._header')
    @if (! empty($estateFile))@include('workspace::leads._estate-workspace')@endif
    <div class="ws-record ws-profile">
        {{-- Left: people, deals, tasks, then everything else about the company --}}
        <aside class="ws-record-side">
            <section class="ws-card-box" >
                <header class="ws-card-box-head">
                    <span>@lang('workspace::app.leads.view.tasks')<span class="ws-count">{{ $tasks->count() }}</span></span>
                    @if ($canEdit)<button type="button" class="ws-btn is-ghost is-sm" data-ws-compose="lunch">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 13]) Add task</button>@endif
                </header>
                <div class="ws-card-box-body">
                    @forelse ($tasks as $task)
                        @php $overdue = $task->schedule_from && $task->schedule_from->isPast() && ! $task->schedule_from->isToday(); @endphp
                        <div class="ws-task" data-ws-item>
                            @if ($canEdit)
                                <button type="button" class="ws-task-check" data-ws-done="{{ route('admin.workspace.activities.complete', $task->id) }}" title="@lang('workspace::app.inbox.mark-done')">@include('workspace::partials.icon', ['name' => 'check', 'size' => 11, 'stroke' => 3])</button>
                            @endif
                            <div style="min-width: 0;">
                                <div class="ws-task-title">{{ $task->title }}</div>
                                <div class="ws-task-meta">
                                    @include('workspace::partials.icon', ['name' => $typeIcons[$task->type] ?? 'task', 'size' => 11])
                                    @lang('workspace::app.types.'.$task->type) ·
                                    <span class="ws-due {{ $overdue ? 'is-overdue' : ($task->schedule_from?->isToday() ? 'is-today' : '') }}">{{ $presenter::due($task->schedule_from) }}</span>
                                    · {{ $task->user?->name }}
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="ws-empty-line">@lang('workspace::app.leads.view.no-tasks')</div>
                    @endforelse
                </div>
            </section>
            @include('workspace::leads._follow-ups')
            @include('workspace::leads._facts')
            @if (! empty($emailMemory) && (($emailMemory['facts']['emails'] ?? 0) || ! empty($emailMemory['meetings']) || ! empty($emailMemory['suggestions'])))@include('workspace::leads._email-memory')@endif
            <section class="ws-card-box">
                <header class="ws-card-box-head">
                    <span>@lang('workspace::app.leads.view.contacts')<span class="ws-count">{{ $organization->persons->count() }}</span></span>
                    @if (bouncer()->hasPermission('contacts.persons.create'))
                        <a class="ws-btn is-ghost is-sm is-icon" href="{{ route('admin.contacts.persons.create') }}" title="@lang('workspace::app.nav.contacts')">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14])</a>
                    @endif
                </header>
                <div class="ws-card-box-body">
                    @forelse ($organization->persons as $person)
                        @php
                            $phone = $presenter::first($person->contact_numbers);
                            $email = $presenter::first($person->emails);
                        @endphp
                        <div class="ws-contact">
                            <div class="ws-contact-name">{{ $person->name }}</div>
                            @if ($person->job_title)<div class="ws-contact-line">{{ $person->job_title }}</div>@endif
                            @if ($email)<div class="ws-contact-line">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 12])<a href="mailto:{{ $email }}">{{ $email }}</a></div>@endif
                            @if ($phone)<div class="ws-contact-line">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 12])<a href="tel:{{ $phone }}">{{ $phone }}</a></div>@endif
                            <div class="ws-contact-actions">
                                @if ($phone)<a href="tel:{{ $phone }}" class="ws-btn is-sm">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 13]) @lang('workspace::app.types.call')</a>@endif
                                @if ($email)<a href="mailto:{{ $email }}" class="ws-btn is-sm">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 13]) @lang('workspace::app.types.email')</a>@endif
                                <a href="{{ route('admin.contacts.persons.view', $person->id) }}" class="ws-btn is-sm is-icon is-ghost" title="@lang('workspace::app.leads.view.open-classic')">@include('workspace::partials.icon', ['name' => 'external', 'size' => 13])</a>
                            </div>
                        </div>
                    @empty
                        <div class="ws-empty-line">@lang('workspace::app.leads.view.no-contacts')</div>
                    @endforelse
                </div>
            </section>

            <section class="ws-card-box">
                <header class="ws-card-box-head">
                    <span>@lang('workspace::app.leads.view.opportunities')<span class="ws-count">{{ $opportunities->count() }}</span></span>
                    @if (bouncer()->hasPermission('leads.create'))
                        <a class="ws-btn is-ghost is-sm is-icon" href="{{ route('admin.leads.create') }}" title="@lang('workspace::app.leads.view.opportunities')">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14])</a>
                    @endif
                </header>
                <div class="ws-card-box-body">
                    @forelse ($opportunities as $opportunity)
                        <div class="ws-opp">
                            <div class="ws-opp-top">
                                <a class="ws-link" href="{{ route('admin.leads.view', $opportunity->id) }}">{{ $opportunity->title }}</a>
                                <span class="ws-strong ws-nowrap">{{ $presenter::money($opportunity->lead_value) }}</span>
                            </div>
                            <div class="ws-opp-bottom">
                                <span class="ws-stage-label {{ $opportunity->stage?->code === 'won' ? 'is-won' : ($opportunity->stage?->code === 'lost' ? 'is-lost' : '') }}" style="height: 20px; font-size: 11px;">{{ $opportunity->stage?->name }}</span>
                                <div class="ws-progress"><div style="width: {{ (int) $opportunity->stage?->probability }}%"></div></div>
                                <span>{{ (int) $opportunity->stage?->probability }}%</span>
                            </div>
                            @if ($canEdit)
                                @php $allPipelines ??= \Webkul\Lead\Models\Pipeline::query()->with(['stages' => fn ($q) => $q->orderBy('sort_order')])->orderBy('id')->get(); @endphp
                                <form method="POST" action="{{ route('admin.workspace.opportunities.move_to', $opportunity->id) }}" class="ws-opp-move">@csrf @method('PUT')
                                    <label class="ws-faint" for="ws-move-{{ $opportunity->id }}">Move to</label>
                                    <select id="ws-move-{{ $opportunity->id }}" class="ws-select is-sm" name="lead_pipeline_stage_id" onchange="this.form.submit()">
                                        @foreach ($allPipelines as $movePipeline)
                                            <optgroup label="{{ $movePipeline->name }}">
                                                @foreach ($movePipeline->stages as $moveStage)
                                                    <option value="{{ $moveStage->id }}" @selected((int) $opportunity->lead_pipeline_stage_id === (int) $moveStage->id)>{{ $moveStage->name }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </form>
                            @endif
                            @if ($opportunity->expected_close_date)
                                <div class="ws-contact-line">@include('workspace::partials.icon', ['name' => 'calendar', 'size' => 12]) {{ $opportunity->expected_close_date->format('M j, Y') }} · {{ $opportunity->user?->name }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="ws-empty-line">@lang('workspace::app.leads.view.no-opportunities')</div>
                    @endforelse
                </div>
            </section>
            <details class="ws-card-box ws-side-details" open>
                <summary class="ws-card-box-head">About</summary>
                <div class="ws-card-box-body">
                    <dl class="ws-kv">
                        <dt>@lang('workspace::app.leads.view.owner')</dt>
                        <dd>{{ $organization->user?->name ?? trans('workspace::app.common.unassigned') }}</dd>
                        <dt>@lang('workspace::app.leads.view.created')</dt>
                        <dd>{{ $organization->created_at?->format('M j, Y') }}</dd>
                        @if ($address)
                            <dt>@lang('workspace::app.leads.view.address')</dt>
                            <dd>{{ $address }}</dd>
                        @endif
                        <dt>Industry</dt>
                        <dd><a class="ws-link" href="{{ route('admin.workspace.industries.show', $industry?->id ?? 'unclassified') }}">{{ $industry?->name ?? 'Unclassified' }}</a></dd>
                    </dl>
                    @if ($canEdit)<form method="POST" action="{{ route('admin.workspace.industries.bulk') }}" class="ws-inline-edit">@csrf<input type="hidden" name="records[]" value="organization:{{ $organization->id }}"><input type="hidden" name="set_industry" value="1"><label class="ws-faint" for="ws-industry-pick">Change industry</label><select id="ws-industry-pick" class="ws-select is-sm" name="industry_id" onchange="this.form.submit()"><option value="">Unclassified</option>@foreach ($industries as $option)<option value="{{ $option->id }}" @selected($industry?->id === $option->id)>{{ $option->name }}</option>@endforeach</select></form>@endif
                </div>
            </details>
            @include('workspace::leads._qualification')
            @if ($opportunities->isNotEmpty())@include('workspace::leads._opportunity-financials')@endif
            @include('workspace::leads._platform-side')
            @include('workspace::blacksync._card', ['fit' => $blacksyncFit, 'organization' => $organization])
            @if ($wsAi)
                <section class="ws-ai-card" style="margin-top: 0; margin-bottom: 16px;" data-ws-brief>
                    <header class="ws-card-box-head">
                        <span>@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 14]) @lang('workspace::app.ai.brief.title')</span>
                        <button type="button" class="ws-btn is-ai is-sm" data-ws-ai-brief="{{ route('admin.workspace.ai.brief', $organization->id) }}">
                            @include('workspace::partials.icon', ['name' => 'refresh', 'size' => 12]) {{ $brief ? trans('workspace::app.ai.brief.refresh') : trans('workspace::app.ai.brief.generate') }}
                        </button>
                    </header>
                    <div class="ws-card-box-body" data-ws-brief-body>
                        @include('workspace::leads._brief', [
                            'brief' => $brief?->content,
                            'generatedAt' => $brief?->updated_at,
                            'generatedBy' => $brief?->generator?->name,
                        ])
                    </div>
                </section>
            @endif

        </aside>

        {{-- Center: composer and timeline --}}
        <div class="ws-record-main">
            @if ($canEdit)
                @php
                    $emailOptions = $organization->persons->flatMap(fn ($person) => collect($person->emails)->pluck('value')->filter()->map(fn ($email) => ['email' => $email, 'person' => $person]))->values();
                @endphp
                <div class="ws-composer is-collapsed" data-ws-composer>
                    <button type="button" class="ws-composer-launch" data-ws-composer-launch>@include('workspace::partials.icon', ['name' => 'note', 'size' => 15]) <span>Write a note, log a call, add a task…</span></button>
                    <div class="ws-composer-tabs">
                        <button type="button" class="ws-composer-tab is-active" data-ws-composer-tab data-type="note" data-done="1" data-schedule="0" data-title="0" data-placeholder="@lang('workspace::app.leads.view.composer.note-placeholder')">@include('workspace::partials.icon', ['name' => 'note', 'size' => 14]) @lang('workspace::app.leads.view.composer.note')</button>
                        <button type="button" class="ws-composer-tab" data-ws-composer-tab data-type="call" data-done="1" data-schedule="0" data-title="0" data-placeholder="@lang('workspace::app.leads.view.composer.call-placeholder')">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 14]) @lang('workspace::app.leads.view.composer.call')</button>
                        <button type="button" class="ws-composer-tab" data-ws-composer-tab data-type="lunch" data-done="0" data-schedule="1" data-title="1" data-placeholder="@lang('workspace::app.leads.view.composer.task-placeholder')">@include('workspace::partials.icon', ['name' => 'task', 'size' => 14]) @lang('workspace::app.leads.view.composer.task')</button>
                        <button type="button" class="ws-composer-tab" data-ws-composer-tab data-type="meeting" data-done="0" data-schedule="1" data-title="1" data-placeholder="@lang('workspace::app.leads.view.composer.meeting-placeholder')">@include('workspace::partials.icon', ['name' => 'calendar', 'size' => 14]) @lang('workspace::app.leads.view.composer.meeting')</button>
                        <button type="button" class="ws-composer-tab" data-ws-composer-tab data-type="email" data-done="0" data-schedule="0" data-title="0" data-placeholder="">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14]) @lang('workspace::app.leads.view.composer.email')</button>
                    </div>

                <form method="POST" action="{{ route('admin.workspace.activities.store') }}" data-ws-ajax data-ws-activity-form>
                    @csrf
                    <input type="hidden" name="organization_id" value="{{ $organization->id }}">
                    <input type="hidden" name="type" value="note">
                    <input type="hidden" name="is_done" value="1">

                    <div class="ws-composer-body">
                        <input class="ws-input is-full" name="title" placeholder="{{ trans('workspace::app.activities.default-titles.lunch') }}" hidden disabled>
                        <textarea class="ws-textarea" name="comment" placeholder="@lang('workspace::app.leads.view.composer.note-placeholder')"></textarea>
                    </div>

                    <div class="ws-composer-foot">
                        <select class="ws-select" name="person_id" aria-label="@lang('workspace::app.leads.view.composer.contact')">
                            <option value="">@lang('workspace::app.leads.view.composer.contact'): @lang('workspace::app.leads.view.composer.none')</option>
                            @foreach ($organization->persons as $person)
                                <option value="{{ $person->id }}" @selected($loop->first)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        <select class="ws-select" name="lead_id" aria-label="@lang('workspace::app.leads.view.composer.opportunity')">
                            <option value="">@lang('workspace::app.leads.view.composer.opportunity'): @lang('workspace::app.leads.view.composer.none')</option>
                            @foreach ($opportunities as $opportunity)
                                <option value="{{ $opportunity->id }}" @selected((int) request('opportunity') === (int) $opportunity->id)>{{ $opportunity->title }}</option>
                            @endforeach
                        </select>
                        @php
                            $wsBoards = app(\Webkul\Workspace\Repositories\TaskPipelineRepository::class)->options();
                            $wsBoardDefault = app(\Webkul\Workspace\Repositories\TaskPipelineRepository::class)->forRole('client', $wsBoards);
                        @endphp
                        <select class="ws-select" name="pipeline_id" aria-label="Task board" title="Which task board this lands on" data-ws-task-only hidden disabled>
                            @foreach ($wsBoards as $wsBoard)
                                <option value="{{ $wsBoard->id }}" @selected($wsBoard->id === $wsBoardDefault)>Board: {{ $wsBoard->name }}</option>
                            @endforeach
                            <option value="" @selected(! $wsBoardDefault)>Board: General</option>
                        </select>
                        <label class="ws-muted" data-ws-schedule hidden>@lang('workspace::app.leads.view.composer.due') <input class="ws-input" type="datetime-local" name="schedule_from" value="{{ $defaultFrom }}" disabled></label>
                        <label class="ws-muted" data-ws-schedule hidden>@lang('workspace::app.leads.view.composer.ends') <input class="ws-input" type="datetime-local" name="schedule_to" value="{{ $defaultTo }}" disabled></label>
                        <span class="ws-spacer"></span>
                        @if ($wsAi)
                            <div class="ws-menu">
                                <button type="button" class="ws-btn is-ai is-sm" data-ws-menu-toggle>@include('workspace::partials.icon', ['name' => 'wand', 'size' => 13]) @lang('workspace::app.leads.view.composer.ai-rewrite')</button>
                                <div class="ws-menu-list is-up" style="right: 0; left: auto;">
                                    @foreach (trans('workspace::app.leads.view.composer.ai-modes') as $mode => $label)
                                        <button type="button" class="ws-menu-item" data-ws-ai-rewrite="{{ route('admin.workspace.ai.rewrite') }}" data-mode="{{ $mode }}">{{ $label }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <button type="submit" class="ws-btn is-primary is-sm">@lang('workspace::app.leads.view.composer.submit')</button>
                    </div>
                </form>

                <form method="POST" action="{{ route('admin.workspace.leads.email', $organization->id) }}" data-ws-ajax data-ws-email-form hidden>
                    @csrf
                    <input type="hidden" name="person_id" value="">
                    @if ($wsAi)
                        <div class="ws-ai-bar">
                            @include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 15])
                            <input class="ws-input" data-ws-ai-instruction placeholder="@lang('workspace::app.leads.view.composer.ai-instruction')">
                            <button type="button" class="ws-btn is-ai is-sm" data-ws-ai-draft="{{ route('admin.workspace.ai.draft', $organization->id) }}">@include('workspace::partials.icon', ['name' => 'wand', 'size' => 13]) @lang('workspace::app.leads.view.composer.ai-draft')</button>
                        </div>
                    @endif
                    <div class="ws-email-fields">
                        <div class="ws-email-field">
                            <label for="ws-email-to">@lang('workspace::app.leads.view.composer.to')</label>
                            <input id="ws-email-to" name="to" type="email" list="ws-email-options" value="{{ $emailOptions->first()['email'] ?? '' }}" required autocomplete="off">
                            <datalist id="ws-email-options">
                                @foreach ($emailOptions as $option)
                                    <option value="{{ $option['email'] }}" data-person="{{ $option['person']->id }}">{{ $option['person']->name }}</option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="ws-email-field">
                            <label for="ws-email-cc">@lang('workspace::app.leads.view.composer.cc')</label>
                            <input id="ws-email-cc" name="cc" autocomplete="off">
                        </div>
                        <div class="ws-email-field">
                            <label for="ws-email-from">From</label>
                            <select class="ws-select" id="ws-email-from" name="mailbox_id"><option value="">Workspace sender</option>@foreach($mailboxes as $mailbox)<option value="{{ $mailbox->id }}">{{ $mailbox->address }}</option>@endforeach</select>
                        </div>
                        <div class="ws-email-field">
                            <label for="ws-email-subject">@lang('workspace::app.leads.view.composer.subject')</label>
                            <input id="ws-email-subject" name="subject" required maxlength="255">
                        </div>
                    </div>
                    <div class="ws-composer-body">
                        <textarea class="ws-textarea" name="body" required placeholder="@lang('workspace::app.leads.view.composer.email-placeholder')" style="min-height: 140px;"></textarea>
                    </div>
                    <div class="ws-composer-foot">
                        <select class="ws-select" name="lead_id" aria-label="@lang('workspace::app.leads.view.composer.opportunity')">
                            <option value="">@lang('workspace::app.leads.view.composer.opportunity'): @lang('workspace::app.leads.view.composer.none')</option>
                            @foreach ($opportunities as $opportunity)
                                <option value="{{ $opportunity->id }}" @selected((int) request('opportunity') === (int) $opportunity->id)>{{ $opportunity->title }}</option>
                            @endforeach
                        </select>
                        @if ($emailOptions->isEmpty())
                            <span class="ws-muted" style="font-size: 12px;">@lang('workspace::app.leads.view.composer.no-email')</span>
                        @endif
                        <span class="ws-spacer"></span>
                        @if ($wsAi)
                            <div class="ws-menu">
                                <button type="button" class="ws-btn is-ai is-sm" data-ws-menu-toggle>@include('workspace::partials.icon', ['name' => 'wand', 'size' => 13]) @lang('workspace::app.leads.view.composer.ai-rewrite')</button>
                                <div class="ws-menu-list is-up" style="right: 0; left: auto;">
                                    @foreach (trans('workspace::app.leads.view.composer.ai-modes') as $mode => $label)
                                        @continue($mode === 'clean')
                                        <button type="button" class="ws-menu-item" data-ws-ai-rewrite="{{ route('admin.workspace.ai.rewrite') }}" data-mode="{{ $mode }}">{{ $label }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <button type="submit" class="ws-btn is-primary is-sm">@include('workspace::partials.icon', ['name' => 'send', 'size' => 13]) @lang('workspace::app.leads.view.composer.send')</button>
                    </div>
                </form>
                </div>
            @endif

            @if ($latestCall)
                <section class="ws-latest-call" aria-label="Latest call">
                    <div class="ws-latest-call-head"><span>Latest call</span>@if ($calls->count() > 1)<button type="button" class="ws-link" data-ws-tab-go="calls">All {{ $calls->count() }} calls</button>@endif</div>
                    @include('workspace::leads._call', ['call' => $latestCall, 'variant' => 'hero'])
                </section>
            @endif

            <nav class="ws-profile-tabs" role="tablist" aria-label="Company history">
                <button type="button" role="tab" data-ws-tab="activity" class="is-active">@include('workspace::partials.icon', ['name' => 'bolt', 'size' => 14]) Activity</button>
                <button type="button" role="tab" data-ws-tab="emails">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14]) Emails <span>{{ number_format($emailCount) }}</span></button>
                <button type="button" role="tab" data-ws-tab="calls">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 14]) Calls & texts <span>{{ $callFeed->count() }}</span></button>
                @php $salesCalls = $calls->filter(fn ($call) => $call['sales'] ?? false)->values(); @endphp
                <button type="button" role="tab" data-ws-tab="sales">@include('workspace::partials.icon', ['name' => 'trophy', 'size' => 14]) Sales calls <span>{{ $salesCalls->count() }}</span></button>
                <button type="button" role="tab" data-ws-tab="files">@include('workspace::partials.icon', ['name' => 'paperclip', 'size' => 14]) Files <span>{{ $files->count() }}</span></button>
            </nav>
            <section data-ws-tab-panel="emails" role="tabpanel" hidden>@include('workspace::leads._emails')</section>
            <section data-ws-tab-panel="calls" role="tabpanel" hidden>
                <div class="ws-tab-toolbar"><input class="ws-input" type="search" data-ws-list-search="calls" placeholder="Search calls, numbers, transcripts"><span class="ws-spacer"></span>@if ($canEdit)<button type="button" class="ws-btn is-sm is-primary" data-ws-open="ws-call">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 13]) Call</button><button type="button" class="ws-btn is-sm" data-ws-open="ws-sms">@include('workspace::partials.icon', ['name' => 'chat', 'size' => 13]) Text</button>@if ($blacksyncConnected)<button type="button" class="ws-btn is-sm" data-ws-blacksync-calls="{{ route('admin.workspace.leads.blacksync_calls', $organization->id) }}" title="Look up past BlackSync AI calls to this lead's numbers">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 13]) Check BlackSync</button>@endif @endif</div>
                @unless ($blacksyncConnected)<p class="ws-help ws-cc-connect">BlackSync AI calls show up here on their own once BlackSync has logged them. To also bring in calls made before this contact was in the CRM, connect your BlackSync account in <a class="ws-link" href="{{ route('admin.workspace.native.index') }}" target="_top">Settings → BlackSync voice platform</a>.</p>@endunless
                <div data-ws-list="calls">
                    @forelse ($callFeed as $row)
                        @if (isset($row['call']))
                            @include('workspace::leads._call', ['call' => $row['call'], 'variant' => 'list'])
                        @else
                            @include('workspace::leads._communication', ['message' => $row['text']])
                        @endif
                    @empty
                        <div class="ws-empty" style="padding: 40px 0;"><div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'phone', 'size' => 24])</div><p>No calls or texts yet. Calls placed from the CRM are logged here with their recording, transcript and AI summary.</p></div>
                    @endforelse
                    <p class="ws-muted ws-tab-note" data-ws-list-empty hidden>No calls match your search.</p>
                </div>
            </section>
            <section data-ws-tab-panel="sales" role="tabpanel" hidden>
                <div class="ws-tab-toolbar"><span class="ws-muted">Discovery and sales calls with their result, notes and drafted follow-up.</span><span class="ws-spacer"></span>@if ($canEdit)<a class="ws-btn is-sm is-primary" target="_top" href="{{ route('admin.workspace.conversations.index', ['channel' => 'sales']) }}">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 13]) Log a sales call</a>@endif</div>
                @forelse ($salesCalls as $call)
                    @include('workspace::leads._call', ['call' => $call, 'variant' => 'list'])
                @empty
                    <div class="ws-empty" style="padding: 40px 0;"><div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'trophy', 'size' => 24])</div><p>No sales calls logged yet. Log one from Conversations › Sales calls with its result, notes and follow-up.</p></div>
                @endforelse
            </section>
            <section data-ws-tab-panel="files" role="tabpanel" hidden>@include('workspace::leads._files')</section>
            <section data-ws-tab-panel="activity" role="tabpanel">
            <div class="ws-timeline">
                <div class="ws-lead-actionbar"><select class="ws-select" data-ws-timeline-filter aria-label="Activity filter"><option value="all">All activity</option><option value="important">Important</option><option value="conversations">Conversations</option><option value="notes">Notes & summaries</option></select><input class="ws-input" type="search" data-ws-timeline-search placeholder="Search activity"></div>
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <h2 class="ws-timeline-head">@lang('workspace::app.leads.view.activity')</h2>
                    @if ($systemCount)
                        <a class="ws-btn is-ghost is-sm" href="{{ request()->fullUrlWithQuery(['updates' => $showUpdates ? null : 1]) }}">
                            @include('workspace::partials.icon', ['name' => 'bolt', 'size' => 13])
                            {{ $showUpdates ? trans('workspace::app.leads.view.hide-updates') : trans('workspace::app.leads.view.show-updates', ['count' => $systemCount]) }}
                        </a>
                    @endif
                </div>

                @forelse ($timeline as $entry)
                    {{-- The latest call already sits above the tabs. --}}
                    @continue($latestCall && $entry['kind'] !== 'email' && ($latestCall['key'] === ($entry['kind'] === 'communication' ? 'c' : 'a').$entry['record']->id))
                    @if ($entry['kind'] === 'communication' && $callsByKey->has('c'.$entry['record']->id))
                        @include('workspace::leads._call', ['call' => $callsByKey['c'.$entry['record']->id], 'variant' => 'timeline'])
                    @elseif ($entry['kind'] === 'communication')
                        @include('workspace::leads._communication', ['message' => $entry['record']])
                    @elseif ($entry['kind'] === 'activity' && $callsByKey->has('a'.$entry['record']->id))
                        @include('workspace::leads._call', ['call' => $callsByKey['a'.$entry['record']->id], 'variant' => 'timeline'])
                    @elseif ($entry['kind'] === 'email')
                        @php $email = $entry['record']; @endphp
                        <div class="ws-event" data-ws-timeline-kind="email">
                            <span class="ws-type-icon is-email">@include('workspace::partials.icon', ['name' => 'mail', 'size' => 14])</span>
                            <div>
                                <div class="ws-event-head">
                                    <a class="ws-event-title ws-link" href="{{ $profileMailLinks->has($email->id) ? route('admin.workspace.inbox.index',['message'=>$profileMailLinks[$email->id]->id,'organization'=>$organization->id,'panel'=>request()->boolean('panel')?1:null]) : route('admin.mail.view', ['route' => collect($email->folders)->first() ?? 'inbox', 'id' => $email->id]) }}">{{ $email->subject }}</a>
                                    <span class="ws-muted">{{ $presenter::sender($email) }}</span>
                                    <span class="ws-event-time">{{ $email->created_at?->format('M j, Y g:ia') }}</span>
                                </div>
                                <details><summary class="ws-link">Read email</summary><div class="ws-event-body">{!! \Webkul\Workspace\Services\MailText::linked(\Webkul\Workspace\Http\Controllers\CommunicationCenterController::plain($email->reply)) !!}</div></details>
                            </div>
                        </div>
                    @else
                        @php $activity = $entry['record']; $isImportant = $relatedRecords->where('kind','important')->contains(fn($record)=>($record->data['activity_id']??null)==$activity->id); @endphp
                        <div data-ws-timeline-kind="{{ $activity->type }}" data-important="{{ $isImportant ? '1':'0' }}" class="ws-event {{ $activity->type === 'system' ? 'is-system' : '' }}">
                            <span class="ws-type-icon is-{{ $activity->type }}">@include('workspace::partials.icon', ['name' => $typeIcons[$activity->type] ?? 'note', 'size' => 14])</span>
                            <div>
                                <div class="ws-event-head">
                                    <span class="ws-event-title">{{ $activity->title ?: trans('workspace::app.types.'.$activity->type) }}</span>
                                    @if ($activity->user && $activity->type !== 'system')
                                        <span class="ws-muted">@lang('workspace::app.leads.view.by', ['name' => $activity->user->name])</span>
                                    @endif
                                    @if ($activity->persons->isNotEmpty())<span class="ws-tag">{{ $activity->persons->pluck('name')->implode(', ') }}</span>@endif
                                    <span class="ws-event-time">{{ ($activity->schedule_from ?? $activity->created_at)?->format('M j, Y g:ia') }}</span>
                                </div>
                                @if($canEdit)<form method="POST" action="{{ route('admin.workspace.leads.important',$organization->id) }}" data-ws-ajax>@csrf<input type="hidden" name="activity_id" value="{{ $activity->id }}"><button class="ws-btn is-ghost is-sm" type="submit">{{ $isImportant ? '★ Important' : '☆ Mark important' }}</button></form>@endif
                                @if ($activity->comment)
                                    @php $wsFields = str_starts_with(ltrim((string) $activity->comment), '{') ? json_decode($activity->comment, true) : null; @endphp
                                    @if (is_array($wsFields) && $wsFields)
                                        <dl class="ws-event-fields">@foreach (\Illuminate\Support\Arr::except($wsFields, ['email_id', 'form_name', 'skip']) as $wsKey => $wsValue)@if (is_scalar($wsValue) && (string) $wsValue !== '')<dt>{{ \Illuminate\Support\Str::headline($wsKey) }}</dt><dd>{!! nl2br(e(str_replace('\\n', "\n", (string) $wsValue))) !!}</dd>@endif @endforeach</dl>
                                    @else
                                        <div class="ws-event-body">{{ strip_tags($activity->comment) }}</div>
                                    @endif
                                @endif
                                @php($extra = is_string($activity->additional) ? (json_decode($activity->additional, true) ?: []) : (array) $activity->additional)
                                @if (is_string($extra['transcript'] ?? null) && $extra['transcript'] !== '')
                                    <details class="ws-transcript">
                                        <summary>Transcript <span class="ws-muted">· {{ number_format(str_word_count($extra['transcript'])) }} words</span></summary>
                                        <div class="ws-transcript-body">{{ $extra['transcript'] }}</div>
                                    </details>
                                @endif
                                @if (is_string($extra['call_url'] ?? null) && str_starts_with($extra['call_url'], 'https://'))
                                    <a class="ws-link" href="{{ $extra['call_url'] }}" target="_blank" rel="noopener noreferrer">Recording and call details</a>
                                @endif
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="ws-empty" style="padding: 40px 0;">
                        <div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'sparkles', 'size' => 24])</div>
                        <p>@lang('workspace::app.leads.view.no-activity')</p>
                    </div>
                @endforelse
            </div>
            </section>
        </div>
    </div>
    @include('workspace::leads._platform-modals')
@endsection

@push('scripts')
@include('workspace::leads._call-scripts')
<script>
(() => {
    // Left column: each section folds open or shut from its header; the choice is remembered per section.
    const store = (() => { try { return JSON.parse(localStorage.getItem('ws.leadFolds') || '{}'); } catch { return {}; } })();
    document.querySelectorAll('.ws-record-side > section').forEach(section => {
        const head = section.querySelector(':scope > header');
        if (!head) return;
        const key = head.textContent.replace(/\d+/g, '').replace(/\s+/g, ' ').trim().slice(0, 40);
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'ws-side-fold'; button.setAttribute('aria-label', 'Show or hide ' + key);
        button.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>';
        head.append(button);
        const set = folded => { section.classList.toggle('is-folded', folded); button.setAttribute('aria-expanded', folded ? 'false' : 'true'); };
        set(!!store[key]);
        head.addEventListener('click', e => {
            if (e.target.closest('a, input, select, textarea, button:not(.ws-side-fold)')) return;
            set(!section.classList.contains('is-folded'));
            store[key] = section.classList.contains('is-folded') ? 1 : 0;
            try { localStorage.setItem('ws.leadFolds', JSON.stringify(store)); } catch {}
        });
    });
})();
(() => {
    const tabs = [...document.querySelectorAll('[data-ws-tab]')];
    const show = (name, scroll) => {
        if (!tabs.some(tab => tab.dataset.wsTab === name)) name = 'activity';
        tabs.forEach(tab => { const on = tab.dataset.wsTab === name; tab.classList.toggle('is-active', on); tab.setAttribute('aria-selected', on ? 'true' : 'false'); });
        document.querySelectorAll('[data-ws-tab-panel]').forEach(panel => { panel.hidden = panel.dataset.wsTabPanel !== name; });
        history.replaceState(null, '', name === 'activity' ? location.pathname + location.search : '#' + name);
        if (scroll) document.querySelector('.ws-profile-tabs')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    tabs.forEach(tab => tab.addEventListener('click', () => show(tab.dataset.wsTab)));
    document.querySelectorAll('[data-ws-tab-go]').forEach(button => button.addEventListener('click', () => show(button.dataset.wsTabGo, true)));
    const hash = location.hash.replace('#', '').replace('lead-files', 'files');
    if (hash) show(hash);

    document.querySelectorAll('[data-ws-list-search]').forEach(input => input.addEventListener('input', () => filter(input.dataset.wsListSearch)));
    document.querySelectorAll('[data-ws-file-filter]').forEach(chip => chip.addEventListener('click', () => {
        document.querySelectorAll('[data-ws-file-filter]').forEach(other => other.classList.toggle('is-active', other === chip));
        filter('files');
    }));
    function filter(name) {
        const list = document.querySelector(`[data-ws-list="${name}"]`);
        const query = (document.querySelector(`[data-ws-list-search="${name}"]`)?.value || '').trim().toLowerCase();
        const source = name === 'files' ? document.querySelector('[data-ws-file-filter].is-active')?.dataset.wsFileFilter : '';
        let shown = 0;
        list.querySelectorAll(':scope > [data-ws-search-text]').forEach(item => {
            const text = (item.dataset.wsSearchText + ' ' + item.textContent).toLowerCase();
            const visible = (!query || text.includes(query)) && (!source || item.dataset.wsFileSource === source);
            item.hidden = !visible;
            if (visible) shown++;
        });
        const empty = list.querySelector('[data-ws-list-empty]');
        if (empty) empty.hidden = shown > 0 || !list.querySelector('[data-ws-search-text]');
    }
})();
</script>
<script>
(() => {
    // The composer stays one line until someone writes.
    const composer = document.querySelector('[data-ws-composer]');
    const expand = () => composer?.classList.remove('is-collapsed');
    document.addEventListener('click', event => { if (event.target.closest('[data-ws-compose], [data-ws-composer-tab]')) expand(); }, true);
    composer?.querySelector('[data-ws-composer-launch]')?.addEventListener('click', () => { expand(); composer.querySelector('[data-ws-activity-form] textarea')?.focus(); });

    document.querySelector('[data-ws-blacksync-calls]')?.addEventListener('click', async event => {
        const button = event.currentTarget; button.disabled = true; const label = button.innerHTML; button.textContent = 'Checking BlackSync…';
        try {
            const response = await fetch(button.dataset.wsBlacksyncCalls, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' }, credentials: 'same-origin' });
            const data = await response.json().catch(() => ({}));
            if (response.ok && data.added) { sessionStorage.setItem('ws-toast', data.message); location.hash = 'calls'; location.reload(); return; }
            button.textContent = data.message || 'BlackSync could not be reached.';
        } catch (e) { button.textContent = 'BlackSync could not be reached.'; }
        setTimeout(() => { button.innerHTML = label; button.disabled = false; }, 4000);
    });

    // A draft from the agent opens in the email composer for review; nothing is sent until Send.
    try {
        const agentDraft = JSON.parse(sessionStorage.getItem('ws-agent-draft') || 'null');
        if (agentDraft && agentDraft.path === location.pathname) {
            sessionStorage.removeItem('ws-agent-draft');
            document.querySelector('[data-ws-composer-tab][data-type="email"]')?.click();
            const set = (selector, value) => { const el = document.querySelector(selector); if (el && value) { el.value = value; el.dispatchEvent(new Event('input', { bubbles: true })); } };
            set('#ws-email-to', agentDraft.to); set('#ws-email-subject', agentDraft.subject); set('.ws-composer-body textarea[name=body]', agentDraft.body);
            document.querySelector('.ws-composer-body textarea[name=body]')?.scrollIntoView({ block: 'center' });
            window.ws?.toast?.('Draft from the agent. Review it, then press Send.');
        }
    } catch (e) {}

})();
</script>
<script>document.addEventListener('DOMContentLoaded',()=>{const type=new URL(location.href).searchParams.get('compose');if(['note','email','lunch','meeting'].includes(type)){document.querySelector(`[data-ws-composer-tab][data-type="${type}"]`)?.click();document.querySelector('[data-ws-composer]')?.scrollIntoView({block:'start'})}});</script>
@endpush
