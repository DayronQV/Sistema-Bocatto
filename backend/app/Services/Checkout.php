<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Registra una instantánea pendiente de pago, con bloqueo e idempotencia por cliente. */
class Checkout
{
    public function __construct(private ShoppingCart $shopping, private CartSummary $summary) {}

    /** @return array{order: Order, created: bool} */
    public function place(Request $request, array $data): array
    {
        $data['cart_revision'] = (int) $data['cart_revision'];

        return $this->shopping->run($request, function (Cart $cart) use ($request, $data): array {
            $customer = $this->shopping->customer($request);
            abort_unless($customer !== null && (int) $cart->user_id === (int) $customer->id, 403);
            $hashData = $data;
            unset($hashData['checkout_key']);
            $requestHash = hash('sha256', json_encode($hashData, JSON_THROW_ON_ERROR));
            $existing = Order::where('customer_id', $customer->id)->where('checkout_key', $data['checkout_key'])->first();
            if ($existing !== null) {
                abort_unless(hash_equals($existing->request_hash, $requestHash), 409, 'Esta confirmación ya se utilizó con otros datos. Revisa tu pedido.');

                return ['order' => $existing->load('items'), 'created' => false];
            }

            $this->shopping->checkRevision($cart, (int) $data['cart_revision']);
            $existing = Order::where('cart_id', $cart->id)->where('cart_revision', $cart->revision)->first();
            if ($existing !== null) {
                abort_unless(hash_equals($existing->request_hash, $requestHash), 409, 'Este carrito ya tiene un pedido. Abre el pedido y elige modificarlo.');

                return ['order' => $existing->load('items'), 'created' => false];
            }

            $items = $cart->items()->orderBy('product_id')->get();
            abort_if($items->isEmpty(), 422, 'Agrega productos al carrito antes de confirmar.');
            $products = Product::whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get();
            Category::whereIn('id', $products->pluck('category_id'))->orderBy('id')->lockForUpdate()->get();
            $snapshot = $this->summary->for($cart);
            abort_unless(hash_equals($snapshot['fingerprint'], $data['cart_fingerprint']), 409, 'Los precios o la disponibilidad cambiaron. Revisa el resumen actualizado y confirma nuevamente.');
            if ($snapshot['issues'] !== []) {
                throw ValidationException::withMessages(['cart' => $snapshot['issues']]);
            }
            $total = CartSummary::cents($snapshot['total']);
            abort_if($total <= 0 || $total > 999999999999, 422, 'El importe del pedido está fuera del límite permitido.');

            Order::where('cart_id', $cart->id)->whereNull('superseded_at')->whereIn('payment_status', ['pending', 'failed'])
                ->get()->each(function (Order $previous): void {
                    $previous->superseded_at = now();
                    $previous->save();
                });
            $order = new Order;
            $order->fill(array_intersect_key($data, array_flip([
                'billing_name', 'billing_email', 'document_number', 'delivery_phone', 'delivery_address', 'delivery_reference',
                'delivery_lat', 'delivery_lng',
            ])));
            $order->customer_id = $customer->id;
            $order->cart_id = $cart->id;
            $order->cart_revision = $cart->revision;
            $order->checkout_key = $data['checkout_key'];
            $order->request_hash = $requestHash;
            $order->payment_status = 'pending';
            $order->fulfillment_status = null;
            $order->total = $snapshot['total'];
            $order->save();
            foreach ($snapshot['items'] as $item) {
                OrderItem::create([
                    'order_id' => $order->id, 'product_id' => $item['product_id'], 'product_name' => $item['name'],
                    'unit_price' => $item['unit_price'], 'quantity' => $item['quantity'],
                ]);
            }
            Log::info('order.created', ['tenant_id' => $order->tenant_id, 'actor_id' => $customer->id, 'target_id' => $order->id]);

            return ['order' => $order->refresh()->load('items'), 'created' => true];
        });
    }
}
