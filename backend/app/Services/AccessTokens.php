<?php

namespace App\Services;

use App\Models\PersonalAccessToken;
use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\NewAccessToken;

/** Emite, entrega y revoca los tokens de acceso (Laravel Sanctum) de las cuentas. */
class AccessTokens
{
    /** Crea un token nuevo; con "recordarme" dura más tiempo. */
    public function issue(User|PlatformAdmin $account, bool $remember = false): NewAccessToken
    {
        $minutes = (int) config($remember ? 'sanctum.remember_lifetime' : 'sanctum.token_lifetime');
        $abilities = $account instanceof User ? ['role:'.$account->role] : ['platform'];

        return $account->createToken('spa', $abilities, now()->addMinutes($minutes));
    }

    /** Respuesta de inicio de sesión: los datos de la cuenta y el token que enviará el frontend. */
    public function respond(User|PlatformAdmin $account, JsonResource $resource, bool $remember = false, int $status = 200, ?NewAccessToken $token = null): JsonResponse
    {
        $token ??= $this->issue($account, $remember);

        return $resource->additional(['meta' => [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ]])->response()->setStatusCode($status)->header('Cache-Control', 'no-store, private');
    }

    /** Cierra solo el token usado en la solicitud actual. */
    public function revokeCurrent(User|PlatformAdmin $account): void
    {
        $token = $account->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /**
     * Tras cambiar la contraseña o el correo: el token actual adopta la nueva versión de acceso y se
     * revocan todos los demás tokens de la cuenta.
     */
    public function rotate(User $current, User $updated): void
    {
        $token = $current->currentAccessToken();
        $others = $updated->tokens();

        if ($token instanceof PersonalAccessToken) {
            $others->whereKeyNot($token->getKey());
        }
        $others->delete();

        if ($token instanceof PersonalAccessToken) {
            $token->forceFill(['auth_version' => $updated->auth_version])->save();
        }
    }
}
