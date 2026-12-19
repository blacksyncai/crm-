<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BlackSync CRM: the CRM that calls, follows up and closes</title>
    <meta name="description" content="BlackSync is the sales CRM with a built-in phone, two-way email, a follow-up inbox, task leaderboards and AI agents that work your pipeline.">
    <meta property="og:title" content="BlackSync CRM">
    <meta property="og:description" content="The CRM that calls, follows up and closes.">
    <meta property="og:image" content="{{ asset('landing/screens/inbox.webp') }}">
    <meta name="theme-color" content="#d2522b">
    <link rel="icon" href="{{ asset('branding/blacksync-icon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Urbanist:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="preload" as="image" href="{{ asset('landing/screens/inbox.webp') }}">
    @vite('resources/js/landing/main.jsx')
</head>
<body>
    <div id="bs-landing">
        {{-- Shown until React mounts, and to crawlers. --}}
        <noscript>
            <h1>BlackSync CRM</h1>
            <p>The CRM that calls, follows up and closes.</p>
            <a href="{{ $config['signUpUrl'] }}">Start free trial</a> · <a href="{{ $config['signInUrl'] }}">Sign in</a>
        </noscript>
    </div>
    <script type="application/json" id="bs-landing-config">@json($config)</script>
</body>
</html>
