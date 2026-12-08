<?php

namespace Tests\Feature;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class AuthenticationTest extends TenantTestCase
{
    public function test_api_is_stateless_and_sets_no_session_or_cookie(): void
    {
        $cookies = [];
        $response = $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->assertSame([], $response->headers->getCookies());
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/csrf')->assertNotFound();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_login_issues_a_sanctum_token_bound_to_the_business(): void
    {
        $cookies = [];
        $response = $this->loginAs($cookies, $this->administrator)->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('meta.token_type', 'Bearer')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.auth_version');

        $plain = $response->json('meta.token');
        $this->assertMatchesRegularExpression('/^\d+\|bct_/', $plain);
        $stored = DB::table('personal_access_tokens')->first();
        $this->assertSame($this->business->id, $stored->tenant_id);
        $this->assertSame(User::class, $stored->tokenable_type);
        $this->assertSame($this->administrator->id, $stored->tokenable_id);
        $this->assertSame(['role:admin'], json_decode($stored->abilities, true));
        $this->assertNotSame($plain, $stored->token, 'Solo se guarda el hash del token.');
        $this->assertEqualsWithDelta(now()->addMinutes(480)->timestamp, strtotime($stored->expires_at), 60);

        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->administrator->id);
    }

    public function test_remember_issues_a_longer_lived_token(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator, remember: true)->assertOk();

