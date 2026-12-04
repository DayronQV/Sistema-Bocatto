<?php

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Devuelve solo la información pública del negocio identificado por el middleware.
Route::get('/tenant', function (Request $request): JsonResponse {
    /** @var Tenant $tenant */
    $tenant = $request->attributes->get('tenant');

    return response()->json([
        'data' => [
            'name' => $tenant->name,
            'slug' => $tenant->slug,
        ],
    ]);
})->name('api.tenant.show');
