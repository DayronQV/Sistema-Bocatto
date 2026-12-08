<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Guarda el logo de cada negocio en su carpeta; el navegador nunca decide la ruta. */
class TenantLogos
{
    public function store(UploadedFile $logo, Tenant $tenant): string
    {
        $path = $logo->store('tenant-logos/'.$tenant->getKey(), 'local');

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar el logo del negocio.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $this->validPath($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    /** Dirección (relativa al sitio) con la que el navegador pide el logo. */
    public function url(Tenant $tenant, string $route): ?string
    {
        return $tenant->logo_path === null
            ? null
            : $route.'?v='.$tenant->updated_at->format('Uu');
    }

    public function response(Tenant $tenant, Request $request): StreamedResponse
    {
        $path = $tenant->logo_path;
        abort_unless(is_string($path) && $this->validPath($path) && Storage::disk('local')->exists($path), 404);

        $response = Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache',
        ], 'inline');
        $response->setEtag(hash('sha256', $path.'|'.$tenant->updated_at->format('Uu')));
        $response->isNotModified($request);

        return $response;
    }

    private function validPath(string $path): bool
    {
        return preg_match('~\Atenant-logos/[0-9]+/[a-zA-Z0-9-]+\.(png|jpg|jpeg|webp)\z~', $path) === 1;
    }
}
