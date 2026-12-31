<?php

use App\Exceptions\TenantInactiveException;
use App\Exceptions\TenantNotFoundException;
use App\Tenancy\TenantContext;
use Illuminate\Auth\AuthenticationException;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureTenantActive;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__ . '/../routes/web.php',
            __DIR__ . '/../routes/platform.php',
        ],
        commands: __DIR__ . '/../routes/console.php',
        channels: __DIR__ . '/../routes/channels.php',
        health: '/up',
        then: function () {
            // The read-only API for other software: stateless, no session or cookies (routes/api.php).
            \Illuminate\Support\Facades\Route::prefix('api/v1')
                ->middleware([\App\Http\Middleware\Api\ApiRequest::class, \Illuminate\Routing\Middleware\SubstituteBindings::class])
                ->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'resolve.tenant'  => ResolveTenant::class,
            'tenant.active'   => EnsureTenantActive::class,
            'permission'      => CheckPermission::class,
            'api.auth'        => \App\Http\Middleware\Api\ApiAuth::class,
        ]);

        // Ensure tenant resolution runs before auth guards check the user.
        // Without this, Laravel's middleware priority sorts Authenticate ahead
        // of custom middleware, leaving TenantContext empty when the guard fires.
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\EnsureTenantActive::class,
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);

        // Where to send guests who hit a protected page. Without this Laravel looks for a
        // route named "login", which does not exist (ours are tenant.login / platform.login),
        // and the lookup itself throws a 500 before the friendly handler below can run.
        $middleware->redirectGuestsTo(fn (Request $request) => \App\Http\GuestRedirect::loginUrl($request));

        // Security headers on every response
        $middleware->append(SecurityHeaders::class);

        // Encrypt session cookies
        $middleware->encryptCookies();

        // Signed machine-to-machine feeds (labs, imaging, SMTP2GO) check their own HMAC signatures.
        // The website's free-trial and demo forms post here from ttmed.app, a static site with
        // no session. They are protected by reCAPTCHA, a hidden trap field and rate limits instead.
        $middleware->validateCsrfTokens(except: ['signup', 'api/lab/*', 'api/imaging/*', 'api/smtp2go/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // When a tenant session expires on a full-page request, redirect to the
        // correct login page instead of letting Laravel fall through to a 500.
        // Livewire XHR requests get a 401 JSON response so the front-end can
        // redirect the user cleanly via the session-warning modal.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson() || $request->header('X-Livewire')) {
                return response()->json(['message' => 'Session expired.', 'redirect' => null], 401);
            }

            // Not logged in (or session expired) on a full page: send to the right login page,
            // remember the page they wanted, and explain why.
            return redirect()->guest(\App\Http\GuestRedirect::loginUrl($request))
                ->with('error', \App\Http\GuestRedirect::message($request));
        });

        $exceptions->render(function (TenantNotFoundException $e, Request $request) {
            return response()->view('errors.tenant-not-found', [], 404);
        });

        $exceptions->render(function (TenantInactiveException $e, Request $request) {
            return response()->view('errors.tenant-inactive', ['tenant' => $e->tenant], 403);
        });

        \Sentry\Laravel\Integration::handles($exceptions);
    })->create();
