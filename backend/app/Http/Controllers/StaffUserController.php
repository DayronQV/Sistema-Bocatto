<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateStaffUserRequest;
use App\Http\Requests\UpdateStaffUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Administra el personal del negocio; los clientes se registran por separado. */
class StaffUserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return UserResource::collection(User::whereIn('role', User::STAFF_ROLES)->orderByDesc('id')->paginate(10));
    }

    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user);
    }

    public function store(CreateStaffUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        try {
            $user = DB::transaction(function () use ($request): User {
                $this->lockAdministrator($request);
                $user = new User($request->safe()->only(['name', 'email', 'password']));
                $user->role = $request->validated('role');
                $user->is_active = true;
                $user->save();

                return $user->refresh();
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'users_tenant_id_email_unique') {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'El correo ya está registrado en este negocio.']);
        }

        Log::info('staff.created', [
            'tenant_id' => app(TenantContext::class)->id(),
            'actor_id' => $request->user()->id,
            'target_id' => $user->id,
            'role' => $user->role,
        ]);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /** Cambiar permisos, estado o correo revoca los accesos anteriores de esa cuenta. */
    public function update(UpdateStaffUserRequest $request, User $user): UserResource
    {
        Gate::authorize('update', $user);

        try {
            $user = DB::transaction(function () use ($request, $user): User {
                $this->lockAdministrator($request);
                $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('update', $user);
                $user->fill($request->safe()->only(['name', 'email']));
                $user->role = $request->validated('role');
                $user->is_active = $request->boolean('is_active');

                if ($user->isDirty(['role', 'is_active', 'email'])) {
                    $user->auth_version++;
                    $user->remember_token = Str::random(60);
                }

                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'users_tenant_id_email_unique') {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'El correo ya está registrado en este negocio.']);
        }

        Log::info('staff.updated', [
            'tenant_id' => app(TenantContext::class)->id(),
            'actor_id' => $request->user()->id,
            'target_id' => $user->id,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ]);

        return new UserResource($user);
    }

    /** Ordena los cambios de personal y comprueba de nuevo los permisos antes de guardar. */
    private function lockAdministrator(Request $request): void
    {
        Tenant::whereKey(app(TenantContext::class)->id())->lockForUpdate()->firstOrFail();
        $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

        abort_unless($actor->is_active && $actor->role === 'admin'
            && $actor->auth_version === (int) $request->session()->get('auth_version'), 403);
    }
}
