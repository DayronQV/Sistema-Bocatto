<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Identifica el negocio de la dirección antes de ejecutar una ruta comercial. */
class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Busca el negocio por su subdominio y lo conserva solo durante esta solicitud.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->remove('tenant');
        $this->context->clear();
        Auth::forgetGuards();

        $host = $request->getHost();
        $suffix = '.'.config('tenancy.base_domain');

        if (in_array($host, config('tenancy.central_domains'), true) || ! str_ends_with($host, $suffix)) {
            abort(404, 'Negocio no encontrado.');
        }

        $slug = substr($host, 0, -strlen($suffix));

        if (strlen($slug) > 63
            || preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $slug) !== 1
            || in_array($slug, config('tenancy.reserved_slugs'), true)) {
            abort(404, 'Negocio no encontrado.');
        }

        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null) {
            abort(404, 'Negocio no encontrado.');
        }

        if (! $tenant->is_active) {
            abort(403, 'Este negocio no está disponible por el momento.');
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
