<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\PaymentAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un intento es un resultado definitivo; reintentarlo no modifica el registro anterior. */
#[Fillable(['order_id', 'demo_card_id', 'request_key', 'request_digest', 'attempt_number', 'outcome', 'result_code', 'amount'])]
class PaymentAttempt extends Model
{
    /** @use HasFactory<PaymentAttemptFactory> */
    use BelongsToTenant, HasFactory;

    protected $hidden = ['request_key', 'request_digest'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'attempt_number' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(DemoCard::class, 'demo_card_id');
    }

    protected static function booted(): void
    {
        static::updating(static function (PaymentAttempt $attempt): void {
            throw new \LogicException('El resultado original de un pago no se modifica.');
        });
        static::deleting(static function (PaymentAttempt $attempt): void {
            throw new \LogicException('El historial de pagos no se elimina.');
        });
    }
}
