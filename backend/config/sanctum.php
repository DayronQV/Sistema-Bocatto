<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dominios con sesión (no se usan)
    |--------------------------------------------------------------------------
    |
    | La plataforma autentica solo con tokens Bearer (API sin estado): no hay
    | sesiones ni cookies de autenticación, por lo que no se declaran dominios
    | con estado ni se usa el guard `web` como respaldo.
    |
    */

    'stateful' => [],

    'guard' => [],

    /*
    |--------------------------------------------------------------------------
    | Vigencia de los tokens
    |--------------------------------------------------------------------------
    |
    | Cada token guarda su propia fecha de vencimiento (`expires_at`): `token_lifetime`
    | son los minutos de un token normal y `remember_lifetime` los del que se emite con
    | "recordarme". `expiration` queda vacío para no recortar los tokens largos.
    |
    */

    'expiration' => null,

    'token_lifetime' => (int) env('SANCTUM_TOKEN_LIFETIME', 480),

    'remember_lifetime' => (int) env('SANCTUM_REMEMBER_LIFETIME', 60 * 24 * 30),

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'bct_'),

    'middleware' => [],

];
