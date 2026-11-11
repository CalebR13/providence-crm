<?php

use App\Http\Middleware\EnsureSegmentEditScope;
use App\Http\Middleware\EnsureSegmentScope;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/integrations.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Mail clients send RFC 8058 one-click unsubscribe POSTs without a session.
        $middleware->validateCsrfTokens(except: [
            'email/unsubscribe/*',
        ]);

        $middleware->encryptCookies(except: [
            'crm_table_density',
            'crm_table_per_page',
        ]);

        $middleware->alias([
            'active_user' => EnsureUserIsActive::class,
            'segment' => EnsureSegmentScope::class,
            'segment.view' => EnsureSegmentScope::class,
            'segment.edit' => EnsureSegmentEditScope::class,
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->headers->get('HX-Request') === 'true') {
                return response('', 401)->header('HX-Redirect', route('login'));
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
