<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Direct box labels from phones (FieldDirectController): no session, CSRF or page rules, so outside web/api.
        then: function () {
            \Illuminate\Support\Facades\Route::prefix('field-direct')->middleware('throttle:60,1')->group(function () {
                $c = \App\Http\Controllers\FieldDirectController::class;
                \Illuminate\Support\Facades\Route::get('/ping', [$c, 'ping']);
                \Illuminate\Support\Facades\Route::post('/submissions', [$c, 'submit']);
                \Illuminate\Support\Facades\Route::options('/{any}', [$c, 'preflight'])->where('any', 'ping|submissions');
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust X-Forwarded-For/Port/Proto (needed for correct client IP and
        // https:// scheme detection behind the reverse proxy) but NOT
        // X-Forwarded-Host: the upstream proxy doesn't reliably send that
        // header, and when it's present-but-empty Symfony trusts it as an
        // empty string, which makes every url()/asset() call resolve to a
        // hostless "https:/path" (no double slash, no host) — the actual
        // Host header nginx passes through from the real request is already
        // correct and doesn't need overriding here.
        $middleware->trustProxies(
            at: array_filter(array_map('trim', explode(',', (string) env(
                'TRUSTED_PROXIES',
                '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'
            )))),
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->api(prepend: [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);
        // Sessions die when the account's password changes (reset, admin reset,
        // self-service change) instead of surviving it — Sanctum's own
        // AuthenticateSession (config/sanctum.php) does that for stateful requests.
        // Laravel's AuthenticateSession must not be added here: under auth:sanctum
        // the default guard is the token RequestGuard, which has no viaRemember(),
        // so every authenticated call 500s.
        $middleware->api(append: [
            \App\Http\Middleware\NormalizeApiErrorResponse::class,
            \App\Http\Middleware\RedactPricing::class,
        ]);

        // Menus and typed addresses follow the same page rules (config/pages.php).
        $middleware->web(append: [\App\Http\Middleware\EnforcePageAccess::class]);

        // Public, pre-authentication endpoints: the caller has no session or
        // XSRF cookie yet, so Sanctum's stateful CSRF check only ever 419s them.
        // Throttling (see routes/api.php) is the real protection here.
        $middleware->validateCsrfTokens(except: [
            'api/password/forgot',
            'api/password/reset',
            'api/password/verify-token',
        ]);
        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'password.current' => \App\Http\Middleware\EnsurePasswordIsCurrent::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Prune expired Sanctum tokens daily at 2 AM
        $schedule->command('sanctum:prune-expired --hours=24')->daily()->at('02:00');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
