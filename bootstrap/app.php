<?php

use App\Http\Middleware\Api\ApiRequestContext;
use App\Http\Middleware\Api\AuthenticateApiClient;
use App\Http\Middleware\Api\IdempotentRequest;
use App\Http\Middleware\Api\RequireApiScope;
use App\Http\Middleware\EnsureUserIsActive;
use App\Support\ApiError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            // Session-less routes: file delivery and provider webhooks.
            Route::group([], base_path('routes/files.php'));
            Route::group([], base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Multi-tenancy: the domain picks the company before anything else runs (no-op until TENANCY_ENABLED=true).
        $middleware->prepend(\App\Http\Middleware\IdentifyTenant::class);
        $middleware->alias([
            'active'         => EnsureUserIsActive::class,
            'api.context'    => ApiRequestContext::class,
            'api.client'     => AuthenticateApiClient::class,
            'api.scope'      => RequireApiScope::class,
            'api.idempotent' => IdempotentRequest::class,
            'export.purpose' => \App\Http\Middleware\RequireExportPurpose::class,   // X-20
            'staff'          => \App\Http\Middleware\StaffOnly::class,             // portal logins never reach the back office
            'portal'         => \App\Http\Middleware\PortalOnly::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // One JSON error model for every /api/* failure (validation, auth, 404, 429, provider errors…).
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiError::fromException($e);
            }
        });
    })->create();
