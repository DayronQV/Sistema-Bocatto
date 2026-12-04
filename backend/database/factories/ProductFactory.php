<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    /** Genera productos ficticios dentro del contexto del negocio de la prueba. */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'category_id' => Category::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'price' => fake()->randomFloat(2, 1, 30),
            'is_active' => true,
            'is_available' => true,
        ];
    }
}
