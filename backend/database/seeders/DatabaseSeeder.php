<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Carga los negocios y administradores definidos para la práctica.
     */
    public function run(): void
    {
        $this->call(TenantSeeder::class);
    }
}
