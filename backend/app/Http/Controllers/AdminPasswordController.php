<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Permite al administrador restablecer cuentas después de verificar al titular fuera del sistema. */
class AdminPasswordController extends Controller
{
    public function store(ResetPasswordRequest $request): JsonResponse
    {
        $target = DB::transaction(function () use ($request): User {
            $admin = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

            if (! Hash::check($request->validated('current_password'), $admin->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
            }

            $target = User::where('email', $request->validated('email'))->lockForUpdate()->first();

            if ($target === null) {
                throw ValidationException::withMessages(['email' => 'No encontramos una cuenta de cliente o trabajador con ese correo en tu negocio.']);
            }

            Gate::authorize('resetPassword', $target);
            $target->password = $request->validated('password');
            $target->remember_token = Str::random(60);
            $target->auth_version++;
            $target->save();

            return $target;
        });

        Log::info('account.password_reset', [
            'tenant_id' => app(TenantContext::class)->id(),
            'actor_id' => $request->user()->id,
            'target_id' => $target->id,
        ]);

        return response()->json(['data' => ['message' => 'Contraseña restablecida correctamente.']]);
    }
}
