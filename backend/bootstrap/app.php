<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\ResolveCentralTenant;
use App\Http\Middleware\ResolveTenant;
use App\Http\TrustedProxies;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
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
        // Detrás de un balanceador o proxy inverso (nginx, Cloudflare) el límite de solicitudes por IP y el esquema https
        // dependen de los encabezados X-Forwarded-*; TRUSTED_PROXIES admite «cloudflare», IP/CIDR separadas por comas o '*'
        // (este último solo en desarrollo: cualquiera podría falsificar su IP y evadir los límites de uso).
        if (($proxies = TrustedProxies::resolve(env('TRUSTED_PROXIES'))) !== null) {
            $middleware->trustProxies(at: $proxies);
        }

        // Las rutas de negocio requieren un tenant válido en el subdominio.
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'central.tenant' => ResolveCentralTenant::class,
            'account.active' => EnsureAccountActive::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'role' => RequireRole::class,
        ]);
        // Autenticación con tokens Bearer (Sanctum), sin sesiones: el negocio (del subdominio o, en el dominio
        // central, del token) debe fijarse ANTES de autenticar, porque la cuenta se busca dentro de su negocio.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ResolveTenant::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ResolveCentralTenant::class);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, EnsureAccountActive::class);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, EnsurePlatformAdmin::class);
        $middleware->appendToPriorityList(EnsureAccountActive::class, RequireRole::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['card_number', 'holder_name', 'expiry', 'cvv']);
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => 'Debes iniciar sesión para continuar.'], 401)
            : null);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
