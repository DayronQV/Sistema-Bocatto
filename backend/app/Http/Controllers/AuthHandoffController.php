<?php

namespace App\Http\Controllers;

use App\Http\Requests\HandoffExchangeRequest;
use App\Http\Resources\UserResource;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\AccessTokens;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lleva al personal desde el acceso central hasta la dirección de su negocio.
 * El token de una dirección no sirve en otra (el navegador no comparte `localStorage` entre subdominios),
 * así que el acceso central entrega un código de un solo uso y muy corto que el negocio cambia por un
 * token propio. Nunca viaja el token por la URL.
 */
class AuthHandoffController extends Controller
{
    /** Segundos de vida del código: lo justo para completar la redirección. */
    public const LIFETIME = 60;

    public function __construct(private readonly AccessTokens $tokens, private readonly TenantContext $context) {}

    /** Dominio central, con sesión del personal: crea el código y dice a qué negocio ir. */
    public function issue(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        abort_unless($user instanceof User && $token instanceof PersonalAccessToken, 401, 'Debes iniciar sesión para continuar.');

        $code = Str::random(48);
        Cache::put($this->key($code), [
            'user_id' => $user->id,
            'tenant_id' => $this->context->id(),
            'token_id' => $token->getKey(),
        ], self::LIFETIME);

        return response()->json(['data' => [
            'code' => $code,
            'business_slug' => $this->context->get()->slug,
            'expires_in' => self::LIFETIME,
        ]])->header('Cache-Control', 'no-store, private');
    }

    /** Dirección del negocio: cambia el código por un token propio y cierra el token del acceso central. */
    public function exchange(HandoffExchangeRequest $request): JsonResponse
    {
        $code = (string) $request->validated('code');
        $payload = Cache::get($this->key($code));

        // `add` solo tiene éxito una vez: dos solicitudes con el mismo código no pueden ganar a la vez.
        if (! is_array($payload) || ! Cache::add($this->key($code).':used', true, self::LIFETIME * 2)) {
            throw $this->expired();
        }
        Cache::forget($this->key($code));

        if ($payload['tenant_id'] !== $this->context->id()) {
            throw $this->expired();
        }

        $user = User::query()->whereKey($payload['user_id'])->where('is_active', true)
            ->whereIn('role', User::STAFF_ROLES)->first();
        $origin = PersonalAccessToken::query()->find($payload['token_id']);

        // El código solo vale si la sesión que lo pidió sigue abierta y sin cambios de acceso.
        if ($user === null || $origin === null || $origin->tokenable_id !== $user->id
            || (int) $origin->auth_version !== (int) $user->auth_version) {
            throw $this->expired();
        }

        $expiresAt = $origin->expires_at;
        $origin->delete();

        $token = $user->createToken('spa', ['role:'.$user->role], $expiresAt);

        return $this->tokens->respond($user, new UserResource($user), token: $token);
    }

    private function key(string $code): string
    {
        return 'auth-handoff:'.hash('sha256', $code);
    }

    private function expired(): ValidationException
    {
        return ValidationException::withMessages(['code' => 'El enlace de acceso venció. Inicia sesión de nuevo.']);
    }
}
