<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Carga los negocios, administradores y menús definidos para la práctica.
     */
    public function run(): void
    {
        $this->call([TenantSeeder::class, CatalogSeeder::class, DemoCardSeeder::class]);
    }
}