        $expires = strtotime(DB::table('personal_access_tokens')->value('expires_at'));
        $this->assertGreaterThan(time() + 28 * 86400, $expires);
    }

    public function test_token_is_rejected_when_missing_malformed_expired_or_revoked(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $token = $cookies['token'];

        $none = [];
        $this->requestTo($none, $this->business, 'GET', '/api/auth/me')->assertUnauthorized()
            ->assertJsonPath('message', 'Debes iniciar sesión para continuar.');
        $garbage = ['token' => '12345|no-es-un-token'];
        $this->requestTo($garbage, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();

        DB::table('personal_access_tokens')->update(['expires_at' => now()->subMinute()]);
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();

        DB::table('personal_access_tokens')->update(['expires_at' => now()->addHour()]);
        $cookies = ['token' => $token];
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertOk();
        $this->administrator->forceFill(['auth_version' => $this->administrator->auth_version + 1]);
        app(TenantContext::class)->run($this->business, fn () => $this->administrator->save());
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_invalid_credentials_do_not_authenticate(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator, password: 'ClaveIncorrecta123!')
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_equal_emails_have_independent_credentials_in_each_business(): void
    {
        app(TenantContext::class)->run($this->other, function (): void {
            $this->otherAdministrator->password = 'OtraClaveSegura123!';
            $this->otherAdministrator->save();
        });
        $first = [];
        $second = [];

        $this->loginAs($first, $this->administrator, password: 'OtraClaveSegura123!')->assertUnprocessable();
        $this->loginAs($first, $this->administrator)->assertOk();
        $this->loginAs($second, $this->otherAdministrator, password: 'OtraClaveSegura123!')->assertOk();

        $this->requestTo($first, $this->business, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->administrator->id);
        $this->requestTo($second, $this->other, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->otherAdministrator->id);
    }

    public function test_token_cannot_authenticate_in_another_business(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->other, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_logout_revokes_the_token_so_it_cannot_be_replayed(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator, remember: true)->assertOk();
        $replay = $cookies;
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/logout')->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->requestTo($replay, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    #[TestWith(['admin'])]
    #[TestWith(['dispatcher'])]
    #[TestWith(['delivery'])]
    public function test_staff_cannot_log_in_from_the_store_and_must_use_the_central_access(string $role): void
    {
        $staff = $this->createAccount($this->business, ['role' => $role, 'email' => 'personal@example.com']);
        $cookies = [];

        // Con la contraseña correcta se le indica a dónde ir, y no se emite ningún token.
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/login', ['email' => $staff->email, 'password' => $this->password])
            ->assertUnprocessable()->assertJsonValidationErrors(['role']);
        $this->assertArrayNotHasKey('token', $cookies);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Con una contraseña incorrecta no se revela que el correo es del personal.
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/login', ['email' => $staff->email, 'password' => 'incorrecta123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email'])->assertJsonMissingValidationErrors(['role']);

        // El acceso central sigue admitiéndolo.
        $this->requestToCentral($cookies, 'POST', '/api/auth/login', ['email' => $staff->email, 'password' => $this->password, 'business_slug' => $this->business->slug])
            ->assertOk()->assertJsonPath('data.role', $role);
    }

    public function test_customers_still_log_in_from_the_store(): void
    {
        $customer = $this->createAccount($this->business, ['role' => 'customer', 'email' => 'cliente@example.com']);
        $cookies = [];

        $this->loginAs($cookies, $customer)->assertOk()->assertJsonPath('data.role', 'customer');
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $user = $this->createAccount($this->business, ['is_active' => false]);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertUnprocessable();
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_password_change_requires_current_password_and_revokes_other_tokens(): void
    {
        $first = [];
        $second = [];
        $this->loginAs($first, $this->administrator)->assertOk();
        $this->loginAs($second, $this->administrator)->assertOk();

        $this->requestTo($first, $this->business, 'PUT', '/api/auth/password', [
            'current_password' => 'Incorrecta123!',
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->requestTo($first, $this->business, 'PUT', '/api/auth/password', [
            'current_password' => $this->password,
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
        ])->assertOk();

        $this->requestTo($first, $this->business, 'GET', '/api/auth/me')->assertOk();
        $this->requestTo($second, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
        $fresh = [];
        $this->loginAs($fresh, $this->administrator, password: 'NuevaClaveSegura123!')->assertOk();
    }

    public function test_registration_creates_only_an_active_customer_and_authenticates_it(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/register', $this->registration([
            'name' => ' Ana Pérez ',
            'email' => ' ANA@EXAMPLE.COM ',
        ]))->assertCreated()->assertJsonPath('data.role', 'customer')
            ->assertJsonPath('data.name', 'Ana Pérez')->assertJsonPath('data.email', 'ana@example.com');

        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.role', 'customer');
        $this->assertDatabaseHas('users', ['email' => 'ana@example.com', 'tenant_id' => $this->business->id, 'role' => 'customer']);
    }

    public function test_customer_email_can_repeat_between_businesses_but_not_within_one(): void
    {
        $first = [];
        $second = [];
        $duplicate = [];
        $this->requestTo($first, $this->business, 'POST', '/api/auth/register', $this->registration())->assertCreated();
        $this->requestTo($second, $this->other, 'POST', '/api/auth/register', $this->registration())->assertCreated();
        $this->requestTo($duplicate, $this->business, 'POST', '/api/auth/register', $this->registration([
            'email' => ' CLIENTE@EXAMPLE.COM ',
        ]))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(2, DB::table('users')->where('email', 'cliente@example.com')->count());
    }

    #[TestWith(['role', 'admin'])]
    #[TestWith(['tenant_id', 999])]
    #[TestWith(['is_active', false])]
    #[TestWith(['auth_version', 9])]
    public function test_public_registration_rejects_privileged_fields(string $field, mixed $value): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/register', $this->registration([$field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_login_is_rate_limited(): void
    {
        $cookies = [];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->loginAs($cookies, $this->administrator, password: 'Incorrecta123!')->assertUnprocessable();
        }

        $this->loginAs($cookies, $this->administrator)->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_cross_origin_requests_do_not_receive_cors_permission(): void
    {
        $cookies = [];
        $response = $this->requestTo($cookies, $this->business, 'OPTIONS', '/api/auth/login', [], [
            'Origin' => 'https://otro-sitio.example',
            'Access-Control-Request-Method' => 'POST',
        ]);
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_public_recovery_and_business_registration_are_not_exposed(): void
    {
        foreach (['/api/auth/forgot-password', '/api/auth/reset-password', '/api/tenants'] as $path) {
            $cookies = [];
            $this->requestTo($cookies, $this->business, 'POST', $path)->assertNotFound();
        }
    }

    public function test_administrative_password_reset_is_not_available_even_to_administrators(): void
    {
        $target = $this->createAccount($this->business);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->business, 'POST', '/api/admin/password-resets', [
            'email' => $target->email,
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
            'current_password' => $this->password,
        ])->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $target->id, 'password' => $target->password]);
    }

    #[TestWith([['invalid']])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'])]
    #[TestWith(["invalid\0password"])]
    public function test_invalid_current_password_input_is_rejected_without_changing_accounts(mixed $value): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $data = [
            'current_password' => $value,
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
        ];

        $this->requestTo($cookies, $this->business, 'PUT', '/api/auth/password', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')->assertOk();
    }

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Cliente de prueba',
            'email' => 'cliente@example.com',
            'password' => $this->password,
            'password_confirmation' => $this->password,
        ], $overrides);
    }
}
