@extends('workspace::settings._layout')

@section('title', trans('workspace::app.settings.general.title'))

@section('settings')
    <header>
        <div>
            <h1>@lang('workspace::app.settings.general.title')</h1>
        </div>
    </header>

    <section class="ws-section">
        <header><h2>@lang('workspace::app.setup.title')</h2></header>
        <div class="ws-section-body">
            <p class="ws-muted">@lang('workspace::app.setup.intro')</p>
            <div class="ws-check-row">
                @include('workspace::partials.icon', ['name' => 'plug'])
                <div style="flex: 1">
                    <strong>@lang('workspace::app.setup.crm')</strong>
                    <p class="ws-muted">@lang('workspace::app.setup.crm-help')</p>
                    <span class="ws-badge {{ $failedIntegrations ? 'is-failed' : ($integrationCount ? 'is-ok' : '') }}">
                        {{ $failedIntegrations ? trans('workspace::app.setup.failed', ['count' => $failedIntegrations]) : trans('workspace::app.setup.connected', ['count' => $integrationCount]) }}
                    </span>
                </div>
                <a class="ws-btn" href="{{ route('admin.workspace.settings.integrations.index') }}">@lang('workspace::app.setup.open')</a>
            </div>
            @if (bouncer()->hasPermission('workspace.team'))
                <div class="ws-check-row">
                    @include('workspace::partials.icon', ['name' => 'users'])
                    <div style="flex: 1"><strong>@lang('workspace::app.setup.team')</strong><p class="ws-muted">@lang('workspace::app.setup.team-help')</p></div>
                    <a class="ws-btn" href="{{ route('admin.workspace.settings.team.index') }}">@lang('workspace::app.setup.open')</a>
                </div>
            @endif
        </div>
    </section>

    <section class="ws-section">
        <header>
            @include('workspace::partials.icon', ['name' => 'mail'])
            <h2>@lang('workspace::app.settings.general.email')</h2>
            <span class="ws-spacer"></span>
            <span class="ws-badge {{ $mailEnabled ? 'is-ok' : 'is-failed' }}">{{ $mailEnabled ? trans('workspace::app.common.configured') : trans('workspace::app.common.not-configured') }}</span>
        </header>
        <div class="ws-section-body">
            <div class="ws-status-line">
                <div>
                    @if ($resendEnabled)
                        <strong>@lang('workspace::app.settings.general.email-resend')</strong>
                    @elseif ($mailEnabled)
                        <strong>@lang('workspace::app.settings.general.email-other', ['mailer' => $mailer])</strong>
                    @else
                        <strong>@lang('workspace::app.settings.general.email-missing')</strong>
                    @endif
                    @unless (str_contains((string) $fromAddress, 'krayincrm.com') || str_contains((string) $fromAddress, 'example.com'))
                        <p>@lang('workspace::app.settings.general.from'): {{ $fromName }} &lt;{{ $fromAddress }}&gt;</p>
                    @endunless
                </div>
            </div>
            @if (! $mailEnabled)
                <p class="ws-help">@lang('workspace::app.setup.email-help')</p>
            @endif
            <div style="margin-top: 14px;">
                <button type="button" class="ws-btn" data-ws-post="{{ route('admin.workspace.settings.test_email') }}" data-ws-reload="0" @disabled(! $mailEnabled)>@include('workspace::partials.icon', ['name' => 'send', 'size' => 14]) @lang('workspace::app.settings.general.test')</button>
            </div>
        </div>
    </section>

    <section class="ws-section">
        <header>
            @include('workspace::partials.icon', ['name' => 'sparkles'])
            <h2>@lang('workspace::app.settings.general.ai')</h2>
            <span class="ws-spacer"></span>
            <span class="ws-badge {{ $aiEnabled ? 'is-ok' : 'is-failed' }}">{{ $aiEnabled ? trans('workspace::app.common.configured') : trans('workspace::app.common.not-configured') }}</span>
        </header>
        <div class="ws-section-body">
            {{ $aiEnabled ? trans('workspace::app.settings.general.ai-on', ['model' => $aiModel]) : trans('workspace::app.setup.ai-help') }}
        </div>
    </section>

    @if (app(\Webkul\Workspace\Tenancy\Tenancy::class)->isMain())
    <section class="ws-section">
        <header>
            @include('workspace::partials.icon', ['name' => 'refresh'])
            <h2>@lang('workspace::app.settings.general.background')</h2>
        </header>
        <div class="ws-section-body">@lang('workspace::app.settings.general.background-text', ['queue' => $queue])</div>
    </section>
    @endif
@endsection
