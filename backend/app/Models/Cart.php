<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\CartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conserva la selección de un visitante o cliente, siempre dentro de su negocio. */
#[Fillable(['user_id', 'guest_token_hash', 'revision'])]
class Cart extends Model
{
    /** @use HasFactory<CartFactory> */
    use BelongsToTenant, HasFactory;

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }
}
