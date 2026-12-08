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
        $this->runMigrations();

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

    /**
     * Ejecuta TODAS las migraciones del proyecto, en su orden real, dentro del esquema temporal: así las pruebas
     * ven el mismo esquema que producción (incluidos los índices) sin listar migraciones a mano.
     */
    private function runMigrations(): void
    {
        $files = glob(database_path('migrations/*.php'));
        sort($files);

        foreach ($files as $file) {
            (require $file)->up();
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
