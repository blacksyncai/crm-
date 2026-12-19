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
</head>
<body class="ws">
    <div class="ws-auth">
        <div class="ws-auth-card">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 18px; color: var(--ws-muted); font-weight: 600;">
                <img src="{{ asset('branding/blacksync-icon.svg') }}" width="28" height="28" alt="BlackSync"> {{ config('app.name') }}
            </div>

            @if ($valid)
                @if(app(\Webkul\Workspace\Services\ClerkAuth::class)->configured())
                    <p class="ws-muted">Join with the invited email address: <strong>{{ $invitation->email }}</strong>. Your assigned role will be applied after you verify it.</p>
                    <a class="ws-btn is-primary" href="{{ route('admin.workspace.clerk.login',['signup'=>1]) }}" style="width:100%;justify-content:center;margin:16px 0">Accept with Clerk</a>
                    <p class="ws-help">You can also use the existing account setup below during migration.</p>
                @endif

                <h1>@lang('workspace::app.team.join.title', ['app' => config('app.name')])</h1>
                <p>@lang('workspace::app.team.join.intro', ['name' => $invitation->inviter?->name ?? config('app.name'), 'role' => $invitation->role?->name])</p>

                <form method="POST" action="{{ route('admin.workspace.join.accept', ['token' => $token] + app(\Webkul\Workspace\Tenancy\Tenancy::class)->query()) }}">
                    @csrf
                    <div class="ws-field">
                        <label>@lang('workspace::app.team.join.email')</label>
                        <input class="ws-input" value="{{ $invitation->email }}" disabled>
                    </div>
                    <div class="ws-field">
                        <label for="name">@lang('workspace::app.team.join.name')</label>
                        <input class="ws-input" id="name" name="name" value="{{ old('name', $invitation->name) }}" required maxlength="100" autofocus autocomplete="name">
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
