<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Las rutas de negocio requieren un tenant válido en el subdominio.
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'account.active' => EnsureAccountActive::class,
            'role' => RequireRole::class,
        ]);
        $middleware->prependToPriorityList([EncryptCookies::class, SubstituteBindings::class], ResolveTenant::class);
        $middleware->appendToPriorityList(StartSession::class, EnsureAccountActive::class);
        $middleware->appendToPriorityList(EnsureAccountActive::class, RequireRole::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['card_number', 'holder_name', 'expiry', 'cvv']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
