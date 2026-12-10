@extends('workspace::settings._layout')

@section('title', trans('workspace::app.settings.notifications.title'))

@section('settings')
    <header>
        <div>
            <h1>@lang('workspace::app.settings.notifications.title')</h1>
            <p>@lang('workspace::app.settings.notifications.intro', ['email' => auth()->guard('user')->user()->email])</p>
        </div>
        <div class="ws-page-actions">
            <button type="button" class="ws-btn" data-ws-desktop-alerts>@include('workspace::partials.icon', ['name' => 'bell', 'size' => 14]) @lang('workspace::app.notifications.enable-desktop')</button>
        </div>
    </header>

    <form method="POST" action="{{ route('admin.workspace.settings.notifications.update') }}">
        @csrf
        @method('PUT')

        <section class="ws-section">
            <header><h2>@lang('workspace::app.settings.notifications.in-app')</h2></header>
            <div class="ws-section-body">
                @foreach ($types as $type)
                    <div class="ws-check-row">
                        <input type="hidden" name="types[{{ $type }}]" value="0">
                        <input type="checkbox" class="ws-checkbox" id="type-{{ $type }}" name="types[{{ $type }}]" value="1" @checked(! in_array($type, $muted)) style="margin-top: 2px;">
                        <label for="type-{{ $type }}">@lang('workspace::app.notifications.types.'.$type.'.label')</label>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="ws-section">
            <header><h2>@lang('workspace::app.leads.view.composer.email')</h2></header>
            <p class="ws-help" style="margin:16px 18px">@lang('workspace::app.settings.notifications.email-policy')</p>
            <div class="ws-section-body">
                <div class="ws-check-row">
                    <input type="hidden" name="email_enabled" value="0">
                    <input type="checkbox" class="ws-checkbox" id="email-enabled" name="email_enabled" value="1" @checked($emailEnabled) style="margin-top: 2px;">
                    <label for="email-enabled">
                        @lang('workspace::app.settings.notifications.email')
                        @unless ($mailAvailable)
                            <small>@lang('workspace::app.settings.notifications.email-off')</small>
                        @endunless
                    </label>
                </div>
            </div>
        </section>

        <button type="submit" class="ws-btn is-primary">@lang('workspace::app.common.save')</button>
    </form>
@endsection
