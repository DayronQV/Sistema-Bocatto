<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    /**
     * Exige una cuenta activa del negocio y rechaza tokens revocados. Se ejecuta después de `auth:sanctum`.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User
            || ! $user->is_active
            || (int) $user->tenant_id !== app(TenantContext::class)->id()
            || $user->tokenAuthVersion() !== $user->auth_version) {
            abort(401, 'Debes iniciar sesión para continuar.');
        }

        $response = $next($request);
        // Las imágenes se revalidan después de comprobar el token y su visibilidad.
        if (! $request->routeIs('api.catalog.products.image')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
