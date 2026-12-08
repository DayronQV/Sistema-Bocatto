<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\TenantLogos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Devuelve solo la información pública del negocio identificado por el middleware. */
class TenantController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        return response()->json([
            'data' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'logo_url' => app(TenantLogos::class)->url(
                    $tenant,
                    $request->routeIs('central.*') ? '/api/auth/business/logo' : '/api/tenant/logo',
                ),
            ],
        ]);
    }
}
