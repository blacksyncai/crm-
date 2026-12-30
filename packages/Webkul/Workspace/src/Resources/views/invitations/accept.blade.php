<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/svg+xml" href="{{ asset('branding/blacksync-icon.svg') }}">
    <title>@lang('workspace::app.team.join.title', ['app' => config('app.name')])</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @include('workspace::partials.styles')
    <style>
    .ws-google-btn{width:100%;justify-content:center;gap:10px;margin:18px 0 0;background:#fff;color:#1f2937;border:1px solid var(--ws-border);font-weight:600;min-height:44px}
    .ws-google-btn:hover{background:#f9fafb}
    .ws-or{display:flex;align-items:center;gap:12px;margin:22px 0 6px;color:var(--ws-muted);font-size:12.5px}
    .ws-or::before,.ws-or::after{content:"";flex:1;height:1px;background:var(--ws-border)}
    .ws-auth-card form .ws-btn.is-primary{width:100%;justify-content:center}
    </style>
</head>
<body class="ws">
    <div class="ws-auth">
        <div class="ws-auth-card">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 18px; color: var(--ws-muted); font-weight: 600;">
                <img src="{{ asset('branding/blacksync-icon.svg') }}" width="28" height="28" alt="BlackSync"> {{ config('app.name') }}
            </div>

            @if ($valid)
                <h1>@lang('workspace::app.team.join.title', ['app' => config('app.name')])</h1>
                <p>@lang('workspace::app.team.join.intro', ['name' => $invitation->inviter?->name ?? config('app.name'), 'role' => $invitation->role?->name])</p>

                @if(app(\Webkul\Workspace\Services\ClerkAuth::class)->configured())
                    <a class="ws-btn ws-google-btn" href="{{ route('admin.workspace.clerk.login', ['signup' => 1]) }}">
                        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.3-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.3-.4-3.5z"/></svg>
                        Continue with Google
                    </a>
                    <p style="text-align:center;margin:8px 0 0;font-size:13px;color:var(--ws-muted)">Use the Google account for {{ $invitation->email }}.</p>
                    <div class="ws-or"><span>or set a password</span></div>
                @endif

                <form method="POST" action="{{ route('admin.workspace.join.accept', ['token' => $token] + app(\Webkul\Workspace\Tenancy\Tenancy::class)->query()) }}">
                    @csrf
                    <div class="ws-field">
                        <label>@lang('workspace::app.team.join.email')</label>
                        <input class="ws-input" value="{{ $invitation->email }}" disabled>
                    </div>
                    <div class="ws-field">
                        <label for="name">@lang('workspace::app.team.join.name')</label>
                        <input class="ws-input" id="name" name="name" value="{{ old('name', $invitation->name) }}" required maxlength="100" @unless(app(\Webkul\Workspace\Services\ClerkAuth::class)->configured()) autofocus @endunless autocomplete="name">
                        @error('name')<div class="ws-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="ws-field">
                        <label for="password">@lang('workspace::app.team.join.password')</label>
                        <input class="ws-input" id="password" type="password" name="password" required minlength="8" autocomplete="new-password">
                        @error('password')<div class="ws-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="ws-field">
                        <label for="password_confirmation">@lang('workspace::app.team.join.password-confirm')</label>
                        <input class="ws-input" id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
                    </div>
                    <button type="submit" class="ws-btn is-primary">@lang('workspace::app.team.join.submit')</button>
                </form>
            @else
                <h1>@lang('workspace::app.team.join.title', ['app' => config('app.name')])</h1>
                <p>@lang('workspace::app.team.join.invalid')</p>
                <a class="ws-btn is-primary" href="{{ route('admin.session.create') }}" style="width: 100%;">@lang('workspace::app.team.join.sign-in')</a>
            @endif
        </div>
    </div>
</body>
</html>
