<?php

namespace App\Http\Resources;

use App\Services\CartSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Devuelve el pedido original; los datos personales solo se exponen a su cliente. */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'created_at' => $this->created_at->toIso8601String(),
            'payment_status' => $this->payment_status, 'fulfillment_status' => $this->fulfillment_status,
            'superseded_at' => $this->superseded_at?->toIso8601String(), 'total' => $this->total,
            'delivery_fee' => '0.00', 'currency' => 'USD',
            'payment_expires_at' => $this->paymentExpiresAt()->toIso8601String(),
            'payment_expired' => $this->payment_status !== 'paid' && $this->paymentExpired(),
            'remaining_attempts' => max(0, 3 - ($this->payment_attempts_count ?? $this->paymentAttempts()->count())),
            'approved_payment' => $this->whenLoaded('approvedPayment', fn () => $this->approvedPayment ? (new PaymentAttemptResource($this->approvedPayment))->resolve($request) : null),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($entry): array => [
                'status' => $entry->to_status, 'created_at' => $entry->created_at->toIso8601String(),
            ])),
            'invoice' => $this->payment_status === 'paid'
                ? ['number' => $this->invoice_number, 'ready' => $this->invoice_path !== null]
                : null,
            'billing_name' => $this->billing_name, 'billing_email' => $this->billing_email,
            'document_number' => $this->document_number, 'delivery_phone' => $this->delivery_phone,
            'delivery_address' => $this->delivery_address, 'delivery_reference' => $this->delivery_reference,
            'delivery_lat' => $this->delivery_lat !== null ? (float) $this->delivery_lat : null,
            'delivery_lng' => $this->delivery_lng !== null ? (float) $this->delivery_lng : null,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'product_id' => $item->product_id, 'name' => $item->product_name, 'unit_price' => $item->unit_price,
                'quantity' => $item->quantity, 'subtotal' => CartSummary::money(CartSummary::cents($item->unit_price) * $item->quantity),
                'category' => $item->relationLoaded('product') ? $item->product?->category?->name : null,
            ])),
        ];
    }
}
