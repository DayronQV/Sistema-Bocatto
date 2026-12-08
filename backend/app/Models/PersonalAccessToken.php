<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Token de acceso de Sanctum con el negocio al que pertenece la cuenta y su versión de acceso.
 * No usa el filtro por negocio: se consulta antes de saber a qué negocio pertenece la solicitud.
 */
class PersonalAccessToken extends SanctumToken
{
    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'tenant_id', 'auth_version'];

    protected static function booted(): void
    {
        static::creating(function (self $token): void {
            $account = $token->tokenable;

            if ($account instanceof User) {
                $token->tenant_id = $account->tenant_id;
                $token->auth_version = $account->auth_version;
            }
        });
    }
}
