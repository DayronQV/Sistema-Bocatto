<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CartItem> */
class CartItemFactory extends Factory
{
    /** Genera datos ficticios dentro del negocio establecido por la prueba. */
    public function definition(): array
    {
        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'cart_id' => Cart::factory(), 'product_id' => Product::factory(), 'quantity' => 1, ];
    }
}
