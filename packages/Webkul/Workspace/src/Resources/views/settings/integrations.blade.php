@extends('workspace::settings._layout')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $statusLabels = trans('workspace::app.integrations.status');
    $initials = ['close' => 'C', 'hubspot' => 'H', 'pipedrive' => 'P'];
@endphp

@section('title', trans('workspace::app.integrations.title'))

@section('settings')
    <header data-ws-sync-status-url="{{ route('admin.workspace.settings.integrations.status') }}">
        <div>
            <h1>@lang('workspace::app.integrations.title')</h1>
            <p>@lang('workspace::app.integrations.intro')</p>
        </div>
        <div class="ws-page-actions">
            <button type="button" class="ws-btn is-primary" data-ws-open="ws-connect">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) @lang('workspace::app.integrations.connect')</button>
        </div>
    </header>

    @if (bouncer()->hasPermission('workspace.settings'))
        @php
            $blacksyncTokens = app(\Webkul\Workspace\Repositories\ConnectionRepository::class)->getModel()->newQuery()->where('kind', \Webkul\Workspace\Http\Middleware\BlacksyncApiToken::KIND)->latest()->get();
            $tokenOwners = \Webkul\User\Models\UserProxy::modelClass()::query()->whereIn('id', $blacksyncTokens->pluck('user_id')->filter())->pluck('name', 'id');
        @endphp
        <section class="ws-section" id="blacksync-ai">
            <header><h2>BlackSync AI</h2></header>
            <div class="ws-section-body">
                <p class="ws-muted">Connect the BlackSync AI calling app (blacksync.si). It logs every AI call with its summary and transcript on the person's timeline, moves leads through your pipelines and respects Do not call. Create a token, then paste it in the app under Integrations → BlackSync CRM. A token sees only this workspace.</p>
                @if (session('blacksync_token'))
                    <div class="ws-field" style="margin-top: 10px;">
                        <label>Your new token. Copy it now: it is shown only once.</label>
                        <div style="display: flex; gap: 8px; align-items: center;"><code class="ws-help" style="flex: 1; word-break: break-all;">{{ session('blacksync_token') }}</code><button type="button" class="ws-btn is-sm" data-ws-copy-text="{{ session('blacksync_token') }}">@include('workspace::partials.icon', ['name' => 'copy', 'size' => 12]) Copy</button></div>
                    </div>
                @endif
                @foreach ($blacksyncTokens as $token)
                    <div class="ws-check-row">
                        <div style="flex: 1;"><strong>{{ $token->data['name'] ?? 'BlackSync AI' }}</strong>
                            <p class="ws-muted">Created {{ $token->created_at?->diffForHumans() }}{{ isset($tokenOwners[$token->user_id]) ? ' by '.$tokenOwners[$token->user_id] : '' }} · last used {{ ! empty($token->data['last_used_at']) ? \Carbon\Carbon::createFromTimestamp($token->data['last_used_at'])->diffForHumans() : 'never' }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.delete', $token->id) }}" onsubmit="return confirm('Revoke this token? The BlackSync AI app will stop syncing until you give it a new one.')">@csrf @method('DELETE')<button type="submit" class="ws-btn is-sm">Revoke</button></form>
                    </div>
                @endforeach
                <form method="POST" action="{{ route('admin.workspace.blacksync_tokens.store') }}" style="display: flex; gap: 8px; margin-top: 12px;">
                    @csrf
                    <input class="ws-input" name="name" maxlength="100" placeholder="Token name (optional)" style="flex: 1;">
                    <button type="submit" class="ws-btn is-primary">@include('workspace::partials.icon', ['name' => 'plus', 'size' => 14]) Create token</button>
                </form>
            </div>
        </section>
    @endif

    @forelse ($integrations as $integration)
        @php $provider = $providers[$integration->provider] ?? null; @endphp
        <section class="ws-section" data-ws-integration="{{ $integration->id }}" data-busy="{{ $integration->isBusy() ? 1 : 0 }}">
            <header>
                <span class="ws-provider-logo is-{{ $integration->provider }}">{{ $initials[$integration->provider] ?? '?' }}</span>
                <div class="ws-integration-meta">
                    <strong>{{ $integration->name }}</strong>
                    <span class="ws-muted">
                        {{ $provider ? $provider::label() : $integration->provider }} ·
                        {{ $integration->last_synced_at ? trans('workspace::app.integrations.last-synced', ['time' => $integration->last_synced_at->diffForHumans()]) : trans('workspace::app.integrations.never-synced') }}
                        @if ($integration->auto_sync) · @lang('workspace::app.integrations.auto-sync-help', ['minutes' => config('workspace.sync.interval')]) @endif
                    </span>
                </div>
                <span class="ws-spacer"></span>
                <span class="ws-badge is-{{ $integration->status }}" data-ws-integration-status data-labels='@json($statusLabels)'>{{ $statusLabels[$integration->status] ?? $integration->status }}</span>
                <button type="button" class="ws-btn is-sm" data-ws-post="{{ route('admin.workspace.settings.integrations.sync', $integration->id) }}" @disabled($integration->isBusy())>
                    @include('workspace::partials.icon', ['name' => 'refresh', 'size' => 13]) @lang('workspace::app.integrations.sync-now')
                </button>
                <div class="ws-menu">
                    <button type="button" class="ws-btn is-sm is-icon" data-ws-menu-toggle>@include('workspace::partials.icon', ['name' => 'more', 'size' => 14])</button>
                    <div class="ws-menu-list" style="right: 0; left: auto;">
                        <button type="button" class="ws-menu-item" data-ws-open="ws-edit-{{ $integration->id }}">@include('workspace::partials.icon', ['name' => 'key']) @lang('workspace::app.integrations.edit')</button>
                        <button type="button" class="ws-menu-item" data-ws-post="{{ route('admin.workspace.settings.integrations.sync', $integration->id) }}" data-ws-body='{"full":1}'>@include('workspace::partials.icon', ['name' => 'refresh']) @lang('workspace::app.integrations.full-sync')</button>
                        <div class="ws-menu-sep"></div>
                        <form method="POST" action="{{ route('admin.workspace.settings.integrations.delete', $integration->id) }}" data-ws-ajax data-ws-confirm="@lang('workspace::app.integrations.disconnect-confirm')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ws-menu-item" style="color: var(--ws-danger);">@include('workspace::partials.icon', ['name' => 'trash']) @lang('workspace::app.integrations.disconnect')</button>
                        </form>
                    </div>
                </div>
            </header>

            @if ($integration->status === 'failed' && $integration->last_error)
                <div class="ws-integration-error" style="margin-top: 14px;">@include('workspace::partials.icon', ['name' => 'alert', 'size' => 13]) {{ $integration->last_error }}</div>
            @endif

            <div class="ws-integration-progress" data-ws-integration-progress data-template="{{ trans('workspace::app.integrations.run.counts') }}" @if (! $integration->isBusy()) hidden @endif style="margin-top: 14px;">
                @if ($integration->isBusy() && ($current = $integration->runs->first()))
                    {{ trans('workspace::app.integrations.run.counts', ['created' => $current->total('created'), 'updated' => $current->total('updated'), 'failed' => $current->total('failed')]) }}
                @else
                    @lang('workspace::app.integrations.status.queued')
                @endif
            </div>

            <table class="ws-table">
                <thead>
                    <tr>
                        <th style="padding-left: 18px;">@lang('workspace::app.integrations.history')</th>
                        <th>@lang('workspace::app.common.status')</th>
                        @foreach (trans('workspace::app.integrations.kinds') as $label)
                            <th class="is-num">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($integration->runs as $run)
                        <tr>
                            <td style="padding-left: 18px;">
                                <div>{{ ($run->started_at ?? $run->created_at)->format('M j, g:ia') }}</div>
                                <div class="ws-muted" style="font-size: 12px;">
                                    {{ $run->is_incremental ? trans('workspace::app.integrations.run.incremental') : trans('workspace::app.integrations.run.full') }}
                                    @if ($run->started_at && $run->finished_at) · {{ trans('workspace::app.integrations.run.duration', ['seconds' => $run->finished_at->diffInSeconds($run->started_at, true)]) }} @endif
                                    @if ($run->triggeredBy) · {{ $run->triggeredBy->name }} @endif
                                </div>
                            </td>
                            <td>
                                <span class="ws-badge is-{{ $run->status }}">{{ $statusLabels[$run->status] ?? $run->status }}</span>
                                @if ($run->error)
                                    <div class="ws-muted" style="font-size: 12px; max-width: 280px; margin-top: 4px;">{{ \Illuminate\Support\Str::limit($run->error, 140) }}</div>
                                @endif
                            </td>
                            @foreach (array_keys(trans('workspace::app.integrations.kinds')) as $kind)
                                @php $counts = $run->stats[$kind] ?? null; @endphp
                                <td class="is-num">
                                    @if ($counts)
                                        <div class="ws-strong">{{ number_format(($counts['created'] ?? 0) + ($counts['updated'] ?? 0)) }}</div>
                                        <div class="ws-muted" style="font-size: 11.5px;">+{{ number_format($counts['created'] ?? 0) }} @if (! empty($counts['failed']))<span style="color: var(--ws-danger);">· {{ $counts['failed'] }}✕</span>@endif</div>
                                    @else
                                        <span class="ws-faint">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        @if (! empty($run->stats['errors']))
                            <tr>
                                <td colspan="7" style="padding-left: 18px; background: #fffafa;">
                                    <details>
                                        <summary class="ws-muted" style="cursor: pointer; font-size: 12px;">{{ count($run->stats['errors']) }} record error(s)</summary>
                                        <ul style="margin: 6px 0 0; padding-left: 18px; font-size: 12px; color: var(--ws-muted);">
                                            @foreach ($run->stats['errors'] as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="ws-muted" style="padding-left: 18px;">@lang('workspace::app.integrations.no-runs')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- Edit --}}
        <div class="ws-modal-backdrop" id="ws-edit-{{ $integration->id }}" hidden>
            <form class="ws-modal" method="POST" action="{{ route('admin.workspace.settings.integrations.update', $integration->id) }}" data-ws-ajax>
                @csrf
                @method('PUT')
                <div class="ws-modal-head">
                    <h2>{{ $integration->name }}</h2>
                    <button type="button" class="ws-btn is-ghost is-icon" data-ws-close>@include('workspace::partials.icon', ['name' => 'x'])</button>
                </div>
                <div class="ws-modal-body" style="display: flex; flex-direction: column; gap: 14px;">
                    <div class="ws-field">
                        <label>@lang('workspace::app.integrations.name')</label>
                        <input class="ws-input" name="name" value="{{ $integration->name }}" required maxlength="100">
                    </div>
                    @if ($provider)
                        @foreach ($provider::fields() as $field => $label)
                            <div class="ws-field">
                                <label>@lang($label)</label>
                                <input class="ws-input" type="password" name="{{ $field }}" autocomplete="off" placeholder="••••••••">
                                <small class="ws-muted">@lang('workspace::app.integrations.replace-credentials')</small>
                            </div>
                        @endforeach
                    @endif
                    <div class="ws-field">
                        <label>@lang('workspace::app.integrations.default-owner')</label>
                        <select class="ws-select" name="user_id">
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected($user->id === $integration->user_id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                        <small class="ws-muted">@lang('workspace::app.integrations.default-owner-help')</small>
                    </div>
                    <label style="display: flex; gap: 8px; align-items: center;">
                        <input type="hidden" name="auto_sync" value="0">
                        <input type="checkbox" class="ws-checkbox" name="auto_sync" value="1" @checked($integration->auto_sync)>
                        @lang('workspace::app.integrations.auto-sync') <span class="ws-muted">(@lang('workspace::app.integrations.auto-sync-help', ['minutes' => config('workspace.sync.interval')]))</span>
                    </label>
                </div>
                <div class="ws-modal-foot">
                    <button type="button" class="ws-btn" data-ws-close>@lang('workspace::app.common.cancel')</button>
                    <button type="submit" class="ws-btn is-primary">@lang('workspace::app.common.save')</button>
                </div>
            </form>
        </div>
    @empty
        <section class="ws-section">
            <div class="ws-empty" style="padding: 48px 20px;">
                <div class="ws-empty-icon">@include('workspace::partials.icon', ['name' => 'plug', 'size' => 24])</div>
                <p>@lang('workspace::app.integrations.empty')</p>
                <button type="button" class="ws-btn is-primary" data-ws-open="ws-connect">@lang('workspace::app.integrations.connect')</button>
            </div>
        </section>
    @endforelse

    <p class="ws-help">@include('workspace::partials.icon', ['name' => 'file', 'size' => 13]) @lang('workspace::app.integrations.help.csv')</p>

    {{-- Connect --}}
    <div class="ws-modal-backdrop" id="ws-connect" hidden>
        <div class="ws-modal" style="width: min(600px, 100%);" data-ws-provider-tabs>
            <div class="ws-modal-head">
                <h2>@lang('workspace::app.integrations.connect')</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close>@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-provider-tabs">
                    @foreach ($providers as $key => $class)
                        <button type="button" class="ws-provider-tab {{ $loop->first ? 'is-active' : '' }}" data-ws-provider-tab="{{ $key }}">
                            <span class="ws-provider-logo is-{{ $key }}">{{ $initials[$key] ?? '?' }}</span> {{ $class::label() }}
                        </button>
                    @endforeach
                </div>

                @foreach ($providers as $key => $class)
                    <form method="POST" action="{{ route('admin.workspace.settings.integrations.store') }}" data-ws-ajax data-ws-provider-form="{{ $key }}" @if (! $loop->first) hidden @endif style="display: flex; flex-direction: column; gap: 14px;">
                        @csrf
                        <input type="hidden" name="provider" value="{{ $key }}">
                        <p class="ws-help">@lang('workspace::app.integrations.help.'.$key)</p>
                        @foreach ($class::fields() as $field => $label)
                            <div class="ws-field">
                                <label>@lang($label)</label>
                                <input class="ws-input" type="password" name="{{ $field }}" autocomplete="off" required>
                            </div>
                        @endforeach
                        <div class="ws-field-row">
                            <div class="ws-field">
                                <label>@lang('workspace::app.integrations.name')</label>
                                <input class="ws-input" name="name" maxlength="100" placeholder="@lang('workspace::app.integrations.name-placeholder')">
                            </div>
                            <div class="ws-field">
                                <label>@lang('workspace::app.integrations.default-owner')</label>
                                <select class="ws-select" name="user_id">
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}" @selected($user->id === auth()->guard('user')->id())>{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <small class="ws-muted" style="margin-top: -8px;">@lang('workspace::app.integrations.default-owner-help')</small>
                        <label style="display: flex; gap: 8px; align-items: center;">
                            <input type="hidden" name="auto_sync" value="0">
                            <input type="checkbox" class="ws-checkbox" name="auto_sync" value="1" checked>
                            @lang('workspace::app.integrations.auto-sync') <span class="ws-muted">(@lang('workspace::app.integrations.auto-sync-help', ['minutes' => config('workspace.sync.interval')]))</span>
                        </label>
                        <div class="ws-modal-foot" style="margin: 4px -20px -18px;">
                            <button type="button" class="ws-btn" data-ws-close>@lang('workspace::app.common.cancel')</button>
                            <button type="submit" class="ws-btn is-primary">@include('workspace::partials.icon', ['name' => 'plug', 'size' => 14]) @lang('workspace::app.integrations.connect-submit')</button>
                        </div>
                    </form>
                @endforeach
            </div>
        </div>
    </div>
@endsection
