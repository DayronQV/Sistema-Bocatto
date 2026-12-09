<?php

namespace App\Services;

use App\Jobs\GenerateInvoice;
use App\Jobs\SendOrderPaidEmail;
use App\Models\Cart;
use App\Models\Category;
use App\Models\DemoCard;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\PaymentAttempt;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/** Descuenta saldo ficticio y habilita el pedido en una sola transacción. */
class DemoPayments
{
    public function __construct(private ShoppingCart $shopping) {}

    /** @return array{attempt: PaymentAttempt, order: Order, created: bool} */
    public function pay(Request $request, int $orderId, array $data): array
    {
        $data['holder_name'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['holder_name'])));
        $digest = hash_hmac('sha256', json_encode([
            $data['card_number'], $data['holder_name'], $data['expiry'], $data['cvv'],
        ], JSON_THROW_ON_ERROR), app('encrypter')->getKey());

        return $this->shopping->run($request, function (Cart $cart) use ($request, $orderId, $data, $digest): array {
            $order = Order::where('customer_id', $request->user()->id)->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $previous = $order->paymentAttempts()->where('request_key', $data['request_key'])->first();
            if ($previous !== null) {
                abort_unless(hash_equals($previous->request_digest, $digest), 409, 'Esta confirmación ya se utilizó con otros datos.');

                return ['attempt' => $previous, 'order' => $order, 'created' => false];
            }
            $approved = $order->paymentAttempts()->where('outcome', 'approved')->first();
            if ($approved !== null) {
                return ['attempt' => $approved, 'order' => $order, 'created' => false];
            }

            abort_unless((int) $order->cart_id === (int) $cart->id && $order->superseded_at === null, 409, 'Este pedido fue reemplazado. Abre tu pedido vigente.');
            abort_unless(in_array($order->payment_status, ['pending', 'failed'], true), 409, 'Este pedido no admite pagos.');
            abort_if($order->paymentExpired(), 409, 'El pedido venció después de 24 horas. Vuelve al carrito para confirmar uno nuevo.');
            abort_unless($order->cart_revision === $cart->revision, 409, 'Tu carrito cambió. Confirma su selección antes de pagar.');
            $attemptNumber = $order->paymentAttempts()->count() + 1;
            abort_if($attemptNumber > 3, 409, 'Este pedido agotó sus 3 intentos de pago.');

            $items = $order->items()->orderBy('product_id')->get();
            $products = Product::whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get();
            $categories = Category::whereIn('id', $products->pluck('category_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_if($items->isEmpty() || $products->count() !== $items->count() || $products->contains(
                fn (Product $product): bool => ! $product->is_active || ! $product->is_available || ! $categories->get($product->category_id)?->is_active
            ), 409, 'Algún producto dejó de estar disponible. Revisa tu carrito.');

            $card = DemoCard::where('number_digest', DemoCard::digest($data['card_number']))->lockForUpdate()->first();
            $code = match (true) {
                $card === null => 'unknown_card',
                ! $card->is_active => 'inactive_card',
                ! hash_equals(mb_strtoupper($card->holder_name), $data['holder_name']) => 'invalid_details',
                $card->expires_on->format('m/y') !== $data['expiry'] => 'invalid_details',
                ! Hash::check($data['cvv'], $card->cvv_hash) => 'invalid_details',
                $card->expires_on->endOfDay()->isPast() => 'expired_card',
                CartSummary::cents($card->balance) < CartSummary::cents($order->total) => 'insufficient_balance',
                default => 'approved',
            };
            $attempt = PaymentAttempt::create([
                'order_id' => $order->id, 'demo_card_id' => $card?->id, 'request_key' => $data['request_key'],
                'request_digest' => $digest, 'attempt_number' => $attemptNumber,
                'outcome' => $code === 'approved' ? 'approved' : 'declined', 'result_code' => $code, 'amount' => $order->total,
            ]);
            if ($code === 'approved') {
                $card->balance = CartSummary::money(CartSummary::cents($card->balance) - CartSummary::cents($order->total));
                $card->save();
                $order->payment_status = 'paid';
                $order->fulfillment_status = Order::FULFILLMENT_START;
                $order->save();
                OrderStatusHistory::create(['order_id' => $order->id, 'actor_id' => $request->user()->id, 'from_status' => null, 'to_status' => Order::FULFILLMENT_START]);
                $cart->items()->delete();
                $this->shopping->advance($cart);
                // El comprobante se genera en segundo plano, ya confirmado el pago.
                GenerateInvoice::dispatch($order->id, $order->tenant_id)->afterCommit();
                // El aviso por correo también va en segundo plano: un fallo del servidor de correo no afecta al pago.
                SendOrderPaidEmail::dispatch($order->id, $order->tenant_id)->afterCommit();
            } else {
                $order->payment_status = 'failed';
                $order->save();
            }
            Log::info('payment.result', [
                'tenant_id' => $order->tenant_id, 'actor_id' => $request->user()->id,
                'order_id' => $order->id, 'attempt_id' => $attempt->id, 'amount' => $order->total, 'result' => $code,
            ]);

            return ['attempt' => $attempt, 'order' => $order, 'created' => true];
        });
    }
}
