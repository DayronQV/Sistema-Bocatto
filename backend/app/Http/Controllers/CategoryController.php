<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/** Administra categorías sin borrarlas ni modificar los productos históricos. */
class CategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Category::class);

        return CategoryResource::collection(Category::withCount('products')->orderBy('name')->get());
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);
        $category = Category::create($request->safe()->only(['name', 'is_active']))->refresh();
        Log::info('category.created', ['tenant_id' => $category->tenant_id, 'actor_id' => $request->user()->id, 'target_id' => $category->id]);

        return (new CategoryResource($category->loadCount('products')))->response()->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        Gate::authorize('view', $category);

        return new CategoryResource($category->loadCount('products'));
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        Gate::authorize('update', $category);
        $category->update($request->safe()->only(['name', 'is_active']));
        Log::info('category.updated', ['tenant_id' => $category->tenant_id, 'actor_id' => $request->user()->id, 'target_id' => $category->id, 'is_active' => $category->is_active]);

        return new CategoryResource($category->refresh()->loadCount('products'));
    }
}
