<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogFilterRequest;
use App\Http\Requests\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\CatalogImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Gestiona productos y coordina la imagen con el guardado del registro. */
class ProductController extends Controller
{
    public function __construct(private CatalogImages $images) {}

    public function index(CatalogFilterRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Product::class);
        $query = Product::with('category')->filtered($request->validated());

        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        return ProductResource::collection($query->paginate(12)->withQueryString());
    }

    public function store(ProductRequest $request): JsonResponse
    {
        Gate::authorize('create', Product::class);

        return $this->persist($request, new Product);
    }

    public function show(Product $product): ProductResource
    {
        Gate::authorize('view', $product);

        return new ProductResource($product->load('category'));
    }

    public function update(ProductRequest $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);

        return $this->persist($request, $product);
    }

    /** Si falla la base se elimina la imagen nueva; la anterior se conserva hasta confirmar. */
    private function persist(ProductRequest $request, Product $product): JsonResponse
    {
        $creating = ! $product->exists;
        $newPath = $request->hasFile('image') ? $this->images->store($request->file('image')) : null;
        $oldPath = null;

        try {
            $product = DB::transaction(function () use ($request, $product, $newPath, &$oldPath): Product {
                if ($product->exists) {
                    $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
                    Gate::authorize('update', $product);
                }

                $product->fill($request->safe()->only(['category_id', 'name', 'description', 'price', 'is_active', 'is_available']));
                if ($newPath !== null || $request->boolean('remove_image')) {
                    $oldPath = $product->image_path;
                    $product->image_path = $newPath;
                }
                $product->save();

                return $product->refresh()->load('category');
            });
        } catch (Throwable $exception) {
            $this->images->delete($newPath);
            throw $exception;
        }

        if ($oldPath !== $newPath) {
            $this->images->delete($oldPath);
        }
        Log::info($creating ? 'product.created' : 'product.updated', [
            'tenant_id' => $product->tenant_id, 'actor_id' => $request->user()->id,
            'target_id' => $product->id, 'is_active' => $product->is_active, 'is_available' => $product->is_available,
        ]);

        return (new ProductResource($product))->response()->setStatusCode($creating ? 201 : 200);
    }
}
