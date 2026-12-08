<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private Tenant $first;

    private Tenant $second;

    private User $firstUser;

    private User $secondUser;

    /** Todas las cuentas y rutas de este archivo son temporales y solo existen durante las pruebas. */
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('El aislamiento se verifica con PostgreSQL.');
        }

        $schema = 'tenant_isolation_test_'.Str::lower(Str::random(12));
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        DB::statement('SET LOCAL search_path TO "'.$schema.'"');
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_12_04_173949_create_tenants_table.php'))->up();
        (require database_path('migrations/2026_12_09_000000_add_profile_to_tenants_table.php'))->up();
        (require database_path('migrations/2026_12_04_191201_add_tenant_fields_to_users_table.php'))->up();

        $this->first = Tenant::create(['name' => 'Negocio uno', 'slug' => 'negocio-uno']);
        $this->second = Tenant::create(['name' => 'Negocio dos', 'slug' => 'negocio-dos']);
        $this->firstUser = $this->createAdministrator($this->first, 'admin@negocio-uno.example');
        $this->secondUser = $this->createAdministrator($this->second, 'admin@negocio-dos.example');

        Route::middleware(['api', 'tenant'])->group(function (): void {
            Route::get('/api/_isolation/users', fn (): JsonResponse => response()->json([
                'emails' => User::pluck('email')->all(),
            ]));
            Route::get('/api/_isolation/users/{user}', fn (User $user): JsonResponse => response()->json([
                'email' => $user->email,
            ]));
            Route::post('/api/_isolation/users', function (Request $request): JsonResponse {
                $user = User::create($request->only('name', 'email', 'password'));

                return response()->json(['id' => $user->id], 201);
            });
            Route::get('/api/_isolation/failure', function (): never {
                throw new RuntimeException('Fallo de prueba.');
            });
        });

        Route::get('/api/_isolation/no-context', fn (): JsonResponse => response()->json([
            'count' => User::count(),
        ]));
    }

    public function test_lists_counts_and_searches_only_see_the_current_business(): void
    {
        $this->context()->run($this->first, function (): void {
            $this->assertSame([$this->firstUser->id], User::all()->modelKeys());
            $this->assertSame(1, User::count());
            $this->assertNull(User::find($this->secondUser->id));
            $this->assertSame(0, $this->second->users()->count());
            $this->assertSame(1, User::where('id', $this->firstUser->id)
                ->orWhere('id', $this->secondUser->id)->count());
        });
    }

    #[TestWith(['read'])]
    #[TestWith(['count'])]
    #[TestWith(['create'])]
    #[TestWith(['update'])]
    #[TestWith(['delete'])]
    public function test_model_operations_require_a_business_context(string $operation): void
    {
        $this->context()->clear();
        $this->expectException(AuthorizationException::class);

        match ($operation) {
            'read' => User::all(),
            'count' => User::count(),
            'create' => User::create(['name' => 'Prueba', 'email' => 'prueba@example.com', 'password' => 'Clave12345!']),
            'update' => User::query()->update(['name' => 'Prueba']),
            'delete' => User::query()->delete(),
        };
    }

    public function test_creation_assigns_tenant_from_context(): void
    {
        $this->context()->run($this->first, function (): void {
            $user = User::create(['name' => 'Cliente', 'email' => 'cliente@example.com', 'password' => 'Clave12345!']);

            $this->assertSame($this->first->id, $user->tenant_id);
        });
    }

    public function test_explicit_cross_business_creation_is_rejected(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->context()->run($this->first, fn () => User::forceCreate([
            'name' => 'Cliente',
            'email' => 'cliente@example.com',
            'password' => 'Clave12345!',
            'tenant_id' => $this->second->id,
        ]));
    }

    #[TestWith(['save'])]
    #[TestWith(['delete'])]
    public function test_foreign_model_instance_cannot_be_changed(string $operation): void
    {
        $this->expectException(AuthorizationException::class);

        $this->context()->run($this->first, function () use ($operation): void {
            if ($operation === 'save') {
                $this->secondUser->name = 'Cambio no permitido';
                $this->secondUser->save();
            } else {
                $this->secondUser->delete();
            }
        });
    }

    public function test_bulk_update_and_delete_cannot_touch_foreign_records(): void
    {
        $this->context()->run($this->first, function (): void {
            $this->assertSame(0, User::whereKey($this->secondUser->id)->update(['name' => 'Intruso']));
            $this->assertSame(0, User::whereKey($this->secondUser->id)->delete());
            $this->assertSame(0, User::whereKey($this->secondUser->id)->forceDelete());
        });

        $this->assertDatabaseHas('users', ['id' => $this->secondUser->id, 'name' => $this->secondUser->name]);
    }

    #[TestWith(['normal'])]
    #[TestWith(['quiet'])]
    #[TestWith(['bulk'])]
    #[TestWith(['increment'])]
    public function test_tenant_assignment_is_immutable(string $operation): void
    {
        $this->expectException(AuthorizationException::class);

        $this->context()->run($this->first, function () use ($operation): void {
            if ($operation === 'bulk') {
                User::whereKey($this->firstUser->id)->update(['tenant_id' => $this->second->id]);
            } elseif ($operation === 'increment') {
                User::whereKey($this->firstUser->id)->increment('tenant_id');
            } else {
                $this->firstUser->tenant_id = $this->second->id;
                $operation === 'quiet' ? $this->firstUser->saveQuietly() : $this->firstUser->save();
            }
        });
    }

    public function test_quiet_updates_of_foreign_instances_still_do_not_change_the_database(): void
    {
        $this->context()->run($this->first, function (): void {
            $this->secondUser->name = 'Intruso';
            $this->secondUser->saveQuietly();
            $this->secondUser->deleteQuietly();
        });

        $this->assertDatabaseHas('users', ['id' => $this->secondUser->id, 'name' => 'Administrador de prueba']);
    }

    public function test_low_level_insert_cannot_choose_a_different_business(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->context()->run($this->first, fn () => User::insert([
            'tenant_id' => $this->second->id,
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => Hash::make('Clave12345!'),
        ]));
    }

    #[TestWith(['upsert'])]
    #[TestWith(['truncate'])]
    #[TestWith(['updateOrInsert'])]
    public function test_unsupported_bulk_writes_are_not_forwarded_without_tenant_checks(string $operation): void
    {
        $this->expectException(LogicException::class);

        $this->context()->run($this->first, function () use ($operation): void {
            match ($operation) {
                'upsert' => User::upsert([], ['id']),
                'truncate' => User::truncate(),
                'updateOrInsert' => User::updateOrInsert(['id' => $this->secondUser->id], ['name' => 'Intruso']),
            };
        });
    }

    public function test_global_tenant_filter_cannot_be_removed(): void
    {
        $this->expectException(AuthorizationException::class);
        User::withoutGlobalScopes()->get();
    }

    public function test_http_requests_use_host_and_ignore_browser_tenant_identifiers(): void
    {
        $this->getJson('http://negocio-uno.localhost/api/_isolation/users?tenant_id='.$this->second->id)
            ->assertOk()->assertExactJson(['emails' => ['admin@negocio-uno.example']]);
        $this->getJson('http://negocio-dos.localhost/api/_isolation/users')
            ->assertOk()->assertExactJson(['emails' => ['admin@negocio-dos.example']]);
        $this->assertNull($this->context()->get());
    }

    public function test_route_model_binding_rejects_ids_from_another_business(): void
    {
        $this->getJson('http://negocio-uno.localhost/api/_isolation/users/'.$this->firstUser->id)
            ->assertOk()->assertJsonPath('email', 'admin@negocio-uno.example');
        $this->getJson('http://negocio-uno.localhost/api/_isolation/users/'.$this->secondUser->id)->assertNotFound();
    }

    public function test_http_write_ignores_a_tenant_id_supplied_by_the_browser(): void
    {
        $response = $this->postJson('http://negocio-uno.localhost/api/_isolation/users', [
            'name' => 'Cliente',
            'email' => 'cliente@example.com',
            'password' => 'Clave12345!',
            'tenant_id' => $this->second->id,
        ])->assertCreated();

        $this->assertDatabaseHas('users', ['id' => $response->json('id'), 'tenant_id' => $this->first->id]);
    }

    public function test_central_unknown_and_missing_context_requests_are_rejected(): void
    {
        $this->getJson('http://localhost/api/_isolation/users')->assertNotFound();
        $this->getJson('http://inexistente.localhost/api/_isolation/users')->assertNotFound();
        $this->getJson('http://localhost/api/_isolation/no-context')->assertForbidden();
    }

    public function test_exception_does_not_leave_context_for_the_next_request(): void
    {
        $this->getJson('http://negocio-uno.localhost/api/_isolation/failure')->assertStatus(500);
        $this->assertNull($this->context()->get());
        $this->getJson('http://negocio-dos.localhost/api/_isolation/users')
            ->assertOk()->assertExactJson(['emails' => ['admin@negocio-dos.example']]);
    }

    public function test_nested_internal_operations_restore_the_previous_context_even_on_error(): void
    {
        $this->context()->set($this->first);

        try {
            $this->context()->run($this->second, function (): never {
                $this->assertSame($this->second->id, $this->context()->id());

                throw new RuntimeException('Fallo de prueba.');
            });
        } catch (RuntimeException) {
            $this->assertSame($this->first->id, $this->context()->id());
        }
    }

    public function test_third_business_remains_isolated_even_with_a_repeated_email(): void
    {
        $third = Tenant::create(['name' => 'Tercer negocio de prueba', 'slug' => 'tercer-local']);
        $this->createAdministrator($third, 'admin@negocio-uno.example');

        foreach ([$this->first, $this->second, $third] as $tenant) {
            $this->context()->run($tenant, function () use ($tenant): void {
                $this->assertSame(1, User::count());
                $this->assertSame([$tenant->id], User::pluck('tenant_id')->all());
            });
        }

        $this->assertDatabaseCount('tenants', 3);
        $this->assertDatabaseCount('users', 3);
        $this->assertNull($this->context()->get());
    }

    /** Crea la cuenta administradora de un negocio dentro de su propio contexto. */
    private function createAdministrator(Tenant $tenant, string $email): User
    {
        return $this->context()->run($tenant, function () use ($tenant, $email): User {
            $admin = new User;
            $admin->fill(['name' => 'Administrador de prueba', 'email' => $email, 'password' => 'Demo12345!']);
            $admin->role = 'admin';
            $admin->is_active = true;
            $tenant->users()->save($admin);

            return $admin;
        });
    }

    private function context(): TenantContext
    {
        return app(TenantContext::class);
    }
}
