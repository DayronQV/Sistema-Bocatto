<?php

namespace Database\Seeders;

use App\Models\PlatformAdmin;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Contraseña de desarrollo; fuera de local se exige PLATFORM_ADMIN_PASSWORD. */
    private const LOCAL_PASSWORD = 'Bocatto#Admin2026';

    /**
     * BOCATTO es la plataforma: se crea el superadministrador, quien registra los negocios desde su panel.
     * Solo en local se carga además el negocio de demostración «Fast Food»: su cuenta, catálogo e imágenes
     * (FastFoodSeeder) y su operación completa con personal, clientes y pedidos (FastFoodOperationSeeder).
     * En cualquier otro entorno no se precargan negocios ni catálogos.
     */
    public function run(): void
    {
        $password = config('platform.admin.password') ?: (app()->environment('local') ? self::LOCAL_PASSWORD : null);

        if ($password === null) {
            $this->command?->warn('Define PLATFORM_ADMIN_PASSWORD para crear el superadministrador.');
        } else {
            $admin = PlatformAdmin::query()->firstOrNew(['email' => config('platform.admin.email')]);
            $admin->name = config('platform.admin.name');
            $admin->password = $password;
            $admin->is_active = true;
            $admin->save();
        }

        if (app()->environment('local')) {
            $this->call(FastFoodOperationSeeder::class);
        }
    }
}
