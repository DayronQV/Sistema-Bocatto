<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateAccountRequest;
use App\Http\Requests\UpdateWorkerRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** El administrador gestiona únicamente trabajadores de su propio negocio. */
class WorkerController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return UserResource::collection(User::where('role', 'worker')->orderBy('id', 'desc')->paginate(10));
    }

    public function show(User $worker): UserResource
    {
        Gate::authorize('view', $worker);

        return new UserResource($worker);
    }

    public function store(CreateAccountRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        try {
            $worker = new User($request->safe()->only(['name', 'email', 'password']));
            $worker->role = 'worker';
            $worker->is_active = true;
            $worker->save();
            $worker->refresh();
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'users_tenant_id_email_unique') {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'El correo ya está registrado en este negocio.']);
        }

        Log::info('worker.created', [
            'tenant_id' => app(TenantContext::class)->id(),
            'actor_id' => $request->user()->id,
            'target_id' => $worker->id,
        ]);

        return (new UserResource($worker))->response()->setStatusCode(201);
    }

    /** Cambiar el estado o el correo revoca los accesos anteriores de ese trabajador. */
    public function update(UpdateWorkerRequest $request, User $worker): UserResource
    {
        $worker = DB::transaction(function () use ($request, $worker): User {
            $worker = User::whereKey($worker->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $worker);
            $worker->fill($request->safe()->only(['name', 'email']));
            $active = $request->boolean('is_active');

            if ($worker->is_active !== $active || $worker->isDirty('email')) {
                $worker->auth_version++;
                $worker->remember_token = Str::random(60);
            }

            $worker->is_active = $active;
            $worker->save();

            return $worker;
        });

        Log::info('worker.updated', [
            'tenant_id' => app(TenantContext::class)->id(),
            'actor_id' => $request->user()->id,
            'target_id' => $worker->id,
            'is_active' => $worker->is_active,
        ]);

        return new UserResource($worker);
    }
}
