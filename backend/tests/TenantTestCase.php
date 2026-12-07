<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Ejecuta las pruebas de acceso en un esquema temporal y simula navegadores con cookies separadas. */
abstract class TenantTestCase extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $bocatto;

    protected Tenant $other;

    protected User $administrator;

    protected User $otherAdministrator;

    protected string $password = 'ClaveSegura123!';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La autenticación multitenant requiere PostgreSQL.');
        }

        $schema = 'tenant_test_'.Str::lower(Str::random(12));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$schema.'"');
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_12_04_173949_create_tenants_table.php',
            '2026_12_04_191201_add_tenant_fields_to_users_table.php',
            '2026_12_04_222042_add_auth_version_to_users_table.php',
            '2026_12_05_045648_rename_worker_role_to_dispatcher.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        $this->bocatto = Tenant::factory()->create(['name' => 'BOCATTO', 'slug' => 'bocatto']);
        $this->other = Tenant::factory()->create(['slug' => 'otro-local']);
        $this->administrator = $this->createAccount($this->bocatto, ['role' => 'admin', 'email' => 'admin@example.com']);
        $this->otherAdministrator = $this->createAccount($this->other, ['role' => 'admin', 'email' => 'admin@example.com']);
    }

    protected function createAccount(Tenant $tenant, array $attributes = []): User
    {
        return app(TenantContext::class)->run($tenant, fn () => User::factory()->create(array_replace([
            'password' => $this->password,
            'role' => 'customer',
            'is_active' => true,
        ], $attributes))->refresh());
    }

    /** Añade las tablas del catálogo solo a las pruebas que las necesitan. */
    protected function createCatalogTables(): void
    {
        foreach (['2026_12_04_230648_create_categories_table.php', '2026_12_04_230656_create_products_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }

    /** Incorpora las tablas de compras sin modificar los esquemas de las pruebas anteriores. */
    protected function createShoppingTables(): void
    {
        $this->createCatalogTables();
        foreach (['2026_12_05_003842_create_carts_table.php', '2026_12_05_003849_create_cart_items_table.php', '2026_12_05_003855_create_orders_table.php', '2026_12_05_003902_create_order_items_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        foreach (['2026_12_05_012316_create_demo_cards_table.php', '2026_12_05_012322_create_payment_attempts_table.php', '2026_12_05_012333_create_order_status_history_table.php', '2026_12_05_012339_restrict_order_payment_states.php', '2026_12_07_000000_adjust_fulfillment_to_three_states.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }

    /** La sesión en memoria se limpia antes de cargar la cookie de cada navegador simulado. */
    protected function requestTo(array &$cookies, Tenant $tenant, string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        app('session')->driver()->flush();
        $this->defaultCookies = [];
        $this->unencryptedCookies = $cookies;
        $this->withCredentials();

        $response = $this->json($method, 'http://'.$tenant->slug.'.localhost'.$path, $data, $headers);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($cookies[$cookie->getName()]);
            } else {
                $cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    protected function loginAs(array &$cookies, User $user, bool $remember = false, ?string $password = null): TestResponse
    {
        return $this->requestTo($cookies, Tenant::findOrFail($user->tenant_id), 'POST', '/api/auth/login', [
            'email' => $user->email,
            'password' => $password ?? $this->password,
            'remember' => $remember,
        ]);
    }
}
