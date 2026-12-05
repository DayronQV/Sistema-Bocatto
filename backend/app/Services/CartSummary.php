<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Order;

/** Calcula importes con centavos enteros y construye una huella de lo mostrado al cliente. */
class CartSummary
{
    public static function cents(string $value): int
    {
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
    }

    public static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function for(Cart $cart): array
    {
        $cart->load(['items' => fn ($query) => $query->orderBy('id'), 'items.product.category']);
        $total = 0;
        $quantity = 0;
        $fingerprint = [];
        $issues = [];
        $items = $cart->items->map(function ($item) use (&$total, &$quantity, &$fingerprint, &$issues): array {
            $product = $item->product;
            $visible = $product->is_active && $product->category->is_active;
            $available = $visible && $product->is_available;
            $price = self::cents($product->price);
            $subtotal = $price * $item->quantity;
            $total += $subtotal;
            $quantity += $item->quantity;
            $fingerprint[] = [$product->id, $product->name, $product->price, $item->quantity, $available];
            if (! $available) {
                $issues[] = $product->name.' ya no está disponible.';
            }

            return [
                'product_id' => $product->id, 'name' => $product->name, 'description' => $product->description,
                'category' => $product->category->name, 'quantity' => $item->quantity, 'unit_price' => $product->price,
                'subtotal' => self::money($subtotal), 'available' => $available,
                'image_url' => $visible && $product->image_path ? route('api.catalog.products.image', ['product' => $product->id], false).'?v='.$product->updated_at->format('Uu') : null,
            ];
        })->all();
        $pending = Order::where('cart_id', $cart->id)->whereNull('superseded_at')->whereIn('payment_status', ['pending', 'failed'])->first();

        return [
            'id' => $cart->id, 'revision' => $cart->revision,
            'fingerprint' => hash('sha256', json_encode($fingerprint, JSON_THROW_ON_ERROR)),
            'items' => $items, 'item_count' => count($items), 'total_quantity' => $quantity,
            'subtotal' => self::money($total), 'delivery_fee' => '0.00', 'total' => self::money($total),
            'currency' => 'USD', 'issues' => $issues,
            'pending_order' => $pending ? ['id' => $pending->id, 'total' => $pending->total, 'cart_revision' => $pending->cart_revision] : null,
        ];
    }
}
