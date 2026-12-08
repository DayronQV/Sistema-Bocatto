<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Tenant;
use App\Services\CatalogImages;
use App\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:optimize-images')]
#[Description('Reduce y convierte a WebP las fotos de productos ya guardadas, para que el menú cargue más rápido')]
class OptimizeCatalogImages extends Command
{
    public function handle(CatalogImages $images, TenantContext $context): int
    {
        $optimized = 0;
        $bytesBefore = 0;
        $bytesAfter = 0;

        Tenant::query()->each(function (Tenant $tenant) use ($images, $context, &$optimized, &$bytesBefore, &$bytesAfter): void {
            $context->run($tenant, function () use ($images, &$optimized, &$bytesBefore, &$bytesAfter): void {
                Product::query()->whereNotNull('image_path')->each(function (Product $product) use ($images, &$optimized, &$bytesBefore, &$bytesAfter): void {
                    $old = $product->image_path;
                    $before = $images->bytes($old);
                    $new = $images->optimizeStored($old);

                    if ($new === null) {
                        return;
                    }

                    $product->image_path = $new;
                    $product->save();
                    $images->delete($old);

                    $optimized++;
                    $bytesBefore += $before;
                    $bytesAfter += $images->bytes($new);
                });
            });
        });

        $this->info($optimized.' foto(s) optimizada(s): '.round($bytesBefore / 1048576, 1).' MB → '.round($bytesAfter / 1048576, 1).' MB.');

        return self::SUCCESS;
    }
}
