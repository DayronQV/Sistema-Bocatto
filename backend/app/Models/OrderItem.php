<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EscapesLike;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Es una copia del producto, precio y cantidad que el cliente confirmó. */
#[Fillable(['order_id', 'product_id', 'product_name', 'unit_price', 'quantity'])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use BelongsToTenant, EscapesLike, HasFactory;

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'quantity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new \LogicException('Los detalles de un pedido no se modifican.'));
        static::deleting(static fn () => throw new \LogicException('Los detalles de un pedido no se eliminan.'));
    }
}
