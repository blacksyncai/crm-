<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Webkul\Installer\Http\Middleware\CanInstall;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(CanInstall::class);

        /**
         * Behind a hosting proxy (Railway, Render, a load balancer) requests arrive over plain HTTP,
         * so generated links would point at http:// and break on an HTTPS site. TRUSTED_PROXIES
         * lists the proxies whose forwarded headers are honoured; it is unset by default.
         */
        if ($trustedProxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $trustedProxies === '*' ? '*' : explode(',', $trustedProxies));
        }

        $middleware->encryptCookies(except: [
            'dark_mode',
            'sidebar_collapsed',
        ]);

        /**
         * The admin path is configurable, so these exemptions have to follow it. Hard
         * coding "admin/" left the inbound parse webhook and the web form endpoint
         * behind CSRF on any installation that sets APP_ADMIN_PATH, where they answer
         * 419 instead of working.
         */
        $adminPath = trim(env('APP_ADMIN_PATH', 'admin'), '/');

        $middleware->validateCsrfTokens(except: [
            $adminPath.'/mail/inbound-parse',
            $adminPath.'/web-forms/forms/*',
        ]);

        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
