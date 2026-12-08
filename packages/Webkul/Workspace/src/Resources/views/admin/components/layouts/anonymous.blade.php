<!DOCTYPE html>

<html
    lang="{{ app()->getLocale() }}"
    dir="{{ in_array(app()->getLocale(), ['fa', 'ar']) ? 'rtl' : 'ltr' }}"
>

<head>
    <title>{{ $title ?? '' }} · {{ config('app.name') }}</title>
    <meta name="theme-color" content="#151a24">

    <meta charset="UTF-8">

    <meta
        http-equiv="X-UA-Compatible"
        content="IE=edge"
    >
    <meta
        http-equiv="content-language"
        content="{{ app()->getLocale() }}"
    >

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >
    <meta
        name="base-url"
        content="{{ url()->to('/') }}"
    >
    <meta
        name="currency-code"
        {{-- content="{{ core()->getCurrentCurrencyCode() }}" --}}
    >

    @stack('meta')

    {{
        vite()->set(['src/Resources/assets/css/app.css', 'src/Resources/assets/js/app.js'])
    }}

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    />

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&display=swap"
        rel="stylesheet"
    />

    <link rel="icon" type="image/svg+xml" href="{{ asset('branding/blacksync-icon.svg') }}">

    @php
        $brandColor = '#d2522b';
    @endphp

    @stack('styles')

    <style>
        body { margin: 0; background: #f5f6f8; }
        .bs-auth-shell { min-height: 100svh; padding: 36px 20px; gap: 30px; }
        .bs-auth-shell > div:first-child { width: min(420px, 100%); gap: 28px; }
        .bs-auth-logo { display: block; width: 238px; max-width: 100%; height: auto; }
        .bs-auth-shell .box-shadow { width: 100%; min-width: 0; border: 1px solid #e4e7ec; border-radius: 16px; box-shadow: 0 12px 36px rgba(16,24,40,.06); }
        .bs-auth-shell input:not([type=hidden]) { width: 100%; min-height: 46px; }
        .bs-auth-shell .primary-button { min-height: 44px; background: #d2522b; border-color: #d2522b; }
        .bs-auth-shell .primary-button:hover { background: #b84320; }
        .bs-auth-footer { color: #667085; font-size: 12px; text-align: center; }
        .bs-auth-footer span { margin: 0 6px; }
        :root {
            --brand-color: {{ $brandColor }};
        }

        {!! core()->getConfigData('general.content.custom_scripts.custom_css') !!}
    </style>

    {!! view_render_event('admin.layout.head') !!}
</head>

<body>
    {!! view_render_event('admin.layout.body.before') !!}

    <div id="app">
        <!-- Flash Message Blade Component -->
        <x-admin::flash-group />

        {!! view_render_event('admin.layout.content.before') !!}

        <!-- Page Content Blade Component -->
        {{ $slot }}

        {!! view_render_event('admin.layout.content.after') !!}
    </div>

    {!! view_render_event('admin.layout.body.after') !!}

    @stack('scripts')

    {!! view_render_event('admin.layout.vue-app-mount.before') !!}

    <script>
        /**
         * Load event, the purpose of using the event is to mount the application
         * after all of our `Vue` components which is present in blade file have
         * been registered in the app. No matter what `app.mount()` should be
         * called in the last.
         */
        window.addEventListener("load", function(event) {
            app.mount("#app");
        });
    </script>

    {!! view_render_event('admin.layout.vue-app-mount.after') !!}

    <script type="text/javascript">
        {!! core()->getConfigData('general.content.custom_scripts.custom_javascript') !!}
    </script>
</body>

</html>
