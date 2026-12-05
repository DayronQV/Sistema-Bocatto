<?php

namespace App\Services;

use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Guarda imágenes en una carpeta del negocio; el navegador nunca decide la ruta. */
class CatalogImages
{
    public function store(UploadedFile $image): string
    {
        $path = $image->store('catalog/'.app(TenantContext::class)->id(), 'local');

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar la imagen del producto.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $this->validPath($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    public function response(Product $product, bool $private, Request $request): StreamedResponse
    {
        $path = $product->image_path;
        abort_unless(is_string($path) && $this->validPath($path) && Storage::disk('local')->exists($path), 404);

        $response = Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $private ? 'no-store, private' : 'private, no-cache',
        ], 'inline');

        // El navegador reutiliza la foto solo después de validar de nuevo su visibilidad.
        if (! $private) {
            $response->setEtag(hash('sha256', $path.'|'.$product->updated_at->format('Uu')));
            $response->isNotModified($request);
        }

        return $response;
    }

    private function validPath(string $path): bool
    {
        return str_starts_with($path, 'catalog/'.app(TenantContext::class)->id().'/')
            && preg_match('~\\Acatalog/[0-9]+/[a-zA-Z0-9-]+\\.(png|jpg|jpeg|webp)\\z~', $path) === 1;
    }
}
