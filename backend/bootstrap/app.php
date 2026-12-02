<?php

use App\Http\AttachCorsHeadersToErrors;
use App\Http\Middleware\EnsureUserHasDriverProfile;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsDriver;
use App\Http\Middleware\SetLocale;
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
    )
    // Echo auth endpoint for the mobile app: POST /api/v1/broadcasting/auth
    // with the Sanctum bearer token.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api/v1', 'middleware' => ['auth:sanctum', 'active']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'admin' => EnsureUserIsAdmin::class,
            'driver' => EnsureUserIsDriver::class,
            'has-driver-profile' => EnsureUserHasDriverProfile::class,
        ]);

        // API-only app: no named "login" route exists. The framework default
        // (fn () => route('login')) eagerly throws during exception construction
        // whenever a guest omits Accept: application/json, turning 401 into 500.
        // Returning null defers entirely to shouldRenderJsonWhen below.
        $middleware->redirectGuestsTo(fn (): ?string => null);

        // US-1003 — every API response is localized (fr default, ar, en).
        $middleware->appendToGroup('api', SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Exception responses bypass CORS middleware; attach the headers here.
        $exceptions->respond(new AttachCorsHeadersToErrors);
    })->create();
