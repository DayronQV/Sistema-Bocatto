<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Ejecuta las pruebas de acceso en un esquema temporal y simula clientes con tokens separados. */
abstract class TenantTestCase extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $business;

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
            '2026_12_09_000000_add_profile_to_tenants_table.php',
            '2026_12_09_000100_create_platform_admins_table.php',
            '2026_12_09_000200_create_personal_access_tokens_table.php',
            '2026_12_04_191201_add_tenant_fields_to_users_table.php',
            '2026_12_04_222042_add_auth_version_to_users_table.php',
            '2026_12_05_045648_rename_worker_role_to_dispatcher.php',
            '2026_12_08_000100_add_delivery_role_to_users.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        $this->business = Tenant::factory()->create(['name' => 'Negocio de prueba', 'slug' => 'negocio-demo']);
        $this->other = Tenant::factory()->create(['slug' => 'otro-local']);
        $this->administrator = $this->createAccount($this->business, ['role' => 'admin', 'email' => 'admin@example.com']);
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
        foreach (['2026_12_05_012316_create_demo_cards_table.php', '2026_12_05_012322_create_payment_attempts_table.php', '2026_12_05_012333_create_order_status_history_table.php', '2026_12_05_012339_restrict_order_payment_states.php', '2026_12_07_000000_adjust_fulfillment_to_three_states.php', '2026_12_08_000000_add_delivery_location_to_orders.php', '2026_12_08_000200_add_delivery_id_to_orders.php', '2026_12_10_000000_add_invoice_to_orders_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }

    /** Petición a un negocio por su subdominio. */
    protected function requestTo(array &$cookies, Tenant $tenant, string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->requestToHost($cookies, 'http://'.$tenant->slug.'.localhost', $method, $path, $data, $headers);
    }

    /** Petición al dominio central de la plataforma, donde entra el personal de todos los negocios. */
    protected function requestToCentral(array &$cookies, string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->requestToHost($cookies, 'http://localhost', $method, $path, $data, $headers);
    }

    /**
     * Simula un navegador con un token Bearer: `$cookies['token']` guarda el token que entregó el login
     * y se envía en la cabecera Authorization; el cierre de sesión lo descarta.
     */
    private function requestToHost(array &$cookies, string $origin, string $method, string $path, array $data, array $headers): TestResponse
    {
        Auth::forgetGuards();

        if (isset($cookies['token'])) {
            $headers['Authorization'] = 'Bearer '.$cookies['token'];
        }

        $response = $this->json($method, $origin.$path, $data, $headers);

        if (str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            $token = $response->json('meta.token');
            if (is_string($token)) {
                $cookies['token'] = $token;
            }
        }

        if ($method === 'POST' && $response->getStatusCode() === 200 && preg_match('#/(auth|platform)/logout$#', $path) === 1) {
            unset($cookies['token']);
        }

        return $response;
    }

    /**
     * Inicia sesión como lo haría la persona: los clientes por la tienda de su negocio y el personal por el acceso
     * central de la plataforma, que es el único que lo admite.
     */
    protected function loginAs(array &$cookies, User $user, bool $remember = false, ?string $password = null): TestResponse
    {
        $tenant = Tenant::findOrFail($user->tenant_id);
        $credentials = ['email' => $user->email, 'password' => $password ?? $this->password, 'remember' => $remember];

        if (in_array($user->role, User::STAFF_ROLES, true)) {
            return $this->requestToCentral($cookies, 'POST', '/api/auth/login', $credentials + ['business_slug' => $tenant->slug]);
        }

        return $this->requestTo($cookies, $tenant, 'POST', '/api/auth/login', $credentials);
    }
}
