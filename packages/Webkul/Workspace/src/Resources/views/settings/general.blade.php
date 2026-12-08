@extends('workspace::settings._layout')

@section('title', trans('workspace::app.settings.general.title'))

@section('settings')
    <header>
        <div>
            <h1>@lang('workspace::app.settings.general.title')</h1>
        </div>
    </header>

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
                    <p>@lang('workspace::app.settings.general.from'): {{ $fromName }} &lt;{{ $fromAddress }}&gt;</p>
                </div>
            </div>
            <div style="margin-top: 14px;">
                <button type="button" class="ws-btn" data-ws-post="{{ route('admin.workspace.settings.test_email') }}" data-ws-reload="0">@include('workspace::partials.icon', ['name' => 'send', 'size' => 14]) @lang('workspace::app.settings.general.test')</button>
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
            {{ $aiEnabled ? trans('workspace::app.settings.general.ai-on', ['model' => $aiModel]) : trans('workspace::app.settings.general.ai-off') }}
        </div>
    </section>

    <section class="ws-section">
        <header>
            @include('workspace::partials.icon', ['name' => 'refresh'])
            <h2>@lang('workspace::app.settings.general.background')</h2>
        </header>
        <div class="ws-section-body">@lang('workspace::app.settings.general.background-text', ['queue' => $queue])</div>
    </section>
@endsection
