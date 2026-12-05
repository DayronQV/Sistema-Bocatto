<?php

namespace App\Services;

use App\Http\Resources\CartResource;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Resuelve el propietario y bloquea el carrito antes de modificar su selección. */
class ShoppingCart
{
    public function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user !== null, 401, 'Debes iniciar sesión para continuar.');
        abort_unless($user->role === 'customer', 403, 'Utiliza una cuenta de cliente para comprar.');

        return $user;
    }

    /** Recupera solo el carrito de la cuenta actual y serializa sus modificaciones. */
    public function run(Request $request, Closure $action): mixed
    {
        $user = $this->customer($request);

        return DB::transaction(function () use ($request, $user, $action): mixed {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->is_active && $current->role === 'customer'
                && $current->auth_version === (int) $request->session()->get('auth_version'),
                401, 'Debes iniciar sesión para continuar.');

            $cart = Cart::firstOrCreate(['user_id' => $current->id]);
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();

            return $action($cart);
        }, 3);
    }

    public function payload(Request $request, Cart $cart): array
    {
        return (new CartResource($cart))->resolve($request);
    }

    public function checkRevision(Cart $cart, int $revision): void
    {
        abort_if($cart->revision !== $revision, 409, 'Tu carrito cambió en otra pestaña. Revisa la selección actualizada.');
    }

    public function advance(Cart $cart): void
    {
        $cart->revision++;
        $cart->save();
    }

    public function setItem(Request $request, int $productId, int $quantity, int $revision, bool $add): array
    {
        return $this->run($request, function (Cart $cart) use ($request, $productId, $quantity, $revision, $add): array {
            $this->checkRevision($cart, $revision);
            $product = Product::with('category')->whereKey($productId)->lockForUpdate()->firstOrFail();
            if (! $product->is_active || ! $product->is_available || ! $product->category->is_active) {
                throw ValidationException::withMessages(['product_id' => 'El producto ya no está disponible.']);
            }
            $item = $cart->items()->where('product_id', $product->id)->first();
            if (! $add && $item === null) {
                abort(404);
            }
            if ($item === null && $cart->items()->count() >= 50) {
                throw ValidationException::withMessages(['quantity' => 'El carrito admite hasta 50 productos diferentes.']);
            }
            $newQuantity = $quantity + ($add ? ($item?->quantity ?? 0) : 0);
            if ($newQuantity > 99) {
                throw ValidationException::withMessages(['quantity' => 'Puedes elegir hasta 99 unidades por producto.']);
            }
            if ($item === null) {
                CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => $newQuantity]);
            } else {
                $item->update(['quantity' => $newQuantity]);
            }
            $this->advance($cart);

            return $this->payload($request, $cart);
        });
    }

    public function removeItem(Request $request, int $productId, int $revision): array
    {
        return $this->run($request, function (Cart $cart) use ($request, $productId, $revision): array {
            $this->checkRevision($cart, $revision);
            $item = $cart->items()->where('product_id', $productId)->firstOrFail();
            $item->delete();
            $this->advance($cart);

            return $this->payload($request, $cart);
        });
    }

    /** Abrir una edición crea una revisión nueva, sin alterar todavía el pedido anterior. */
    public function reopen(Request $request): array
    {
        return $this->run($request, function (Cart $cart) use ($request): array {
            abort_unless($cart->user_id !== null, 401);
            $pending = Order::where('cart_id', $cart->id)->whereNull('superseded_at')->whereIn('payment_status', ['pending', 'failed'])->first();
            abort_unless($pending !== null, 409, 'No tienes un pedido pendiente para modificar.');
            if ($cart->revision === $pending->cart_revision) {
                $this->advance($cart);
            }

            return $this->payload($request, $cart);
        });
    }
}
