<?php

namespace Tests\Feature;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class AuthenticationTest extends TenantTestCase
{
    public function test_csrf_starts_a_host_only_httponly_session(): void
    {
        $cookies = [];
        $response = $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/csrf')
            ->assertOk()->assertJsonStructure(['data' => ['csrf_token']]);
        $session = collect($response->headers->getCookies())->first(
            fn ($cookie) => $cookie->getName() === config('session.cookie')
        );

        $this->assertNotNull($session);
        $this->assertTrue($session->isHttpOnly());
        $this->assertNull($session->getDomain());
        $this->assertSame('lax', $session->getSameSite());
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_login_persists_session_and_renews_its_identifier(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/csrf')->assertOk();
        $previous = app('session')->driver()->getId();

        $this->loginAs($cookies, $this->administrator)->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.auth_version');

        $this->assertNotSame($previous, app('session')->driver()->getId());
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->administrator->id);
    }

    public function test_invalid_credentials_do_not_authenticate(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator, password: 'ClaveIncorrecta123!')
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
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

        $this->requestTo($first, $this->bocatto, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->administrator->id);
        $this->requestTo($second, $this->other, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->otherAdministrator->id);
    }

    public function test_replayed_session_cookie_cannot_authenticate_in_another_business(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->other, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_remember_cookie_is_valid_only_for_its_business(): void
    {
        $cookies = [];
        $response = $this->loginAs($cookies, $this->administrator, remember: true)->assertOk();
        $remember = collect($response->headers->getCookies())->first(
            fn ($cookie) => str_starts_with($cookie->getName(), 'remember_')
        );
        $this->assertNotNull($remember);
        $this->assertGreaterThan(time() + 28 * 86400, $remember->getExpiresTime());

        $original = [$remember->getName() => $remember->getValue()];
        $foreign = $original;
        $this->requestTo($foreign, $this->other, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->requestTo($original, $this->bocatto, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $this->administrator->id);
    }

    public function test_logout_invalidates_session_and_remember_cookie_replays(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator, remember: true)->assertOk();
        $replay = $cookies;
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/auth/logout')->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->requestTo($replay, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $user = $this->createAccount($this->bocatto, ['is_active' => false]);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertUnprocessable();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_password_change_requires_current_password_and_revokes_other_sessions(): void
    {
        $first = [];
        $second = [];
        $this->loginAs($first, $this->administrator)->assertOk();
        $this->loginAs($second, $this->administrator)->assertOk();

        $this->requestTo($first, $this->bocatto, 'PUT', '/api/auth/password', [
            'current_password' => 'Incorrecta123!',
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->requestTo($first, $this->bocatto, 'PUT', '/api/auth/password', [
            'current_password' => $this->password,
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
        ])->assertOk();

        $this->requestTo($first, $this->bocatto, 'GET', '/api/auth/me')->assertOk();
        $this->requestTo($second, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
        $fresh = [];
        $this->loginAs($fresh, $this->administrator, password: 'NuevaClaveSegura123!')->assertOk();
    }

    public function test_registration_creates_only_an_active_customer_and_authenticates_it(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/auth/register', $this->registration([
            'name' => ' Ana Pérez ',
            'email' => ' ANA@EXAMPLE.COM ',
        ]))->assertCreated()->assertJsonPath('data.role', 'customer')
            ->assertJsonPath('data.name', 'Ana Pérez')->assertJsonPath('data.email', 'ana@example.com');

        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.role', 'customer');
        $this->assertDatabaseHas('users', ['email' => 'ana@example.com', 'tenant_id' => $this->bocatto->id, 'role' => 'customer']);
    }

    public function test_customer_email_can_repeat_between_businesses_but_not_within_one(): void
    {
        $first = [];
        $second = [];
        $duplicate = [];
        $this->requestTo($first, $this->bocatto, 'POST', '/api/auth/register', $this->registration())->assertCreated();
        $this->requestTo($second, $this->other, 'POST', '/api/auth/register', $this->registration())->assertCreated();
        $this->requestTo($duplicate, $this->bocatto, 'POST', '/api/auth/register', $this->registration([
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
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/auth/register', $this->registration([$field => $value]))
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

    public function test_csrf_is_required_outside_test_mode_and_valid_token_allows_login(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $cookies = [];
        $csrf = $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/csrf')->assertOk()->json('data.csrf_token');

        $this->loginAs($cookies, $this->administrator)->assertStatus(419);
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/auth/login', [
            'email' => $this->administrator->email,
            'password' => $this->password,
        ], ['X-CSRF-TOKEN' => $csrf])->assertOk();
    }

    public function test_cross_origin_requests_do_not_receive_cors_permission(): void
    {
        $cookies = [];
        $response = $this->requestTo($cookies, $this->bocatto, 'OPTIONS', '/api/auth/login', [], [
            'Origin' => 'https://otro-sitio.example',
            'Access-Control-Request-Method' => 'POST',
        ]);
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_public_recovery_and_business_registration_are_not_exposed(): void
    {
        foreach (['/api/auth/forgot-password', '/api/auth/reset-password', '/api/tenants'] as $path) {
            $cookies = [];
            $this->requestTo($cookies, $this->bocatto, 'POST', $path)->assertNotFound();
        }
    }

    public function test_administrative_password_reset_is_not_available_even_to_administrators(): void
    {
        $target = $this->createAccount($this->bocatto);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', [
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

        $this->requestTo($cookies, $this->bocatto, 'PUT', '/api/auth/password', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')->assertOk();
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
