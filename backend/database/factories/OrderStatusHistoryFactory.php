<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderStatusHistory> */
class OrderStatusHistoryFactory extends Factory
{
    public function definition(): array
    {
        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(), 'order_id' => Order::factory(),
            'actor_id' => fn (array $attributes): int => Order::findOrFail($attributes['order_id'])->customer_id,
            'from_status' => null, 'to_status' => 'preparing'];
    }
}
