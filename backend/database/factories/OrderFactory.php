<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Order;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    /** Genera datos ficticios dentro del negocio establecido por la prueba. */
    public function definition(): array
    {
        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'customer_id' => User::factory()->state(['role' => 'customer']),
            'cart_id' => fn (array $attributes): int => Cart::factory()->create(['user_id' => $attributes['customer_id'], 'guest_token_hash' => null])->id,
            'cart_revision' => 1, 'checkout_key' => Str::uuid()->toString(), 'request_hash' => hash('sha256', Str::random(32)),
            'payment_status' => 'pending', 'fulfillment_status' => null, 'total' => '8.50',
            'billing_name' => 'Cliente de prueba', 'billing_email' => 'cliente@example.com',
            'document_number' => '0102030405', 'delivery_phone' => '0991234567',
            'delivery_address' => 'Calle Principal y Segunda', 'delivery_reference' => 'Casa de prueba', ];
    }
}
