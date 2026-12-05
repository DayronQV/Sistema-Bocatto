<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class TenantSeederTest extends TestCase
{
    use DatabaseTransactions;

    /** Comprueba la carga inicial en un esquema temporal, sin alterar los datos de desarrollo. */
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La carga inicial de negocios requiere PostgreSQL.');
        }

        $schema = 'tenant_seeder_test_'.Str::lower(Str::random(12));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$schema.'"');
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_12_04_173949_create_tenants_table.php'))->up();
        (require database_path('migrations/2026_12_04_191201_add_tenant_fields_to_users_table.php'))->up();
        (require database_path('migrations/2026_12_04_230648_create_categories_table.php'))->up();
        (require database_path('migrations/2026_12_04_230656_create_products_table.php'))->up();
        (require database_path('migrations/2026_12_05_012316_create_demo_cards_table.php'))->up();
        Storage::fake('local');
    }

    public function test_default_seeder_loads_two_businesses_with_their_administrators_without_questions(): void
    {
        $this->artisan('db:seed', [
            '--class' => DatabaseSeeder::class,
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertDatabaseCount('tenants', 2);
        $this->assertDatabaseCount('users', 2);

        foreach ([
            'bocatto' => 'admin@bocatto.example',
            'otro-local' => 'admin@otro-local.example',
        ] as $slug => $email) {
            $tenant = Tenant::where('slug', $slug)->sole();
            $admin = app(TenantContext::class)->run($tenant, fn () => $tenant->users()->sole());
            $this->assertSame($email, $admin->email);
            $this->assertSame('admin', $admin->role);
            $this->assertTrue($admin->is_active);
            $this->assertTrue(Hash::check('Demo12345!', $admin->password));
        }
    }

    public function test_repeating_seed_does_not_duplicate_records_or_reset_passwords(): void
    {
        app(DatabaseSeeder::class)->run();
        $before = DB::table('users')->orderBy('id')->pluck('password', 'id')->all();

        app(DatabaseSeeder::class)->run();

        $this->assertDatabaseCount('tenants', 2);
        $this->assertSame($before, DB::table('users')->orderBy('id')->pluck('password', 'id')->all());
    }

    public function test_existing_administrator_changes_are_preserved(): void
    {
        app(TenantSeeder::class)->run();
        $tenant = Tenant::where('slug', 'bocatto')->sole();
        app(TenantContext::class)->set($tenant);
        $tenant->update(['name' => 'Nombre actualizado']);
        $admin = $tenant->users()->sole();
        $admin->name = 'Nombre del dueño';
        $admin->password = 'NuevaClaveDelDueño123!';
        $admin->is_active = false;
        $admin->save();

        app(TenantSeeder::class)->run();

        $this->assertSame('Nombre actualizado', $tenant->fresh()->name);
        $this->assertSame('Nombre del dueño', $admin->fresh()->name);
        $this->assertFalse($admin->fresh()->is_active);
        $this->assertTrue(Hash::check('NuevaClaveDelDueño123!', $admin->fresh()->password));
    }

    public function test_initial_email_cannot_escalate_an_existing_customer_to_administrator(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'bocatto']);
        app(TenantContext::class)->set($tenant);
        $customer = User::factory()->for($tenant)->create([
            'email' => 'admin@bocatto.example',
            'role' => 'customer',
        ]);
        $this->expectException(RuntimeException::class);

        try {
            app(TenantSeeder::class)->run();
        } finally {
            $this->assertSame('customer', $customer->fresh()->role);
            $this->assertDatabaseCount('tenants', 1);
            $this->assertDatabaseCount('users', 1);
        }
    }

    public function test_failure_in_second_administrator_rolls_back_the_whole_initial_load(): void
    {
        User::creating(function (User $user): void {
            if ($user->email === 'admin@otro-local.example') {
                throw new RuntimeException('Fallo de prueba al guardar el segundo administrador.');
            }
        });
        $this->expectException(RuntimeException::class);

        try {
            app(DatabaseSeeder::class)->run();
        } finally {
            $this->assertDatabaseCount('tenants', 0);
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_cancelled_administrator_save_does_not_leave_an_incomplete_business(): void
    {
        User::creating(fn (): bool => false);
        $this->expectException(RuntimeException::class);

        try {
            app(TenantSeeder::class)->run();
        } finally {
            $this->assertDatabaseCount('tenants', 0);
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_reserved_slug_is_rejected_before_loading_businesses(): void
    {
        config()->set('tenancy.reserved_slugs', ['bocatto']);
        $this->expectException(RuntimeException::class);

        try {
            app(TenantSeeder::class)->run();
        } finally {
            $this->assertDatabaseCount('tenants', 0);
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_demo_credentials_are_not_seeded_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->expectException(RuntimeException::class);

        try {
            app(TenantSeeder::class)->run();
        } finally {
            $this->assertDatabaseCount('tenants', 0);
            $this->assertDatabaseCount('users', 0);
        }
    }

    #[TestWith(['localhost'])]
    #[TestWith(['bocatto.localhost'])]
    public function test_initial_business_registration_is_not_exposed_as_a_public_endpoint(string $host): void
    {
        $this->postJson('http://'.$host.'/api/tenants', [
            'name' => 'Intento de alta pública',
            'slug' => 'intento-publico',
        ])->assertNotFound();

        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('users', 0);
    }
}
