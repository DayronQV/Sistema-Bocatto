<?php

namespace App\Services;

use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Guarda imágenes en una carpeta del negocio; el navegador nunca decide la ruta. */
class CatalogImages
{
    /** Lado mayor, en píxeles, al que se reduce cada foto: suficiente para la tarjeta y el detalle en pantallas HD. */
    public const MAX_SIDE = 1000;

    public const WEBP_QUALITY = 82;

    /** Segundos que el navegador conserva una foto con su dirección versionada (cambia al editar el producto). */
    private const CACHE_SECONDS = 604800;

    /** Guarda la foto reducida y en WebP; si el servidor no puede procesarla, conserva el archivo original. */
    public function store(UploadedFile $image): string
    {
        $directory = 'catalog/'.app(TenantContext::class)->id();
        $optimized = $this->optimize((string) $image->getRealPath());

        if ($optimized !== null) {
            $path = $directory.'/'.Str::uuid().'.webp';
            if (! Storage::disk('local')->put($path, $optimized)) {
                throw new RuntimeException('No se pudo guardar la imagen del producto.');
            }

            return $path;
        }

        $path = $image->store($directory, 'local');

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar la imagen del producto.');
        }

        return $path;
    }

    /**
     * Reduce y convierte a WebP una foto ya guardada; devuelve la nueva ruta, o null si no hay nada que mejorar.
     * Lo usa `catalog:optimize-images` para las fotos subidas antes de que existiera esta optimización.
     */
    public function optimizeStored(string $path): ?string
    {
        if (! $this->validPath($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $file = Storage::disk('local')->path($path);
        $size = @getimagesize($file);

        // Lo que ya es WebP y cabe en el tamaño de pantalla está optimizado: volver a codificarlo solo lo degradaría.
        if (str_ends_with($path, '.webp') && $size !== false && max($size[0], $size[1]) <= self::MAX_SIDE) {
            return null;
        }

        $optimized = $this->optimize($file);
        $original = Storage::disk('local')->size($path);

        if ($optimized === null || strlen($optimized) >= $original) {
            return null;
        }

        $new = dirname($path).'/'.Str::uuid().'.webp';
        Storage::disk('local')->put($new, $optimized);

        return $new;
    }

    /** Tamaño en bytes de una foto guardada (0 si no existe). */
    public function bytes(string $path): int
    {
        return $this->validPath($path) && Storage::disk('local')->exists($path) ? Storage::disk('local')->size($path) : 0;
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

        $version = $product->updated_at->format('Uu');
        // Una dirección con la versión vigente (la que entrega el catálogo) puede guardarse en el navegador;
        // sin ella, o con una versión vieja, se vuelve a validar la visibilidad en cada visita.
        $cacheable = ! $private && $request->query('v') === $version;

        $response = Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $private
                ? 'no-store, private'
                : ($cacheable ? 'public, max-age='.self::CACHE_SECONDS : 'private, no-cache'),
        ], 'inline');

        if (! $private) {
            $response->setEtag(hash('sha256', $path.'|'.$version));
            $response->isNotModified($request);
        }

        return $response;
    }

    /** WebP reducido a MAX_SIDE, o null si GD no está disponible o la imagen no se puede leer. */
    private function optimize(string $file): ?string
    {
        if ($file === '' || ! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $size = @getimagesize($file);
        $contents = @file_get_contents($file);

        // Evita agotar la memoria con una imagen enorme: GD necesita ~4 bytes por píxel.
        if ($size === false || $contents === false || $size[0] * $size[1] > 25_000_000) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            return null;
        }

        imagepalettetotruecolor($source);
        $largest = max($size[0], $size[1]);

        if ($largest > self::MAX_SIDE) {
            $scaled = imagescale($source, (int) round($size[0] * self::MAX_SIDE / $largest), (int) round($size[1] * self::MAX_SIDE / $largest), IMG_BICUBIC);
            if ($scaled !== false) {
                $source = $scaled;
            }
        }

        imagealphablending($source, false);
        imagesavealpha($source, true);

        ob_start();
        $written = imagewebp($source, null, self::WEBP_QUALITY);
        $webp = (string) ob_get_clean();

        return $written && $webp !== '' ? $webp : null;
    }

    private function validPath(string $path): bool
    {
        return str_starts_with($path, 'catalog/'.app(TenantContext::class)->id().'/')
            && preg_match('~\\Acatalog/[0-9]+/[a-zA-Z0-9-]+\\.(png|jpg|jpeg|webp)\\z~', $path) === 1;
    }
}
