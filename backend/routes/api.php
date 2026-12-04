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

// Las rutas de negocio se atienden después de identificar su subdominio.
Route::middleware('tenant')->group(__DIR__.'/tenant.php');
