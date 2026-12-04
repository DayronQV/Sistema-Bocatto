<?php

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/status', function (): JsonResponse {
    return response()->json([
        'data' => [
            'status' => 'ok',
            'message' => 'Estamos preparando la plataforma. Los catálogos y las compras estarán disponibles más adelante.',
        ],
    ]);
})->name('api.status');

// Muestra solo el nombre y el slug del negocio identificado por el middleware.
Route::middleware('tenant')->group(function (): void {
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
});
