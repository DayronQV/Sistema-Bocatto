<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Services\CartSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Muestra el pedido pagado al personal. El correo y la cédula de facturación los ve el administrador y, solo en el
 * detalle de un pedido, el despachador; el repartidor nunca los recibe.
 */
class FulfillmentOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $request->user()?->role;
        $seesBilling = $role === 'admin' || ($role === 'dispatcher' && $this->relationLoaded('items'));

        return [
            'id' => $this->id,
            'created_at' => $this->created_at->toIso8601String(),
            'payment_status' => $this->payment_status,
            'fulfillment_status' => $this->fulfillment_status,
            'superseded_at' => $this->superseded_at?->toIso8601String(),
            'next_status' => $this->payment_status === 'paid' && $this->superseded_at === null
                ? (Order::FULFILLMENT_FLOW[$this->fulfillment_status] ?? null)
                : null,
            'total' => $this->total,
            'currency' => 'USD',
            'item_count' => $this->whenCounted('items'),
            'customer_name' => $this->billing_name,
            'delivery_phone' => $this->delivery_phone,
            'delivery_address' => $this->delivery_address,
            'delivery_reference' => $this->delivery_reference,
            'delivery_lat' => $this->delivery_lat !== null ? (float) $this->delivery_lat : null,
            'delivery_lng' => $this->delivery_lng !== null ? (float) $this->delivery_lng : null,
            'courier' => $this->whenLoaded('delivery', fn () => $this->delivery ? [
                'id' => $this->delivery->id,
                'name' => $this->delivery->name,
            ] : null),
            'billing_email' => $this->when($seesBilling, fn (): string => $this->billing_email),
            'document_number' => $this->when($seesBilling, fn (): string => $this->document_number),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'product_id' => $item->product_id, 'name' => $item->product_name, 'unit_price' => $item->unit_price,
                'quantity' => $item->quantity, 'subtotal' => CartSummary::money(CartSummary::cents($item->unit_price) * $item->quantity),
                'category' => $item->product?->category?->name,
            ])),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($entry): array => [
                'from_status' => $entry->from_status, 'status' => $entry->to_status,
                'actor' => $entry->actor?->name, 'created_at' => $entry->created_at->toIso8601String(),
            ])),
        ];
    }
}
