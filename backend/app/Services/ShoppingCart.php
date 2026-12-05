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
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Resuelve el propietario y bloquea el carrito antes de modificar su selección. */
class ShoppingCart
{
    public const COOKIE = 'food_cart';

    public function customer(Request $request): ?User
    {
        $user = $request->user();
        abort_if($user !== null && $user->role !== 'customer', 403, 'Utiliza una cuenta de cliente para comprar.');

        return $user;
    }

    /** El hash del visitante permanece en la base; el token viaja solo en una cookie por host. */
    public function run(Request $request, Closure $action, bool $allowConflict = false, ?array $resolution = null): mixed
    {
        $user = $this->customer($request);
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || preg_match('/^[a-zA-Z0-9]{64}$/D', $token) !== 1) {
            $token = null;
        }
        if ($user === null && $token === null) {
            $token = Str::random(64);
            Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 30, '/', null, (bool) config('session.secure'), true, false, 'lax'));
        }

        return DB::transaction(function () use ($request, $user, $token, $action, $allowConflict, $resolution): mixed {
            if ($user !== null) {
                $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                abort_unless($current->is_active && $current->role === 'customer' && $current->auth_version === (int) $request->session()->get('auth_version'), 401, 'Debes iniciar sesión para continuar.');
                $cart = Cart::firstOrCreate(['user_id' => $user->id], ['guest_token_hash' => null]);
                $guest = $token ? Cart::where('guest_token_hash', hash('sha256', $token))->first() : null;
            } else {
                $cart = Cart::firstOrCreate(['guest_token_hash' => hash('sha256', $token)], ['user_id' => null]);
                $guest = null;
            }

            $locked = Cart::whereIn('id', array_filter([$cart->id, $guest?->id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $cart = $locked->get($cart->id);
            $guest = $guest ? $locked->get($guest->id) : null;
            if ($guest !== null && $guest->items()->exists()) {
                $hasOwnItems = $cart->items()->exists();
                if ($hasOwnItems && $resolution !== null) {
                    abort_if((int) $resolution['account_revision'] !== $cart->revision || (int) $resolution['guest_revision'] !== $guest->revision, 409, 'Los carritos cambiaron. Revisa las dos selecciones antes de elegir.');
                }
                if (! $hasOwnItems || $resolution !== null) {
                    if (! $hasOwnItems || $resolution['choice'] === 'guest') {
                        $cart->items()->delete();
                        foreach ($guest->items()->orderBy('id')->get() as $item) {
                            CartItem::create(['cart_id' => $cart->id, 'product_id' => $item->product_id, 'quantity' => $item->quantity]);
                        }
                        $this->advance($cart);
                    }
                    $guest->items()->delete();
                    $this->advance($guest);
                    Cookie::queue(Cookie::forget(self::COOKIE, '/', null));
                    $guest = null;
                } elseif (! $allowConflict) {
                    abort(409, 'Elige qué carrito deseas conservar antes de continuar.');
                }
            } else {
                $guest = null;
            }

            return $action($cart, $guest);
        }, 3);
    }

    public function payload(Request $request, Cart $cart, ?Cart $guest = null): array
    {
        $data = (new CartResource($cart))->resolve($request);
        $data['conflict'] = $guest ? [
            'account' => (new CartResource($cart))->resolve($request),
            'guest' => (new CartResource($guest))->resolve($request),
        ] : null;

        return $data;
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
