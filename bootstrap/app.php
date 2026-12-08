<?php

use App\Http\Middleware\CorsMiddleware;
use App\Http\Middleware\EnsureRole;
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
    ->withMiddleware(function (Middleware $middleware): void {
        // Prevent redirecting API requests to non-existent 'login' route — return 401 JSON instead
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }
            return '/login';
        });

        // Apply CORS to all API routes so Next.js frontend can reach them
        $middleware->prependToGroup('api', CorsMiddleware::class);
        // Apply globally to handle OPTIONS preflight before routing
        $middleware->prepend(CorsMiddleware::class);

        // Register role-based authorization middleware aliases
        // 'check.role' = legacy EnsureRole (kept during migration)
        // 'role' / 'permission' / 'role_or_permission' = Spatie (new standard)
        $middleware->alias([
            'check.role'        => EnsureRole::class,
            'role'              => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission'        => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);

        // Throttle uses standard cache store (database/file) unless Redis is explicitly configured

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
