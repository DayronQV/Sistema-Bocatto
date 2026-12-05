<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    /**
     * Exige una cuenta activa del negocio y rechaza sesiones revocadas.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        if ($user !== null && $guard->viaRemember() && $user->is_active) {
            $request->session()->put('auth_version', $user->auth_version);
        }

        if ($user === null
            || ! $user->is_active
            || (int) $user->tenant_id !== app(TenantContext::class)->id()
            || (int) $request->session()->get('auth_version') !== $user->auth_version) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(401, 'Debes iniciar sesión para continuar.');
        }

        $response = $next($request);
        // Las imágenes se revalidan después de comprobar la sesión y su visibilidad.
        if (! $request->routeIs('api.catalog.products.image')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
