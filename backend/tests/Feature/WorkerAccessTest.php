<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class WorkerAccessTest extends TenantTestCase
{
    public function test_private_worker_routes_require_authentication(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers')->assertUnauthorized();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/workers', $this->newWorker())->assertUnauthorized();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', [])->assertUnauthorized();
    }

    #[TestWith(['customer'])]
    #[TestWith(['worker'])]
    public function test_non_administrators_cannot_manage_accounts(string $role): void
    {
        $user = $this->createAccount($this->bocatto, ['role' => $role]);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers')->assertForbidden();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/workers', $this->newWorker())->assertForbidden();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', [])->assertForbidden();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_administrator_creates_worker_with_fixed_role_and_safe_resource(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $response = $this->requestTo($cookies, $this->bocatto, 'POST', '/api/workers', $this->newWorker())
            ->assertCreated()->assertJsonPath('data.role', 'worker')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.auth_version');

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.id'),
            'tenant_id' => $this->bocatto->id,
            'role' => 'worker',
        ]);
        $this->assertTrue(Hash::check($this->password, DB::table('users')->where('id', $response->json('data.id'))->value('password')));
    }

    public function test_worker_lists_and_bindings_are_restricted_to_business_and_role(): void
    {
        $own = $this->createAccount($this->bocatto, ['role' => 'worker']);
        $foreign = $this->createAccount($this->other, ['role' => 'worker']);
        $customer = $this->createAccount($this->bocatto);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers/'.$own->id)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers/'.$foreign->id)->assertNotFound();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers/'.$customer->id)->assertForbidden();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/workers/'.$this->administrator->id)->assertForbidden();
    }

    #[TestWith(['role', 'admin'])]
    #[TestWith(['tenant_id', 999])]
    #[TestWith(['auth_version', 999])]
    public function test_worker_edits_cannot_escalate_or_change_tenant(string $field, mixed $value): void
    {
        $worker = $this->createAccount($this->bocatto, ['role' => 'worker']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/workers/'.$worker->id, [
            'name' => $worker->name, 'email' => $worker->email, 'is_active' => true, $field => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseHas('users', ['id' => $worker->id, 'role' => 'worker', 'tenant_id' => $this->bocatto->id]);
    }

    public function test_deactivation_blocks_an_existing_session_and_reactivation_does_not_restore_it(): void
    {
        $worker = $this->createAccount($this->bocatto, ['role' => 'worker']);
        $workerCookies = [];
        $adminCookies = [];
        $this->loginAs($workerCookies, $worker, remember: true)->assertOk();
        $this->loginAs($adminCookies, $this->administrator)->assertOk();

        $this->requestTo($adminCookies, $this->bocatto, 'PATCH', '/api/workers/'.$worker->id, [
            'name' => $worker->name, 'email' => $worker->email, 'is_active' => false,
        ])->assertOk();
        $oldCookies = $workerCookies;
        $this->requestTo($workerCookies, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();

        $this->requestTo($adminCookies, $this->bocatto, 'PATCH', '/api/workers/'.$worker->id, [
            'name' => $worker->name, 'email' => $worker->email, 'is_active' => true,
        ])->assertOk();
        $this->requestTo($oldCookies, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();
        $fresh = [];
        $this->loginAs($fresh, $worker)->assertOk();
    }

    public function test_cross_business_worker_updates_are_rejected(): void
    {
        $worker = $this->createAccount($this->other, ['role' => 'worker']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/workers/'.$worker->id, [
            'name' => 'Intruso', 'email' => $worker->email, 'is_active' => false,
        ])->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $worker->id, 'name' => $worker->name, 'is_active' => true]);
    }

    public function test_worker_email_is_unique_only_inside_its_business(): void
    {
        $this->createAccount($this->other, ['email' => 'equipo@example.com']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/workers', $this->newWorker([
            'email' => 'equipo@example.com',
        ]))->assertCreated();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/workers', $this->newWorker([
            'email' => ' EQUIPO@EXAMPLE.COM ',
        ]))->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    #[TestWith(['worker'])]
    #[TestWith(['customer'])]
    public function test_administrator_can_reset_worker_or_customer_password_only_in_its_business(string $role): void
    {
        $target = $this->createAccount($this->bocatto, ['role' => $role, 'email' => 'titular@example.com']);
        $other = $this->createAccount($this->other, ['role' => $role, 'email' => 'titular@example.com']);
        $targetCookies = [];
        $adminCookies = [];
        $this->loginAs($targetCookies, $target, remember: true)->assertOk();
        $this->loginAs($adminCookies, $this->administrator)->assertOk();

        $this->requestTo($adminCookies, $this->bocatto, 'POST', '/api/admin/password-resets', [
            'email' => $target->email,
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
            'current_password' => $this->password,
        ])->assertOk();
        $this->requestTo($targetCookies, $this->bocatto, 'GET', '/api/auth/me')->assertUnauthorized();

        $fresh = [];
        $this->loginAs($fresh, $target, password: 'NuevaClaveSegura123!')->assertOk();
        $untouched = [];
        $this->loginAs($untouched, $other)->assertOk();
    }

    public function test_reset_requires_administrator_password_and_cannot_target_an_administrator(): void
    {
        $target = $this->createAccount($this->bocatto);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $data = [
            'email' => $target->email, 'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!', 'current_password' => 'Incorrecta123!',
        ];

        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $data['current_password'] = $this->password;
        $data['email'] = $this->administrator->email;
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', $data)->assertForbidden();

        $this->assertTrue(Hash::check($this->password, DB::table('users')->where('id', $target->id)->value('password')));
    }

    public function test_other_business_account_cannot_be_reset_by_supplying_its_email_or_tenant(): void
    {
        $target = $this->createAccount($this->other, ['email' => 'solo-otro@example.com']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $data = [
            'email' => $target->email, 'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!', 'current_password' => $this->password,
        ];
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $data['tenant_id'] = $this->other->id;
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/admin/password-resets', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    }

    private function newWorker(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Trabajador de prueba',
            'email' => 'trabajador@example.com',
            'password' => $this->password,
            'password_confirmation' => $this->password,
        ], $overrides);
    }
}
