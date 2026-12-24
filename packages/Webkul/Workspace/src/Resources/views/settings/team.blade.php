@extends('workspace::settings._layout')

@php
    $presenter = \Webkul\Workspace\Services\Presenter::class;
    $me = auth()->guard('user')->user();
    $scopes = trans('workspace::app.team.scopes');
    $defaultInviteRole = $roles->firstWhere('name', 'Sales Rep') ?? $roles->first();
@endphp

@section('title', trans('workspace::app.team.title'))

@section('settings')
    <header>
        <div>
            <h1>@lang('workspace::app.team.title')</h1>
            <p>@lang('workspace::app.team.intro')</p>
        </div>
        <div class="ws-page-actions">
            @if(bouncer()->hasPermission('settings.user.roles'))<a class="ws-btn" href="{{ route('admin.settings.roles.index') }}">Manage roles</a>@endif
            <button type="button" class="ws-btn is-primary" data-ws-open="ws-invite">@include('workspace::partials.icon', ['name' => 'send', 'size' => 14]) @lang('workspace::app.team.invite')</button>
        </div>
    </header>

    @if (! \Webkul\Workspace\Notifications\Notifier::mailEnabled())
        <div class="ws-callout">@include('workspace::partials.icon', ['name' => 'alert', 'size' => 16]) <span>@lang('workspace::app.team.mail-off')</span></div>
    @endif

    <details class="ws-roles-help">
        <summary>What can each person see and do?</summary>
        <div class="ws-roles-grid">
            <div><strong>Role</strong><span>What they can do: an <em>Administrator</em> can do everything, including settings and billing. Other roles (for example Sales rep) are set under <a href="{{ route('admin.settings.roles.index') }}">Manage roles</a>.</span></div>
            <div><strong>Can see</strong><span><em>All records</em>: the whole workspace. <em>Their groups’ records</em>: what anyone in their group owns. <em>Only their own records</em>: just the leads, contacts and deals assigned to them.</span></div>
            <div><strong>New leads</strong><span>Website forms can hand new leads to teammates in turn. Set it under Integrations → Website forms.</span></div>
        </div>
    </details>
    <section class="ws-section">
        <header>
            <h2>@lang('workspace::app.team.members')</h2>
            <span class="ws-tab-count">{{ $users->count() }}</span>
        </header>
        <table class="ws-table">
            <thead>
                <tr>
                    <th style="padding-left: 18px;">@lang('workspace::app.common.name')</th>
                    <th>@lang('workspace::app.team.role')</th>
                    <th>@lang('workspace::app.team.scope')</th>
                    <th>@lang('workspace::app.common.status')</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    @php $editable = $user->id !== $me->id && $canManage($user); @endphp
                    <tr>
                        <td style="padding-left: 18px;">
                            <div class="ws-member">
                                <span class="ws-avatar" style="background: {{ $presenter::avatarColor($user->name) }}">{{ $presenter::initials($user->name) }}</span>
                                <div>
                                    <strong>{{ $user->name }}</strong> @if ($user->id === $me->id)<span class="ws-tag">@lang('workspace::app.team.you')</span>@endif
                                    <small>{{ $user->email }}</small>
                                    @if($setup = $businessSetups->get($user->id))<small>{{ $setup->data['business_name'] }} · {{ $setup->data['custom_industry'] ?: ((require base_path('packages/Webkul/Workspace/src/Config/onboarding.php'))[$setup->data['industry']]['name'] ?? $setup->data['industry']) }} · {{ $setup->data['team_size'] }} people</small>@endif
                                </div>
                            </div>
                        </td>
                        <td>
                            @if ($editable)
                                <select class="ws-select ws-mini-select" name="role_id" data-ws-field-url="{{ route('admin.workspace.settings.team.update', $user->id) }}" data-ws-original="{{ $user->role_id }}">
                                    @foreach ($allRoles as $role)
                                        <option value="{{ $role->id }}" @selected($role->id === $user->role_id) @disabled(! $roles->contains('id', $role->id) && $role->id !== $user->role_id)>{{ $role->name }}</option>
                                    @endforeach
                                </select>
                            @else
                                {{ $user->role?->name }}
                            @endif
                        </td>
                        <td>
                            @if ($editable)
                                <select class="ws-select ws-mini-select" name="view_permission" data-ws-field-url="{{ route('admin.workspace.settings.team.update', $user->id) }}" data-ws-original="{{ $user->view_permission }}">
                                    @foreach ($scopes as $value => $label)
                                        <option value="{{ $value }}" @selected($user->view_permission === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            @else
                                {{ $scopes[$user->view_permission] ?? $user->view_permission }}
                            @endif
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span class="ws-badge {{ $user->status ? 'is-active' : 'is-inactive' }}">{{ $user->status ? trans('workspace::app.team.active') : trans('workspace::app.team.inactive') }}</span>
                                @if ($editable)
                                    @if ($user->status)
                                        <button type="button" class="ws-btn is-ghost is-sm is-danger" data-ws-post="{{ route('admin.workspace.settings.team.update', $user->id) }}" data-ws-method="PUT" data-ws-body='{"status":0}' data-ws-confirm="@lang('workspace::app.team.deactivate-confirm')">@lang('workspace::app.team.deactivate')</button>
                                    @else
                                        <button type="button" class="ws-btn is-ghost is-sm" data-ws-post="{{ route('admin.workspace.settings.team.update', $user->id) }}" data-ws-method="PUT" data-ws-body='{"status":1}'>@lang('workspace::app.team.activate')</button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="ws-section">
        <header>
            <h2>@lang('workspace::app.team.pending')</h2>
            @if ($invitations->isNotEmpty())<span class="ws-tab-count">{{ $invitations->count() }}</span>@endif
        </header>
        @if ($invitations->isEmpty())
            <div class="ws-section-body ws-muted">@lang('workspace::app.team.no-pending')</div>
        @else
            <table class="ws-table">
                <tbody>
                    @foreach ($invitations as $invitation)
                        <tr>
                            <td style="padding-left: 18px;">
                                <strong>{{ $invitation->email }}</strong>
                                <div class="ws-muted" style="font-size: 12px;">@lang('workspace::app.team.invited-by', ['name' => $invitation->inviter?->name ?? '—']) · {{ $invitation->created_at->diffForHumans() }}</div>
                            </td>
                            <td>{{ $invitation->role?->name }} · {{ $scopes[$invitation->view_permission] ?? $invitation->view_permission }}</td>
                            <td>
                                @if ($invitation->isPending())
                                    <span class="ws-muted">@lang('workspace::app.team.expires', ['date' => $invitation->expires_at->format('M j')])</span>
                                @else
                                    <span class="ws-badge is-failed">@lang('workspace::app.team.expired')</span>
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <button type="button" class="ws-btn is-sm" data-ws-post="{{ route('admin.workspace.settings.team.resend', $invitation->id) }}">@include('workspace::partials.icon', ['name' => 'send', 'size' => 13]) @lang('workspace::app.team.resend')</button>
                                <button type="button" class="ws-btn is-sm" data-ws-post="{{ route('admin.workspace.settings.team.link', $invitation->id) }}" data-ws-copy-result>@include('workspace::partials.icon', ['name' => 'copy', 'size' => 13]) @lang('workspace::app.team.copy-link')</button>
                                <button type="button" class="ws-btn is-sm is-ghost is-danger" data-ws-post="{{ route('admin.workspace.settings.team.revoke', $invitation->id) }}" data-ws-method="DELETE">@lang('workspace::app.team.revoke')</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <div class="ws-modal-backdrop" id="ws-invite" hidden>
        <form class="ws-modal" method="POST" action="{{ route('admin.workspace.settings.team.invite') }}" data-ws-ajax>
            @csrf
            <div class="ws-modal-head">
                <h2>@lang('workspace::app.team.invite-title')</h2>
                <button type="button" class="ws-btn is-ghost is-icon" data-ws-close>@include('workspace::partials.icon', ['name' => 'x'])</button>
            </div>
            <div class="ws-modal-body">
                <div class="ws-field">
                    <label>@lang('workspace::app.team.emails')</label>
                    <textarea class="ws-textarea" name="emails" rows="3" required placeholder="@lang('workspace::app.team.emails-placeholder')" style="min-height: 72px;"></textarea>
                </div>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label>@lang('workspace::app.team.role')</label>
                        <select class="ws-select" name="role_id" required data-ws-invite-role>
                            @foreach ($roles as $role)
                                <option value="{{ $role->id }}" data-description="{{ $role->description }}" @selected($defaultInviteRole?->id === $role->id)>{{ $role->name }}</option>
                            @endforeach
                        </select>
                        <small class="ws-help" data-ws-role-description>{{ $defaultInviteRole?->description }}</small>
                    </div>
                    <div class="ws-field">
                        <label>@lang('workspace::app.team.scope')</label>
                        <select class="ws-select" name="view_permission">
                            @foreach ($inviteScopes as $value => $label)
                                <option value="{{ $value }}" @selected($value === 'individual')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            <div class="ws-modal-foot">
                <button type="button" class="ws-btn" data-ws-close>@lang('workspace::app.common.cancel')</button>
                <button type="submit" class="ws-btn is-primary">@include('workspace::partials.icon', ['name' => 'send', 'size' => 14]) @lang('workspace::app.team.send-invites')</button>
            </div>
        </form>
    </div>
@endsection
