<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class AuthHandoffTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
    }

    public function test_staff_moves_from_the_central_login_to_their_business_with_a_one_time_code(): void
    {
        $owner = $this->createAccount($this->business, ['role' => 'admin', 'email' => 'dueno@example.com']);
        $central = [];
        $this->loginCentral($central, 'dueno@example.com')->assertOk();
        $centralToken = $central['token'];

        $handoff = $this->requestToCentral($central, 'POST', '/api/auth/handoff')->assertOk()
            ->assertJsonPath('data.business_slug', $this->business->slug)
            ->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $handoff->headers->get('Cache-Control'));
        $this->assertSame(48, strlen($handoff->json('data.code')));

        $business = [];
        $this->requestTo($business, $this->business, 'POST', '/api/auth/exchange', ['code' => $handoff->json('data.code')])
            ->assertOk()->assertJsonPath('data.id', $owner->id)->assertJsonPath('meta.token_type', 'Bearer');
        $this->assertNotSame($centralToken, $business['token']);

        $this->requestTo($business, $this->business, 'GET', '/api/auth/me')->assertOk()->assertJsonPath('data.email', 'dueno@example.com');
        $this->requestTo($business, $this->business, 'GET', '/api/admin/categories')->assertOk();
        // El token del acceso central se cierra: la sesión queda solo en la dirección del negocio.
        $this->requestToCentral($central, 'GET', '/api/auth/me')->assertUnauthorized();
        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $owner->id)->count());
    }

    public function test_the_code_works_only_once(): void
    {
        $this->createAccount($this->business, ['role' => 'admin', 'email' => 'dueno@example.com']);
        $code = $this->issueCode('dueno@example.com');
        $first = [];
        $second = [];

        $this->requestTo($first, $this->business, 'POST', '/api/auth/exchange', ['code' => $code])->assertOk();
        $this->requestTo($second, $this->business, 'POST', '/api/auth/exchange', ['code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertArrayNotHasKey('token', $second);
    }

    public function test_the_code_is_rejected_on_another_business(): void
    {
        $this->createAccount($this->business, ['role' => 'admin', 'email' => 'dueno@example.com']);
        $code = $this->issueCode('dueno@example.com');
        $cookies = [];

        $this->requestTo($cookies, $this->other, 'POST', '/api/auth/exchange', ['code' => $code])->assertUnprocessable();
        $this->assertArrayNotHasKey('token', $cookies);
    }

    public function test_malformed_and_unknown_codes_are_rejected(): void
    {
        $cookies = [];

        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/exchange', [])->assertUnprocessable();
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/exchange', ['code' => 'corto'])->assertUnprocessable();
        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/exchange', ['code' => str_repeat('a', 48)])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_the_code_dies_with_the_session_that_requested_it(): void
    {
        $this->createAccount($this->business, ['role' => 'admin', 'email' => 'dueno@example.com']);
        $central = [];
        $this->loginCentral($central, 'dueno@example.com')->assertOk();
        $code = $this->requestToCentral($central, 'POST', '/api/auth/handoff')->json('data.code');
        $this->requestToCentral($central, 'POST', '/api/auth/logout')->assertOk();
        $cookies = [];

        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/exchange', ['code' => $code])->assertUnprocessable();
    }

    public function test_remembered_sessions_keep_their_longer_lifetime(): void
    {
        $this->createAccount($this->business, ['role' => 'admin', 'email' => 'dueno@example.com']);
        $central = [];
        $this->loginCentral($central, 'dueno@example.com', true)->assertOk();
        $code = $this->requestToCentral($central, 'POST', '/api/auth/handoff')->json('data.code');
        $cookies = [];

        $this->requestTo($cookies, $this->business, 'POST', '/api/auth/exchange', ['code' => $code])->assertOk();
        $expires = PersonalAccessToken::query()->latest('id')->firstOrFail()->expires_at;
        $this->assertTrue($expires->greaterThan(now()->addDays(29)));
    }

    public function test_customers_and_visitors_cannot_ask_for_a_code(): void
    {
        $cookies = [];
        $this->requestToCentral($cookies, 'POST', '/api/auth/handoff')->assertUnauthorized();

        $this->createAccount($this->business, ['role' => 'customer', 'email' => 'cliente@example.com']);
        $this->loginCentral($cookies, 'cliente@example.com')->assertUnprocessable();
        $this->assertArrayNotHasKey('token', $cookies);
    }

    private function issueCode(string $email): string
    {
        $central = [];
        $this->loginCentral($central, $email)->assertOk();

        return $this->requestToCentral($central, 'POST', '/api/auth/handoff')->assertOk()->json('data.code');
    }

    private function loginCentral(array &$cookies, string $email, bool $remember = false): TestResponse
    {
        return $this->requestToCentral($cookies, 'POST', '/api/auth/login', [
            'email' => $email,
            'password' => $this->password,
            'remember' => $remember,
        ]);
    }
}
