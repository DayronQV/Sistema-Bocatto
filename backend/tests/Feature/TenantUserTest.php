<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class TenantUserTest extends TestCase
{
    use DatabaseTransactions;

    /** Prueba PostgreSQL en un esquema aislado que se revierte al terminar. */
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Estas restricciones requieren PostgreSQL.');
        }

        $schema = 'tenant_users_test_'.Str::lower(Str::random(12));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$schema.'"');

        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_12_04_173949_create_tenants_table.php'))->up();
        (require database_path('migrations/2026_12_09_000000_add_profile_to_tenants_table.php'))->up();
        $this->tenantFieldsMigration()->up();
        app(TenantContext::class)->set(Tenant::factory()->create());
    }

    public function test_relationships_return_only_the_users_of_the_business(): void
    {
        $tenant = app(TenantContext::class)->get();
        $users = User::factory()->count(2)->for($tenant)->create();
        app(TenantContext::class)->run(Tenant::factory()->create(), fn () => User::factory()->create());

        $this->assertEqualsCanonicalizing($users->modelKeys(), $tenant->users->modelKeys());
        $this->assertTrue($users->first()->tenant->is($tenant));
    }

    public function test_new_account_defaults_and_email_normalization(): void
    {
        $user = User::factory()->create(['email' => ' ANA@EXAMPLE.COM '])->refresh();

        $this->assertSame('ana@example.com', $user->email);
        $this->assertSame('customer', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_same_email_can_belong_to_different_businesses(): void
    {
        $first = User::factory()->create(['email' => 'ana@example.com']);
        $second = app(TenantContext::class)->run(
            Tenant::factory()->create(),
            fn () => User::factory()->create(['email' => 'ana@example.com']),
        );

        $this->assertNotSame($first->tenant_id, $second->tenant_id);
        $this->assertSame(1, User::where('email', 'ana@example.com')->count());
        $this->assertSame(2, DB::table('users')->where('email', 'ana@example.com')->count());
    }

    public function test_duplicate_email_is_rejected_within_the_same_business(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23505');

        User::factory()->for($user->tenant)->create(['email' => ' ANA@EXAMPLE.COM ']);
    }

    #[TestWith(['superadmin'])]
    #[TestWith([''])]
    public function test_database_rejects_unknown_roles(string $role): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');

        User::factory()->create(['role' => $role]);
    }

    #[TestWith([null, '23502'])]
    #[TestWith([999999999, '23503'])]
    public function test_account_requires_an_existing_business(?int $tenantId, string $code): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionCode($code);

        DB::table('users')->insert(User::factory()->raw(['tenant_id' => $tenantId]));
    }

    public function test_database_rejects_unnormalized_email_when_model_is_bypassed(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');

        DB::table('users')->where('id', $user->id)->update(['email' => ' ANA@EXAMPLE.COM ']);
    }

    public function test_business_cannot_be_deleted_while_it_has_accounts(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');

        $user->tenant->delete();
    }

    public function test_mass_assignment_cannot_choose_business_or_permissions(): void
    {
        $user = new User([
            'name' => 'Ana',
            'tenant_id' => 1,
            'role' => 'admin',
            'is_active' => false,
        ]);

        $this->assertSame('Ana', $user->name);
        $this->assertArrayNotHasKey('tenant_id', $user->getAttributes());
        $this->assertArrayNotHasKey('role', $user->getAttributes());
        $this->assertArrayNotHasKey('is_active', $user->getAttributes());
    }

    public function test_migration_can_be_reversed_and_reapplied_without_accounts(): void
    {
        $migration = $this->tenantFieldsMigration();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'tenant_id'));

        $migration->up();
        $user = User::factory()->create()->refresh();
        $this->assertNotNull($user->tenant);
        $this->assertSame('customer', $user->role);
    }

    public function test_rollback_refuses_to_restore_global_uniqueness_if_emails_are_shared(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);
        app(TenantContext::class)->run(
            Tenant::factory()->create(),
            fn () => User::factory()->create(['email' => 'ana@example.com']),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hay correos compartidos entre negocios');

        $this->tenantFieldsMigration()->down();
    }

    public function test_migration_requires_assigning_legacy_accounts_before_changes(): void
    {
        $migration = $this->tenantFieldsMigration();
        $migration->down();
        DB::table('users')->insert([
            'name' => 'Cuenta anterior',
            'email' => 'anterior@example.com',
            'password' => Hash::make('password'),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('asignar un negocio a los usuarios existentes');

        $migration->up();
    }

    private function tenantFieldsMigration(): Migration
    {
        return require database_path('migrations/2026_12_04_191201_add_tenant_fields_to_users_table.php');
    }
}
