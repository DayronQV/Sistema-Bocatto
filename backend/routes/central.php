<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuthHandoffController;
use App\Http\Controllers\CentralAuthController;
use App\Http\Controllers\PlatformBusinessController;
use App\Http\Controllers\PlatformSessionController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TenantLogoController;
use Illuminate\Support\Facades\Route;

// Dominio central de la plataforma: acceso único del personal de todos los negocios.
// No hay registro público ni rutas de clientes. La API no tiene sesiones: se autentica con un token Bearer
// (Laravel Sanctum) y el negocio sale del `tenant_id` del token, no de la dirección.
Route::post('/auth/login', [CentralAuthController::class, 'login'])
    ->middleware('throttle:central-login')->name('api.auth.login');

// Indica si el token es de un superadministrador, del personal de un negocio o no hay token válido.
Route::get('/auth/scope', [PlatformSessionController::class, 'scope'])
    ->middleware('central.tenant:optional')->name('api.auth.scope');

// Superadministrador: registra y administra los negocios de la plataforma.
Route::middleware(['central.tenant:optional', 'auth:sanctum', 'platform.admin'])->prefix('platform')->group(function (): void {
    Route::get('/me', [PlatformSessionController::class, 'me'])->name('api.platform.me');
    Route::post('/logout', [PlatformSessionController::class, 'logout'])->name('api.platform.logout');
    Route::get('/businesses', [PlatformBusinessController::class, 'index'])->name('api.platform.businesses.index');
    Route::post('/businesses', [PlatformBusinessController::class, 'store'])
        ->middleware('throttle:platform-write')->name('api.platform.businesses.store');
    Route::get('/businesses/{tenant}', [PlatformBusinessController::class, 'show'])->whereNumber('tenant')->name('api.platform.businesses.show');
    Route::patch('/businesses/{tenant}', [PlatformBusinessController::class, 'update'])
        ->whereNumber('tenant')->middleware('throttle:platform-write')->name('api.platform.businesses.update');
    Route::get('/businesses/{tenant}/logo', [TenantLogoController::class, 'platform'])->whereNumber('tenant')->name('api.platform.businesses.logo');
});

Route::middleware(['central.tenant', 'auth:sanctum', 'account.active'])->group(function (): void {
    // Entrega un código de un solo uso para continuar en la dirección del propio negocio.
    Route::post('/auth/handoff', [AuthHandoffController::class, 'issue'])
        ->middleware('throttle:handoff')->name('api.auth.handoff');
    Route::get('/auth/business', TenantController::class)->name('api.auth.business');
    Route::get('/auth/business/logo', [TenantLogoController::class, 'current'])->name('api.auth.business.logo');
    Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
    Route::patch('/auth/profile', [AuthController::class, 'updateProfile'])
        ->middleware('throttle:account-sensitive')->name('api.auth.profile');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    Route::put('/auth/password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:account-sensitive')->name('api.auth.password');

    require __DIR__.'/staff.php';
});
