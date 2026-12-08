<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Guarda el logo de cada negocio en su carpeta; el navegador nunca decide la ruta. */
class TenantLogos
{
    /** Lado mayor, en píxeles, del logo guardado: se muestra pequeño, no necesita más. */
    public const MAX_SIDE = 512;

    /** Guarda el logo reducido y en WebP; si el servidor no puede procesarlo, conserva el archivo original. */
    public function store(UploadedFile $logo, Tenant $tenant): string
    {
        $directory = 'tenant-logos/'.$tenant->getKey();
        $webp = WebpImages::encode((string) $logo->getRealPath(), self::MAX_SIDE, CatalogImages::WEBP_QUALITY);

        if ($webp !== null) {
            $path = $directory.'/'.Str::uuid().'.webp';

            if (! Storage::disk('local')->put($path, $webp)) {
                throw new RuntimeException('No se pudo guardar el logo del negocio.');
            }

            return $path;
        }

        $path = $logo->store($directory, 'local');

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
