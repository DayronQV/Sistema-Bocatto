<?php

namespace Database\Factories;

use App\Models\Category;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'name' => fake()->words(2, true),
            'is_active' => true,
        ];
    }
}
