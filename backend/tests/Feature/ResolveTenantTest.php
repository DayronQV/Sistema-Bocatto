<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveTenant;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ResolveTenantTest extends TestCase
{
    use DatabaseTransactions;

    /** Crea negocios ficticios en un esquema que se revierte al terminar cada prueba. */
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Las migraciones de negocios requieren PostgreSQL.');
        }

        $schema = 'resolve_tenant_test_'.Str::lower(Str::random(12));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$schema.'"');
        (require database_path('migrations/2026_12_04_173949_create_tenants_table.php'))->up();

        config()->set('tenancy.base_domain', 'localhost');
        config()->set('tenancy.central_domains', ['localhost', '127.0.0.1']);
    }

    #[TestWith(['bocatto.localhost'])]
    #[TestWith(['bocatto.localhost:8000'])]
    #[TestWith(['BOCATTO.LOCALHOST:5173'])]
    public function test_business_is_identified_by_host(string $host): void
    {
        Tenant::factory()->create(['name' => 'BOCATTO', 'slug' => 'bocatto']);

        $this->getJson('http://'.$host.'/api/tenant')
            ->assertOk()
            ->assertExactJson(['data' => ['name' => 'BOCATTO', 'slug' => 'bocatto']]);
    }

    #[TestWith(['localhost'])]
    #[TestWith(['127.0.0.1'])]
    #[TestWith(['desconocido.localhost'])]
    #[TestWith(['bocatto.localhost.evil.test'])]
    #[TestWith(['bocatto.evillocalhost'])]
    #[TestWith(['otro.bocatto.localhost'])]
    #[TestWith(['-bocatto.localhost'])]
    #[TestWith(['bocatto--otro.localhost'])]
    public function test_unknown_or_invalid_host_is_rejected_as_json(string $host): void
    {
        Tenant::factory()->create(['slug' => 'bocatto']);

        $this->get('http://'.$host.'/api/tenant', ['Accept' => 'text/html'])
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Negocio no encontrado.');
    }

    #[TestWith(['www'])]
    #[TestWith(['api'])]
    #[TestWith(['admin'])]
    #[TestWith(['app'])]
    public function test_reserved_subdomains_are_rejected_even_if_stored(string $slug): void
    {
        Tenant::factory()->create(['slug' => $slug]);

        $this->getJson('http://'.$slug.'.localhost/api/tenant')->assertNotFound();
    }

    public function test_browser_cannot_override_the_business_with_parameters_or_headers(): void
    {
        Tenant::factory()->create(['name' => 'BOCATTO', 'slug' => 'bocatto']);
        $other = Tenant::factory()->create(['slug' => 'otro-local']);

        $this->getJson('http://bocatto.localhost/api/tenant?tenant_id='.$other->id.'&tenant=otro-local', [
            'X-Tenant-ID' => (string) $other->id,
            'X-Forwarded-Host' => 'otro-local.localhost',
        ])->assertOk()->assertExactJson([
            'data' => ['name' => 'BOCATTO', 'slug' => 'bocatto'],
        ]);
    }

    public function test_consecutive_requests_resolve_their_own_business(): void
    {
        Tenant::factory()->create(['name' => 'BOCATTO', 'slug' => 'bocatto']);
        Tenant::factory()->create(['name' => 'Otro Local', 'slug' => 'otro-local']);

        $this->getJson('http://bocatto.localhost/api/tenant')->assertJsonPath('data.name', 'BOCATTO');
        $this->getJson('http://otro-local.localhost/api/tenant')->assertJsonPath('data.name', 'Otro Local');
        $this->getJson('http://desconocido.localhost/api/tenant')->assertNotFound();
    }

    public function test_context_is_available_during_request_and_removed_after_response(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'bocatto']);
        $request = Request::create('http://bocatto.localhost/api/tenant');

        app(ResolveTenant::class)->handle($request, function (Request $request) use ($tenant) {
            $this->assertTrue($request->attributes->get('tenant')->is($tenant));

            return response()->json(['ok' => true]);
        });

        $this->assertFalse($request->attributes->has('tenant'));
    }

    public function test_context_is_removed_even_if_the_route_throws_an_exception(): void
    {
        Tenant::factory()->create(['slug' => 'bocatto']);
        $request = Request::create('http://bocatto.localhost/api/tenant');
        $this->expectException(RuntimeException::class);

        try {
            app(ResolveTenant::class)->handle($request, function () {
                throw new RuntimeException('Error de prueba.');
            });
        } finally {
            $this->assertFalse($request->attributes->has('tenant'));
        }
    }

    public function test_invalid_host_cannot_keep_a_previous_business_context(): void
    {
        $request = Request::create('http://desconocido.localhost/api/tenant');
        $request->attributes->set('tenant', Tenant::factory()->create());
        $this->expectException(HttpException::class);

        try {
            app(ResolveTenant::class)->handle($request, fn () => response()->json(['ok' => true]));
        } finally {
            $this->assertFalse($request->attributes->has('tenant'));
        }
    }

    public function test_public_status_stays_available_without_a_business(): void
    {
        $this->getJson('http://localhost/api/status')->assertOk()->assertJsonPath('data.status', 'ok');
    }

    public function test_resolution_uses_the_configured_base_domain(): void
    {
        config()->set('tenancy.base_domain', 'comida.test');
        config()->set('tenancy.central_domains', ['comida.test']);
        Tenant::factory()->create(['slug' => 'bocatto']);

        $this->getJson('http://bocatto.comida.test/api/tenant')->assertOk()->assertJsonPath('data.slug', 'bocatto');
        $this->getJson('http://bocatto.localhost/api/tenant')->assertNotFound();
    }
}
