<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::get('/status', function (): JsonResponse {
    return response()->json([
        'data' => [
            'status' => 'ok',
            'message' => 'Estamos preparando la plataforma. Los catálogos y las compras estarán disponibles más adelante.',
        ],
    ]);
})->name('api.status');

// El personal entra por el dominio central; estas rutas se registran primero para atenderlo allí.
foreach (array_values(config('tenancy.central_domains')) as $index => $domain) {
    Route::domain($domain)->name('central.'.$index.'.')->group(__DIR__.'/central.php');
}

// Las rutas de negocio se atienden después de identificar su subdominio.
Route::middleware('tenant')->group(__DIR__.'/tenant.php');
