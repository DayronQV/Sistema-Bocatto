<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Define los negocios y sus primeras cuentas administrativas con datos de demostración. */
class TenantSeeder extends Seeder
{
    /**
     * Carga datos escritos aquí, sin formularios ni preguntas en la terminal.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Estos datos de demostración solo se cargan en local o testing.');
        }

        DB::transaction(function (): void {
            foreach ($this->businesses() as $business) {
                $this->seedBusiness($business);
            }
        });
    }

    /** Aquí se definen los datos de los negocios que se cargarán. */
    protected function businesses(): array
    {
        return [
            [
                'name' => 'BOCATTO',
                'slug' => 'bocatto',
                'admin' => [
                    'name' => 'Administrador de BOCATTO',
                    'email' => 'admin@bocatto.example',
                    'password' => 'Demo12345!',
                ],
            ],
            [
                'name' => 'Local de demostración',
                'slug' => 'otro-local',
                'admin' => [
                    'name' => 'Administrador del segundo local',
                    'email' => 'admin@otro-local.example',
                    'password' => 'Demo12345!',
                ],
            ],
        ];

    }

    /** Crea cada negocio con su administrador y conserva las cuentas que ya existen. */
    private function seedBusiness(array $business): void
    {
        if (in_array($business['slug'], config('tenancy.reserved_slugs'), true)) {
            throw new RuntimeException('El identificador del negocio está reservado para la plataforma.');
        }

        $tenant = Tenant::firstOrCreate(
            ['slug' => $business['slug']],
            ['name' => $business['name']],
        );

        app(TenantContext::class)->run($tenant, function () use ($tenant, $business): void {
            $admin = $tenant->users()->firstOrNew(['email' => $business['admin']['email']]);

            if ($admin->exists) {
                if ($admin->role !== 'admin') {
                    throw new RuntimeException('El correo inicial ya pertenece a una cuenta sin rol de administrador.');
                }

                return;
            }

            $admin->fill($business['admin']);
            $admin->role = 'admin';
            $admin->is_active = true;

            if ($tenant->users()->save($admin) === false) {
                throw new RuntimeException('No se pudo guardar al administrador del negocio.');
            }
        });
    }
}
