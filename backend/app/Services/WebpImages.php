<?php

namespace App\Services;

/** Reduce una imagen y la convierte a WebP con GD (fotos del catálogo y logos de los negocios). */
final class WebpImages
{
    /** Evita agotar la memoria: GD necesita ~4 bytes por píxel. */
    private const MAX_PIXELS = 25_000_000;

    /** WebP con el lado mayor reducido a $maxSide, o null si GD no está disponible o la imagen no se puede leer. */
    public static function encode(string $file, int $maxSide, int $quality): ?string
    {
        if ($file === '' || ! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $size = @getimagesize($file);
        $contents = @file_get_contents($file);

        if ($size === false || $contents === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            return null;
        }

        imagepalettetotruecolor($source);
        $largest = max($size[0], $size[1]);

        if ($largest > $maxSide) {
            $scaled = imagescale($source, (int) round($size[0] * $maxSide / $largest), (int) round($size[1] * $maxSide / $largest), IMG_BICUBIC);
            if ($scaled !== false) {
                $source = $scaled;
            }
        }

        imagealphablending($source, false);
        imagesavealpha($source, true);

        ob_start();
        $written = imagewebp($source, null, $quality);
        $webp = (string) ob_get_clean();

        return $written && $webp !== '' ? $webp : null;
    }
}
