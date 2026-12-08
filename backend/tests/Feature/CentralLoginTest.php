<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class CentralLoginTest extends TenantTestCase
{
    private const WRONG_CREDENTIALS = 'El correo o la contraseña no son correctos.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
    }

    public function test_business_owner_logs_in_from_the_central_domain_and_works_only_on_their_business(): void
    {
        $owner = $this->createAccount($this->business, ['role' => 'admin', 'email' => 'dueno@example.com']);
        $this->createCategory($this->other, 'Categoría ajena');
        $cookies = [];

        $this->loginCentral($cookies, 'dueno@example.com')->assertOk()
            ->assertJsonPath('data.id', $owner->id)->assertJsonPath('data.role', 'admin');
        $this->requestToCentral($cookies, 'GET', '/api/auth/me')->assertOk()->assertJsonPath('data.email', 'dueno@example.com');
        $this->requestToCentral($cookies, 'GET', '/api/auth/business')->assertOk()
            ->assertJsonPath('data.slug', $this->business->slug)->assertJsonPath('data.name', $this->business->name);

        $this->requestToCentral($cookies, 'POST', '/api/admin/categories', ['name' => 'Hamburguesas'])->assertCreated();
        $this->assertDatabaseHas('categories', ['name' => 'Hamburguesas', 'tenant_id' => $this->business->id]);
        $this->requestToCentral($cookies, 'GET', '/api/admin/categories')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Hamburguesas')
            ->assertDontSee('Categoría ajena');
    }

    #[TestWith(['dispatcher'])]
    #[TestWith(['delivery'])]
    public function test_other_staff_roles_log_in_but_keep_their_own_permissions(string $role): void
    {
        $this->createAccount($this->business, ['role' => $role, 'email' => 'personal@example.com']);
        $cookies = [];

        $this->loginCentral($cookies, 'personal@example.com')->assertOk()->assertJsonPath('data.role', $role);
        $this->requestToCentral($cookies, 'GET', '/api/admin/categories')->assertForbidden();
        $this->requestToCentral($cookies, 'GET', $role === 'delivery' ? '/api/delivery/orders' : '/api/fulfillment/orders')->assertOk();
        $this->requestToCentral($cookies, 'GET', $role === 'delivery' ? '/api/fulfillment/orders' : '/api/delivery/orders')->assertForbidden();
    }

    public function test_wrong_password_and_unknown_email_get_the_same_answer(): void
    {
        $cookies = [];

        $wrongPassword = $this->loginCentral($cookies, 'admin@example.com', 'OtraClave123!', 'negocio-demo');
        $unknownEmail = $this->loginCentral($cookies, 'nadie@example.com');

        foreach ([$wrongPassword, $unknownEmail] as $response) {
            $response->assertUnprocessable()->assertJsonPath('errors.email.0', self::WRONG_CREDENTIALS);
        }
        $this->requestToCentral($cookies, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_customers_and_inactive_staff_cannot_enter_through_the_central_domain(): void
    {
        $this->createAccount($this->business, ['role' => 'customer', 'email' => 'cliente@example.com']);
        $this->createAccount($this->business, ['role' => 'dispatcher', 'email' => 'inactivo@example.com', 'is_active' => false]);
        $cookies = [];

        foreach (['cliente@example.com', 'inactivo@example.com'] as $email) {
            $this->loginCentral($cookies, $email)->assertUnprocessable()
                ->assertJsonPath('errors.email.0', self::WRONG_CREDENTIALS);
        }
        $this->requestToCentral($cookies, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_same_email_in_two_businesses_requires_the_business_code(): void
    {
        // admin@example.com existe, con la misma clave, en los dos negocios de prueba.
        $cookies = [];
        $this->loginCentral($cookies, 'admin@example.com')->assertUnprocessable()->assertJsonValidationErrors(['business_slug']);
        $this->requestToCentral($cookies, 'GET', '/api/auth/me')->assertUnauthorized();

        $this->loginCentral($cookies, 'admin@example.com', slug: 'otro-local')->assertOk()
            ->assertJsonPath('data.id', $this->otherAdministrator->id);
        $this->requestToCentral($cookies, 'GET', '/api/auth/business')->assertJsonPath('data.slug', 'otro-local');

        $other = [];
        $this->loginCentral($other, 'admin@example.com', slug: 'negocio-demo')->assertOk()
            ->assertJsonPath('data.id', $this->administrator->id);

        // Un código inexistente no revela nada: se responde como credenciales incorrectas.
        $none = [];
        $this->loginCentral($none, 'admin@example.com', slug: 'no-existe')->assertUnprocessable()
            ->assertJsonPath('errors.email.0', self::WRONG_CREDENTIALS);
    }

    public function test_browser_cannot_switch_the_business_of_an_active_session(): void
    {
        $this->createCategory($this->other, 'Categoría ajena');
        $cookies = [];
        $this->loginCentral($cookies, 'admin@example.com', slug: 'negocio-demo')->assertOk();

        $forged = ['X-Tenant' => 'otro-local', 'X-Tenant-Id' => (string) $this->other->id];
        $this->requestToCentral($cookies, 'GET', '/api/auth/business?tenant_id='.$this->other->id.'&tenant=otro-local', [], $forged)
            ->assertOk()->assertJsonPath('data.slug', 'negocio-demo');
        $this->requestToCentral($cookies, 'POST', '/api/admin/categories', ['name' => 'Nueva', 'tenant_id' => $this->other->id], $forged)
            ->assertUnprocessable();
        $this->requestToCentral($cookies, 'GET', '/api/admin/categories', [], $forged)->assertOk()->assertDontSee('Categoría ajena');
    }

    public function test_guests_and_closed_sessions_are_rejected_and_logout_clears_the_business(): void
    {
        $guest = [];
        foreach (['/api/auth/me', '/api/auth/business', '/api/admin/categories', '/api/fulfillment/orders', '/api/delivery/orders'] as $path) {
            $this->requestToCentral($guest, 'GET', $path)->assertUnauthorized();
        }

        $cookies = [];
        $this->loginCentral($cookies, 'admin@example.com', slug: 'negocio-demo')->assertOk();
        $this->requestToCentral($cookies, 'POST', '/api/auth/logout')->assertOk();
        $this->requestToCentral($cookies, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->requestToCentral($cookies, 'GET', '/api/admin/categories')->assertUnauthorized();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_central_domain_has_no_registration_or_customer_routes(): void
    {
        $cookies = [];
        $this->requestToCentral($cookies, 'POST', '/api/auth/register', [
            'name' => 'Intruso', 'email' => 'intruso@example.com', 'password' => $this->password, 'password_confirmation' => $this->password,
        ])->assertNotFound();
        $this->requestToCentral($cookies, 'GET', '/api/tenant')->assertNotFound();

        $this->loginCentral($cookies, 'admin@example.com', slug: 'negocio-demo')->assertOk();
        foreach (['/api/catalog/products', '/api/cart', '/api/orders'] as $path) {
            $this->requestToCentral($cookies, 'GET', $path)->assertNotFound();
        }
    }

    public function test_repeated_failures_are_throttled_without_a_business(): void
    {
        $cookies = [];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->loginCentral($cookies, 'admin@example.com', 'ClaveIncorrecta1!', 'negocio-demo')->assertUnprocessable();
        }

        $this->loginCentral($cookies, 'admin@example.com', 'ClaveIncorrecta1!', 'negocio-demo')->assertTooManyRequests();
    }

    private function loginCentral(array &$cookies, string $email, ?string $password = null, ?string $slug = null): TestResponse
    {
        return $this->requestToCentral($cookies, 'POST', '/api/auth/login', array_filter([
            'email' => $email,
            'password' => $password ?? $this->password,
            'business_slug' => $slug,
        ], fn ($value) => $value !== null));
    }

    private function createCategory(Tenant $tenant, string $name): Category
    {
        return app(TenantContext::class)->run($tenant, fn () => Category::factory()->create(['name' => $name]));
    }
}
