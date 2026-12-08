<?php

namespace Tests\Feature;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class UserManagementTest extends TenantTestCase
{
    public function test_private_staff_routes_require_authentication(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->business, 'GET', '/api/users')->assertUnauthorized();
        $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser())->assertUnauthorized();
    }

    #[TestWith(['customer'])]
    #[TestWith(['dispatcher'])]
    public function test_non_administrators_cannot_manage_accounts(string $role): void
    {
        $user = $this->createAccount($this->business, ['role' => $role]);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/users')->assertForbidden();
        $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser())->assertForbidden();
        $this->requestTo($cookies, $this->business, 'GET', '/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $user->id);
    }

    #[TestWith(['admin'])]
    #[TestWith(['dispatcher'])]
    #[TestWith(['delivery'])]
    public function test_administrator_creates_staff_with_selected_role_and_safe_resource(string $role): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $response = $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser(['role' => $role]))
            ->assertCreated()->assertJsonPath('data.role', $role)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.auth_version');

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.id'),
            'tenant_id' => $this->business->id,
            'role' => $role,
        ]);
        $this->assertTrue(Hash::check($this->password, DB::table('users')->where('id', $response->json('data.id'))->value('password')));
    }

    public function test_staff_lists_and_bindings_are_restricted_to_business_and_role(): void
    {
        $own = $this->createAccount($this->business, ['role' => 'dispatcher']);
        $foreign = $this->createAccount($this->other, ['role' => 'dispatcher']);
        $customer = $this->createAccount($this->business);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->business, 'GET', '/api/users')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->requestTo($cookies, $this->business, 'GET', '/api/users/'.$own->id)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/users/'.$foreign->id)->assertNotFound();
        $this->requestTo($cookies, $this->business, 'GET', '/api/users/'.$customer->id)->assertForbidden();
        $this->requestTo($cookies, $this->business, 'GET', '/api/users/'.$this->administrator->id)->assertOk();
    }

    #[TestWith(['role', 'owner'])]
    #[TestWith(['tenant_id', 999])]
    #[TestWith(['auth_version', 999])]
    public function test_staff_edits_reject_unsupported_roles_and_protected_fields(string $field, mixed $value): void
    {
        $staffUser = $this->createAccount($this->business, ['role' => 'dispatcher']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->business, 'PATCH', '/api/users/'.$staffUser->id, [
            'name' => $staffUser->name, 'email' => $staffUser->email, 'role' => $staffUser->role, 'is_active' => true, $field => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseHas('users', ['id' => $staffUser->id, 'role' => 'dispatcher', 'tenant_id' => $this->business->id]);
    }

    public function test_deactivation_blocks_an_existing_session_and_reactivation_does_not_restore_it(): void
    {
        $staffUser = $this->createAccount($this->business, ['role' => 'dispatcher']);
        $staffUserCookies = [];
        $adminCookies = [];
        $this->loginAs($staffUserCookies, $staffUser, remember: true)->assertOk();
        $this->loginAs($adminCookies, $this->administrator)->assertOk();

        $this->requestTo($adminCookies, $this->business, 'PATCH', '/api/users/'.$staffUser->id, [
            'name' => $staffUser->name, 'email' => $staffUser->email, 'role' => $staffUser->role, 'is_active' => false,
        ])->assertOk();
        $oldCookies = $staffUserCookies;
        $this->requestTo($staffUserCookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();

        $this->requestTo($adminCookies, $this->business, 'PATCH', '/api/users/'.$staffUser->id, [
            'name' => $staffUser->name, 'email' => $staffUser->email, 'role' => $staffUser->role, 'is_active' => true,
        ])->assertOk();
        $this->requestTo($oldCookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
        $fresh = [];
        $this->loginAs($fresh, $staffUser)->assertOk();
    }

    public function test_cross_business_staff_updates_are_rejected(): void
    {
        $staffUser = $this->createAccount($this->other, ['role' => 'dispatcher']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->business, 'PATCH', '/api/users/'.$staffUser->id, [
            'name' => 'Intruso', 'email' => $staffUser->email, 'role' => $staffUser->role, 'is_active' => false,
        ])->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $staffUser->id, 'name' => $staffUser->name, 'is_active' => true]);
    }

    public function test_staff_email_is_unique_only_inside_its_business(): void
    {
        $this->createAccount($this->other, ['email' => 'equipo@example.com']);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser([
            'email' => 'equipo@example.com',
        ]))->assertCreated();
        $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser([
            'email' => ' EQUIPO@EXAMPLE.COM ',
        ]))->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    #[TestWith(['dispatcher', 'admin'])]
    #[TestWith(['admin', 'dispatcher'])]
    public function test_role_changes_revoke_old_sessions_and_apply_new_permissions(string $before, string $after): void
    {
        $target = $this->createAccount($this->business, ['role' => $before]);
        $targetCookies = [];
        $adminCookies = [];
        $this->loginAs($targetCookies, $target, remember: true)->assertOk();
        $this->loginAs($adminCookies, $this->administrator)->assertOk();

        $this->requestTo($adminCookies, $this->business, 'PATCH', '/api/users/'.$target->id, [
            'name' => $target->name, 'email' => $target->email, 'role' => $after, 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.role', $after);
        $this->requestTo($targetCookies, $this->business, 'GET', '/api/auth/me')->assertUnauthorized();
        $fresh = [];
        $this->loginAs($fresh, $target)->assertOk()->assertJsonPath('data.role', $after);
        $this->requestTo($fresh, $this->business, 'GET', '/api/users')
            ->assertStatus($after === 'admin' ? 200 : 403);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'password' => $target->password]);
    }

    #[TestWith(['role', 'dispatcher'])]
    #[TestWith(['is_active', false])]
    public function test_administrator_cannot_remove_own_access_or_leave_business_without_administrator(string $field, mixed $value): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/users/'.$this->administrator->id, [
            'name' => $this->administrator->name, 'email' => $this->administrator->email,
            'role' => 'admin', 'is_active' => true, $field => $value,
        ])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $this->administrator->id, 'role' => 'admin', 'is_active' => true]);
        $this->requestTo($cookies, $this->business, 'GET', '/api/users')->assertOk();
    }

    #[TestWith(['customer'])]
    #[TestWith(['owner'])]
    #[TestWith(['worker'])]
    public function test_staff_creation_rejects_roles_outside_the_two_allowed_options(string $role): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser(['role' => $role]))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertDatabaseCount('users', 2);
    }

    public function test_created_administrator_can_manage_its_business_personnel(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'POST', '/api/users', $this->newStaffUser(['role' => 'admin']))->assertCreated();
        $newAdmin = [];
        $this->requestToCentral($newAdmin, 'POST', '/api/auth/login', [
            'email' => 'personal@example.com', 'password' => $this->password, 'business_slug' => $this->business->slug,
        ])->assertOk();
        $this->requestTo($newAdmin, $this->business, 'POST', '/api/users', $this->newStaffUser(['email' => 'despacho@example.com']))
            ->assertCreated()->assertJsonPath('data.role', 'dispatcher');
    }

    public function test_staff_edits_cannot_change_customer_accounts_or_passwords(): void
    {
        $target = $this->createAccount($this->business);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/users/'.$target->id, [
            'name' => 'Intruso', 'email' => $target->email, 'role' => 'admin', 'is_active' => false,
        ])->assertForbidden();
        $staff = $this->createAccount($this->business, ['role' => 'dispatcher']);
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/users/'.$staff->id, [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'dispatcher',
            'is_active' => true, 'password' => 'OtraClave123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseHas('users', ['id' => $target->id, 'role' => 'customer', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'password' => $staff->password]);
    }

    public function test_migration_preserves_existing_personnel_and_revokes_legacy_sessions(): void
    {
        $migration = require database_path('migrations/2026_12_05_045648_rename_worker_role_to_dispatcher.php');
        $migration->down();
        $legacy = $this->createAccount($this->business, ['role' => 'worker']);
        $migration->up();
        $this->assertDatabaseHas('users', [
            'id' => $legacy->id, 'tenant_id' => $legacy->tenant_id, 'email' => $legacy->email,
            'role' => 'dispatcher', 'password' => $legacy->password,
            'auth_version' => $legacy->auth_version + 1, 'remember_token' => null,
        ]);
        app(TenantContext::class)->run($this->business, function () use ($legacy): void {
            $this->assertSame('dispatcher', $legacy->fresh()->role);
        });
    }

    private function newStaffUser(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Personal de prueba',
            'email' => 'personal@example.com',
            'role' => 'dispatcher',
            'password' => $this->password,
            'password_confirmation' => $this->password,
        ], $overrides);
    }
}
