<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\CatalogImages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sirve solo la imagen del producto autorizado; no publica la carpeta de archivos. */
class ProductImageController extends Controller
{
    public function __invoke(Request $request, Product $product, CatalogImages $images): StreamedResponse
    {
        $private = $request->routeIs('api.admin.products.image', 'central.*.api.admin.products.image');
        if ($private) {
            Gate::authorize('view', $product);
        } else {
            $product->load('category');
            abort_unless($product->is_active && $product->category?->is_active, 404);
        }

        return $images->response($product, $private, $request);
    }
}
