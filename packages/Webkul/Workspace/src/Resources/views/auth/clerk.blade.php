@php
    $mode = $logout ? 'logout' : ($mode ?? 'login');
    [$heading, $sub] = match ($mode) {
        'signup' => ['Create your account', 'Your sales workspace is ready in under a minute.'],
        'account' => ['Your account', 'Sign-in methods, email and security.'],
        'logout' => ['Signing out', 'See you soon.'],
        default => ['Welcome back', 'Sign in to your BlackSync workspace.'],
    };
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#efefed">
<title>{{ $heading }} · BlackSync</title>
<link rel="icon" href="{{ asset('branding/blacksync-icon.svg') }}">
<link rel="preconnect" href="{{ $issuer }}" crossorigin>
@vite(['resources/js/clerk-auth.ts'], 'build')
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100dvh;background:radial-gradient(1200px 600px at 15% -10%,#dfe6e2,transparent 60%),radial-gradient(900px 500px at 110% 110%,#e8e4dc,transparent 60%),#efefed;color:#14202a;font:15px/1.5 ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;-webkit-font-smoothing:antialiased}
.bs-auth{min-height:100dvh;display:flex;flex-direction:column;align-items:center;padding:clamp(28px,8vh,80px) 16px 32px}
.bs-auth-logo{height:34px;margin-bottom:28px}
.bs-auth h1{margin:0;font-size:26px;font-weight:650;letter-spacing:-.02em;text-align:center}
.bs-auth-sub{margin:6px 0 22px;color:#5b6670;text-align:center}
.bs-auth-stage{width:100%;max-width:400px;min-height:430px;position:relative}
#clerk-root:empty+.bs-auth-skeleton{display:flex}
.bs-auth-skeleton{display:none;flex-direction:column;gap:14px;padding:28px 32px;border-radius:24px;background:#fff;box-shadow:0 24px 48px -24px #14202a33,0 0 0 1px #14202a0d}
.bs-auth-skeleton i{display:block;height:40px;border-radius:999px;background:linear-gradient(90deg,#eef0ee 0%,#f7f8f7 50%,#eef0ee 100%);background-size:200% 100%;animation:bs-shimmer 1.3s infinite linear}
.bs-auth-skeleton i.is-short{width:40%;height:14px;margin:6px auto 0}.bs-auth-skeleton i.is-line{height:14px;width:70%;margin:0 auto 8px}
@keyframes bs-shimmer{to{background-position:-200% 0}}
.bs-auth-progress{display:none;flex-direction:column;align-items:center;gap:18px;padding:40px 24px;border-radius:24px;background:#fff;box-shadow:0 24px 48px -24px #14202a33,0 0 0 1px #14202a0d}
.bs-auth.is-connecting .bs-auth-progress{display:flex}.bs-auth.is-connecting #clerk-root,.bs-auth.is-connecting .bs-auth-skeleton{display:none!important}
.bs-auth-spinner{width:38px;height:38px;border-radius:50%;border:3px solid #e6e9e7;border-top-color:#14202a;animation:bs-spin .8s linear infinite}
@keyframes bs-spin{to{transform:rotate(360deg)}}
.bs-auth-steps{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;font-size:14px;color:#5b6670}
.bs-auth-steps li::before{content:"";display:inline-block;width:8px;height:8px;border-radius:50%;background:#d5dad7;margin-right:10px;vertical-align:middle}
.bs-auth-steps li.is-done{color:#14202a}.bs-auth-steps li.is-done::before{background:#1f9d63}.bs-auth-steps li.is-active::before{background:#14202a;animation:bs-pulse 1s infinite}
@keyframes bs-pulse{50%{opacity:.3}}
#clerk-status{min-height:22px;margin:14px 0 0;color:#5b6670;text-align:center;font-size:14px}
.bs-auth-error{max-width:400px;margin:14px auto 0;padding:12px 14px;border-radius:14px;background:#fdeeee;color:#8f1f1f;line-height:1.5;text-align:center}
.bs-auth button.bs-auth-link,.bs-auth a{font:inherit;color:#14202a}
.bs-auth button.bs-auth-link{margin-top:12px;border:1px solid #cfd5d2;border-radius:999px;background:#fff;padding:9px 18px;cursor:pointer}
.bs-auth-foot{margin-top:auto;padding-top:28px;color:#6b757e;font-size:13px;text-align:center;max-width:420px}
.bs-auth-foot a{color:#3c4750}
@media (prefers-reduced-motion:reduce){.bs-auth-skeleton i,.bs-auth-spinner,.bs-auth-steps li.is-active::before{animation:none}}
</style>
</head>
<body>
<main class="bs-auth" id="bs-auth">
    <img class="bs-auth-logo" src="{{ asset('branding/blacksync-logo.svg') }}" alt="BlackSync">
    <h1 id="bs-auth-heading">{{ $heading }}</h1>
    <p class="bs-auth-sub" id="bs-auth-sub">{{ $sub }}</p>
    <div class="bs-auth-stage">
        <div id="clerk-root"></div>
        <div class="bs-auth-skeleton" aria-hidden="true"><i class="is-line"></i><i></i><i class="is-short"></i><i></i><i></i></div>
        <div class="bs-auth-progress" role="status" aria-live="polite">
            <div class="bs-auth-spinner" aria-hidden="true"></div>
            <ol class="bs-auth-steps">
                <li class="is-done" data-step="verified">Signed in securely</li>
                <li class="is-active" data-step="account">Finding your workspace</li>
                <li data-step="open">Opening your dashboard</li>
            </ol>
        </div>
    </div>
    <p id="clerk-status" role="status">{{ $logout ? 'Signing out…' : '' }}</p>
    <p id="clerk-error" class="bs-auth-error" role="alert" hidden></p>
    <button id="clerk-switch" class="bs-auth-link" type="button" hidden>Use a different account</button>
    <p class="bs-auth-foot">
        @if ($mode === 'login')Used BlackSync before? Sign in with the same email and everything stays as it was.<br>@endif
        @if ($mode !== 'logout')<a href="{{ route('admin.session.create') }}">Sign in with a password instead</a>@endif
    </p>
</main>
<script type="application/json" id="clerk-config">{!! json_encode(['publishableKey' => $publishableKey, 'issuer' => $issuer, 'exchangeUrl' => route('admin.workspace.clerk.exchange'), 'loginUrl' => route('admin.session.create'), 'clerkUrl' => route('admin.workspace.clerk.login'), 'mode' => $mode], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</body>
</html>
