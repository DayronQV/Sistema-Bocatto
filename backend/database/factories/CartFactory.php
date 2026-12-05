<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cart> */
class CartFactory extends Factory
{
    /** Genera datos ficticios dentro del negocio establecido por la prueba. */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'user_id' => User::factory()->state(['role' => 'customer', 'is_active' => true]),
            'revision' => 1,
        ];
    }
}
