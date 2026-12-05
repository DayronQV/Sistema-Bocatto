<?php

namespace Database\Factories;

use App\Models\DemoCard;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<DemoCard> */
class DemoCardFactory extends Factory
{
    /** Crea una tarjeta completamente ficticia para comprobar el simulador. */
    public function definition(): array
    {
        $number = '900000000000'.fake()->unique()->numerify('####');

        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'number_digest' => DemoCard::digest($number), 'last_four' => substr($number, -4),
            'holder_name' => 'CLIENTE DE PRUEBA', 'expires_on' => '2035-12-31',
            'cvv_hash' => Hash::make('123'), 'balance' => '100.00', 'is_active' => true];
    }
}
