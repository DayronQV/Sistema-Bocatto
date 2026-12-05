<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderItem> */
class OrderItemFactory extends Factory
{
    /** Genera datos ficticios dentro del negocio establecido por la prueba. */
    public function definition(): array
    {
        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'order_id' => Order::factory(), 'product_id' => Product::factory(),
            'product_name' => 'Pizza de prueba', 'unit_price' => '8.50', 'quantity' => 1, ];
    }
}
