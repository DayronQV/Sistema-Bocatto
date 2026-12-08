<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * En el dominio central el negocio se toma del `tenant_id` guardado en el token Bearer (Sanctum),
 * nunca de parámetros, cabeceras ni cuerpos enviados por el navegador.
 */
class ResolveCentralTenant
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Con el parámetro `optional` una visita sin token de negocio continúa sin contexto (por ejemplo, la
     * consulta del tipo de sesión o un superadministrador); un negocio que ya no está disponible la rechaza siempre.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $request->attributes->remove('tenant');
        $this->context->clear();
        Auth::forgetGuards();

        $bearer = $request->bearerToken();
        $token = $bearer === null ? null : PersonalAccessToken::findToken($bearer);

        if ($token === null || $token->tenant_id === null) {
            if ($mode === 'optional') {
                return $next($request);
            }

            abort(401, 'Debes iniciar sesión para continuar.');
        }

        $tenant = Tenant::query()->find($token->tenant_id);

        if ($tenant === null || ! $tenant->is_active || in_array($tenant->slug, config('tenancy.reserved_slugs'), true)) {
            abort(401, 'Debes iniciar sesión para continuar.');
        }

        $request->attributes->set('tenant', $tenant);
        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            Auth::forgetGuards();
            $this->context->clear();
            $request->attributes->remove('tenant');
        }
    }
}
