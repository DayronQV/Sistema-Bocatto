<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\Cart;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Cart> */
class CartFactory extends Factory
{
    /** Genera datos ficticios dentro del negocio establecido por la prueba. */
    public function definition(): array
    {
        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'user_id' => null, 'guest_token_hash' => hash('sha256', Str::random(64)), 'revision' => 1, ];
    }
}
