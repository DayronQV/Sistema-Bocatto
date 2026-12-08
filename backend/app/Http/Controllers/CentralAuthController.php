<?php

namespace App\Http\Controllers;

use App\Http\Requests\CentralLoginRequest;
use App\Http\Resources\PlatformAdminResource;
use App\Http\Resources\UserResource;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AccessTokens;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Acceso único del personal (administradores, despachadores y repartidores) desde la plataforma.
 * El negocio no lo elige el navegador: se deduce de la cuenta y queda guardado en el token de acceso.
 */
class CentralAuthController extends Controller
{
    /** Límite de cuentas con el mismo correo que se comprueban por intento. */
    private const MAX_CANDIDATES = 10;

    private static ?string $timingPad = null;

    public function login(CentralLoginRequest $request, AuthController $auth, AccessTokens $tokens): JsonResponse
    {
        if (($response = $this->loginPlatformAdmin($request, $tokens)) !== null) {
            return $response;
        }

        $tenant = $this->resolveBusiness($request);

        // El token queda ligado al negocio de la cuenta: el middleware lo leerá de ahí en cada solicitud.
        return app(TenantContext::class)->run($tenant, function () use ($request, $auth, $tokens): JsonResponse {
            $user = $auth->authenticate(
                $request->validated('email'),
                $request->validated('password'),
                User::STAFF_ROLES,
                // resolveBusiness() ya verificó la contraseña de esta cuenta: repetir bcrypt solo sumaría latencia.
                passwordVerified: true,
            );

            return $tokens->respond($user, new UserResource($user), $request->boolean('remember'));
        });
    }

    /** Entra como superadministrador de la plataforma; devuelve null si el correo no es de una de esas cuentas. */
    private function loginPlatformAdmin(CentralLoginRequest $request, AccessTokens $tokens): ?JsonResponse
    {
        $admin = PlatformAdmin::query()
            ->where('email', $request->validated('email'))
            ->where('is_active', true)
            ->first();

        // Siempre se calcula un hash para que la respuesta no revele si el correo es de un superadministrador.
        $valid = Hash::check(
            (string) $request->validated('password'),
            $admin?->password ?? (self::$timingPad ??= Hash::make('relleno-de-tiempo')),
        );

        if ($admin === null || ! $valid) {
            return null;
        }

        return $tokens->respond($admin, new PlatformAdminResource($admin), $request->boolean('remember'));
    }

    /** Localiza el único negocio cuyas credenciales coinciden; nunca confirma si un correo existe. */
    private function resolveBusiness(CentralLoginRequest $request): Tenant
    {
        $password = (string) $request->validated('password');
        $slug = $request->validated('business_slug');

        // Única consulta entre negocios: solo lee lo necesario para decidir a cuál pertenece la cuenta.
        $candidates = DB::table('users')
            ->join('tenants', 'tenants.id', '=', 'users.tenant_id')
            ->where('users.email', $request->validated('email'))
            ->where('users.is_active', true)
            ->whereIn('users.role', User::STAFF_ROLES)
            ->where('tenants.is_active', true)
            ->whereNotIn('tenants.slug', config('tenancy.reserved_slugs'))
            ->when($slug, fn ($query) => $query->where('tenants.slug', $slug))
            ->orderBy('users.id')
            ->limit(self::MAX_CANDIDATES)
            ->get(['users.tenant_id', 'users.password']);

        if ($candidates->isEmpty()) {
            // Mantiene un tiempo de respuesta similar cuando el correo no existe.
            Hash::check($password, self::$timingPad ??= Hash::make('relleno-de-tiempo'));
        }

        $matches = $candidates
            ->filter(fn (object $candidate): bool => Hash::check($password, $candidate->password))
            ->pluck('tenant_id')->unique()->values();

        if ($matches->isEmpty()) {
            throw ValidationException::withMessages(['email' => 'El correo o la contraseña no son correctos.']);
        }

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'business_slug' => 'Esta cuenta existe en varios negocios. Indica el código de tu negocio.',
            ]);
        }

        return Tenant::query()->findOrFail($matches->first());
    }
}
