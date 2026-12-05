<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogFilterRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Muestra el menú del negocio únicamente después de validar una cuenta activa. */
class CatalogController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::where('is_active', true)
            ->withCount(['products' => fn (Builder $query) => $query->where('is_active', true)])
            ->orderBy('name')->get());
    }

    public function products(CatalogFilterRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection(Product::with('category')->where('is_active', true)
            ->whereHas('category', fn (Builder $query) => $query->where('is_active', true))
            ->filtered($request->validated())->paginate(12)->withQueryString());
    }

    public function show(Product $product): ProductResource
    {
        $product->load('category');
        abort_unless($product->is_active && $product->category?->is_active, 404);

        return new ProductResource($product);
    }
}
