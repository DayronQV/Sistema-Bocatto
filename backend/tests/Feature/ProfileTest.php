<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class ProfileTest extends TenantTestCase
{
    #[TestWith(['admin'])]
    #[TestWith(['dispatcher'])]
    #[TestWith(['customer'])]
    public function test_all_roles_can_update_their_own_name_without_changing_credentials(string $role): void
    {
        $user = $this->createAccount($this->bocatto, ['role' => $role]);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => ' Ana Pérez ', 'email' => ' '.mb_strtoupper($user->email).' ',
        ])->assertOk()->assertJsonPath('data.name', 'Ana Pérez')
            ->assertJsonPath('data.email', $user->email)->assertJsonPath('data.role', $role)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.auth_version');
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.name', 'Ana Pérez');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'auth_version' => $user->auth_version, 'password' => $user->password]);
    }

    public function test_email_change_preserves_current_session_revokes_others_and_updates_login(): void
    {
        $first = [];
        $second = [];
        $this->loginAs($first, $this->administrator)->assertOk();
        $this->loginAs($second, $this->administrator, remember: true)->assertOk();

        $this->requestTo($first, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => 'Nuevo nombre', 'email' => ' NUEVO@EXAMPLE.COM ', 'current_password' => $this->password,
        ])->assertOk()->assertJsonPath('data.email', 'nuevo@example.com');
        $this->requestTo($first, $this->bocatto, 'GET', '/api/auth/me')->assertOk();
        $this->requestTo($second, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
        $fresh = [];
        $this->loginAs($fresh, $this->administrator)->assertUnprocessable();
        $this->requestTo($fresh, $this->bocatto, 'POST', '/api/auth/login', [
            'email' => 'nuevo@example.com', 'password' => $this->password,
        ])->assertOk()->assertJsonPath('data.name', 'Nuevo nombre');
        $this->assertDatabaseHas('users', ['id' => $this->otherAdministrator->id, 'email' => 'admin@example.com']);
    }

    #[TestWith([null])]
    #[TestWith(['Incorrecta123!'])]
    public function test_email_change_requires_valid_current_password(?string $password): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => 'No guardar', 'email' => 'nuevo@example.com', 'current_password' => $password,
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertDatabaseHas('users', ['id' => $this->administrator->id, 'name' => $this->administrator->name, 'email' => $this->administrator->email]);
    }

    public function test_email_must_be_unique_in_current_business_but_can_exist_elsewhere(): void
    {
        $this->createAccount($this->bocatto, ['email' => 'ocupado@example.com']);
        $this->createAccount($this->other, ['email' => 'externo@example.com']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => 'Mi nombre', 'email' => ' OCUPADO@EXAMPLE.COM ', 'current_password' => $this->password,
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => 'Mi nombre', 'email' => ' EXTERNO@EXAMPLE.COM ', 'current_password' => $this->password,
        ])->assertOk()->assertJsonPath('data.email', 'externo@example.com');
    }

    #[TestWith(['id', 999])]
    #[TestWith(['tenant_id', 999])]
    #[TestWith(['role', 'admin'])]
    #[TestWith(['is_active', false])]
    #[TestWith(['auth_version', 999])]
    #[TestWith(['password', 'OtraClave123!'])]
    public function test_profile_cannot_modify_permissions_credentials_or_another_account(string $field, mixed $value): void
    {
        $user = $this->createAccount($this->bocatto);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => 'Intruso', 'email' => $user->email, $field => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name, 'role' => 'customer', 'tenant_id' => $this->bocatto->id, 'is_active' => true]);
    }

    #[TestWith(['name', ' '])]
    #[TestWith(['name', ['invalid']])]
    #[TestWith(['email', 'correo-invalido'])]
    public function test_invalid_personal_data_is_rejected(string $field, mixed $value): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', [
            'name' => $this->administrator->name, 'email' => $this->administrator->email, $field => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_guests_and_foreign_sessions_cannot_edit_profiles(): void
    {
        $cookies = [];
        $data = ['name' => 'Intruso', 'email' => $this->administrator->email];
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', $data)->assertUnauthorized();
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->other, 'PATCH', '/api/auth/profile', $data)->assertUnauthorized();
        $this->assertDatabaseHas('users', ['id' => $this->otherAdministrator->id, 'name' => $this->otherAdministrator->name]);
    }

    public function test_profile_write_requires_csrf(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->app->detectEnvironment(fn (): string => 'local');
        $data = ['name' => 'Nuevo nombre', 'email' => $this->administrator->email];
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', $data)->assertStatus(419);
        $csrf = $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/csrf')->json('data.csrf_token');
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/auth/profile', $data, ['X-CSRF-TOKEN' => $csrf])->assertOk();
    }
}
