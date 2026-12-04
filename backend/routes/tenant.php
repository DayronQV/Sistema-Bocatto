<?php

use App\Http\Controllers\AdminPasswordController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\WorkerController;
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

// Las sesiones y la protección CSRF se aplican también a la API del frontend.
Route::middleware('web')->group(function (): void {
    Route::get('/auth/csrf', [AuthController::class, 'csrf'])->name('api.auth.csrf');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:account-login')->name('api.auth.login');
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:account-register')->name('api.auth.register');

    Route::middleware('account.active')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
        Route::put('/auth/password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:account-sensitive')->name('api.auth.password');

        Route::middleware('role:admin')->group(function (): void {
            Route::get('/workers', [WorkerController::class, 'index'])->name('api.workers.index');
            Route::post('/workers', [WorkerController::class, 'store'])->name('api.workers.store');
            Route::get('/workers/{worker}', [WorkerController::class, 'show'])->name('api.workers.show');
            Route::patch('/workers/{worker}', [WorkerController::class, 'update'])->name('api.workers.update');
            Route::post('/admin/password-resets', [AdminPasswordController::class, 'store'])
                ->middleware('throttle:account-sensitive')->name('api.admin.password-reset');
        });
    });
});
