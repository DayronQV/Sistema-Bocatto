<?php

namespace App\Http\Controllers;

use App\Http\Requests\CartItemRequest;
use App\Http\Requests\ResolveCartRequest;
use App\Models\Cart;
use App\Services\ShoppingCart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Expone el carrito autorizado, nunca un carrito elegido por ID desde el navegador. */
class CartController extends Controller
{
    public function __construct(private ShoppingCart $shopping) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->shopping->run($request, fn (Cart $cart, ?Cart $guest): array => $this->shopping->payload($request, $cart, $guest), allowConflict: true)]);
    }

    public function store(CartItemRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->shopping->setItem($request, (int) $request->validated('product_id'), (int) $request->validated('quantity'), (int) $request->validated('revision'), true)]);
    }

    public function update(CartItemRequest $request, int $product): JsonResponse
    {
        return response()->json(['data' => $this->shopping->setItem($request, $product, (int) $request->validated('quantity'), (int) $request->validated('revision'), false)]);
    }

    public function destroy(CartItemRequest $request, int $product): JsonResponse
    {
        return response()->json(['data' => $this->shopping->removeItem($request, $product, (int) $request->validated('revision'))]);
    }

    public function resolve(ResolveCartRequest $request): JsonResponse
    {
        abort_unless($request->user()?->role === 'customer', 403);

        return response()->json(['data' => $this->shopping->run($request, fn (Cart $cart): array => $this->shopping->payload($request, $cart), resolution: $request->validated())]);
    }

    public function reopen(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->shopping->reopen($request)]);
    }
}
