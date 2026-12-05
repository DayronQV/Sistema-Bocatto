<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrderStatusHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conserva cada paso de atención con la cuenta responsable y su fecha. */
#[Fillable(['order_id', 'actor_id', 'from_status', 'to_status'])]
class OrderStatusHistory extends Model
{
    /** @use HasFactory<OrderStatusHistoryFactory> */
    use BelongsToTenant, HasFactory;

    protected $table = 'order_status_history';

    public const UPDATED_AT = null;

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::updating(static function (OrderStatusHistory $entry): void {
            throw new \LogicException('El historial de atención no se modifica.');
        });
        static::deleting(static function (OrderStatusHistory $entry): void {
            throw new \LogicException('El historial de atención no se elimina.');
        });
    }
}
