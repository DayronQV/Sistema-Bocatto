<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EscapesLike;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/** Conserva los datos originales del pedido aunque cambien el menú o la cuenta. */
#[Fillable(['customer_id', 'cart_id', 'cart_revision', 'checkout_key', 'request_hash', 'payment_status', 'fulfillment_status', 'total', 'billing_name', 'billing_email', 'document_number', 'delivery_phone', 'delivery_address', 'delivery_reference', 'delivery_lat', 'delivery_lng', 'superseded_at'])]
class Order extends Model
{
    /** El pedido pagado inicia en «preparing» y avanza en este orden hasta la entrega. */
    public const FULFILLMENT_START = 'preparing';

    public const FULFILLMENT_FLOW = ['preparing' => 'on_way', 'on_way' => 'delivered'];

    /** Orden de las listas de atención: primero lo que requiere acción y al final lo ya entregado. */
    public const PRIORITY_ORDER_SQL = "CASE fulfillment_status WHEN 'preparing' THEN 0 WHEN 'on_way' THEN 1 ELSE 2 END";

    /** @use HasFactory<OrderFactory> */
    use BelongsToTenant, EscapesLike, HasFactory;

    /** Filtro de las listas de atención: por nombre de facturación o por número de pedido. */
    public function scopeMatchingCustomer(Builder $query, string $term): void
    {
        $term = trim($term);
        $query->where(function (Builder $inner) use ($term): void {
            $inner->where('billing_name', 'ilike', self::containsPattern($term));
            if (ctype_digit($term)) {
                $inner->orWhere('id', (int) $term);
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function approvedPayment(): HasOne
    {
        return $this->hasOne(PaymentAttempt::class)->where('outcome', 'approved');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /** El pendiente vence a las 24 horas; no necesita una tarea automática ni otra columna. */
    public function paymentExpiresAt(): Carbon
    {
        return $this->created_at->copy()->addHours(24);
    }

    public function paymentExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->paymentExpiresAt());
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** Repartidor asignado al pedido cuando pasa a «En camino». */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_id');
    }

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'cart_revision' => 'integer', 'delivery_lat' => 'decimal:7', 'delivery_lng' => 'decimal:7', 'superseded_at' => 'datetime', 'invoice_issued_at' => 'datetime'];
    }

    /** Solo los estados técnicos pueden cambiar; la información de compra queda intacta. */
    protected static function booted(): void
    {
        static::updating(static function (Order $order): void {
            if ($order->isDirty(['customer_id', 'cart_id', 'cart_revision', 'checkout_key', 'request_hash', 'total', 'billing_name', 'billing_email', 'document_number', 'delivery_phone', 'delivery_address', 'delivery_reference', 'delivery_lat', 'delivery_lng'])) {
                throw new \LogicException('Los datos originales de un pedido no se modifican.');
            }
        });
    }
}
