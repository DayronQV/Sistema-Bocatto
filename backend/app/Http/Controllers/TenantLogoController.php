<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\TenantLogos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sirve solo el logo del negocio autorizado; no publica la carpeta de archivos. */
class TenantLogoController extends Controller
{
    public function __construct(private TenantLogos $logos) {}

    /** Logo de cualquier negocio, solo para el superadministrador. */
    public function platform(Request $request, Tenant $tenant): StreamedResponse
    {
        return $this->logos->response($tenant, $request);
    }

    /** Logo del negocio identificado por la sesión del personal o por el subdominio. */
    public function current(Request $request): StreamedResponse
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        return $this->logos->response($tenant, $request);
    }
}
