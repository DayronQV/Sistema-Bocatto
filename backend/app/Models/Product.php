<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EscapesLike;
use Database\Factories\ProductFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Representa un producto; la disponibilidad es manual y no controla existencias. */
#[Fillable(['category_id', 'name', 'description', 'price', 'is_active', 'is_available'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToTenant, EscapesLike, HasFactory;

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Evita relacionar el producto con una categoría de otro negocio. */
    protected static function booted(): void
    {
        static::saving(static function (Product $product): void {
            if (! Category::whereKey($product->category_id)->exists()) {
                throw new AuthorizationException('La categoría no pertenece a este negocio.');
            }
        });
    }

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean', 'is_available' => 'boolean'];
    }

    /** Aplica filtros validados con parámetros, sin aceptar nombres de columnas libres. */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        if (! empty($filters['q'])) {
            $term = self::containsPattern($filters['q']);
            $query->where(fn (Builder $search) => $search->where('name', 'ilike', $term)->orWhere('description', 'ilike', $term));
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        foreach (['min_price' => '>=', 'max_price' => '<='] as $filter => $operator) {
            if (isset($filters[$filter])) {
                $query->where('price', $operator, $filters[$filter]);
            }
        }
        if (array_key_exists('available', $filters)) {
            $query->where('is_available', (bool) $filters['available']);
        }
        match ($filters['sort'] ?? 'name') {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'recent' => $query->orderByDesc('id'),
            default => $query->orderBy('name'),
        };
        $query->orderBy('id');
    }
}
