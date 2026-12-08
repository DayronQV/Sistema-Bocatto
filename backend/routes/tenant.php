<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuthHandoffController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TenantLogoController;
use Illuminate\Support\Facades\Route;

// Devuelve solo la información pública del negocio identificado por el middleware.
Route::get('/tenant', TenantController::class)->name('api.tenant.show');
Route::get('/tenant/logo', [TenantLogoController::class, 'current'])->name('api.tenant.logo');

// La API no tiene sesiones: el acceso usa un token Bearer (Laravel Sanctum) emitido al iniciar sesión.
Route::middleware([])->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:account-login')->name('api.auth.login');
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:account-register')->name('api.auth.register');

    // El personal llega desde el acceso central con un código de un solo uso que aquí se cambia por un token.
    Route::post('/auth/exchange', [AuthHandoffController::class, 'exchange'])
        ->middleware('throttle:handoff')->name('api.auth.exchange');

    // El menú del negocio es público: cualquiera puede verlo sin cuenta (solo lectura, con límite de uso).
    Route::middleware('throttle:catalog')->group(function (): void {
        Route::get('/catalog/categories', [CatalogController::class, 'categories'])->name('api.catalog.categories');
        Route::get('/catalog/products', [CatalogController::class, 'products'])->name('api.catalog.products.index');
        Route::get('/catalog/products/{product}/image', ProductImageController::class)->name('api.catalog.products.image');
        Route::get('/catalog/products/{product}', [CatalogController::class, 'show'])->name('api.catalog.products.show');
    });

    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        // Comprar, el carrito del cliente y los pedidos sí requieren una cuenta activa.
        Route::middleware('role:customer')->group(function (): void {
            Route::get('/cart', [CartController::class, 'show'])->name('api.cart.show');
            Route::post('/cart/items', [CartController::class, 'store'])->name('api.cart.items.store');
            Route::patch('/cart/items/{product}', [CartController::class, 'update'])->whereNumber('product')->name('api.cart.items.update');
            Route::delete('/cart/items/{product}', [CartController::class, 'destroy'])->whereNumber('product')->name('api.cart.items.destroy');
            Route::get('/tarjetas-pago', [PaymentController::class, 'cards'])->name('api.payments.cards');
            Route::post('/pedidos/{order}/pagos', [PaymentController::class, 'store'])->whereNumber('order')->middleware('throttle:payments')->name('api.payments.store');
            Route::post('/cart/reopen', [CartController::class, 'reopen'])->name('api.cart.reopen');
            // Recurso «pedidos»: listar, ver detalle y crear (el cliente no modifica ni borra pedidos).
            Route::apiResource('pedidos', OrderController::class)->only(['index', 'show'])
                ->parameters(['pedidos' => 'order'])->where(['order' => '[0-9]+'])->names('api.orders');
            Route::apiResource('pedidos', OrderController::class)->only('store')
                ->middleware('throttle:account-sensitive')->names('api.orders');
            Route::get('/pedidos/{order}/comprobante', [OrderController::class, 'invoice'])->whereNumber('order')->name('api.orders.invoice');
        });
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::patch('/auth/profile', [AuthController::class, 'updateProfile'])
            ->middleware('throttle:account-sensitive')->name('api.auth.profile');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
        Route::put('/auth/password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:account-sensitive')->name('api.auth.password');

        // El personal consulta pedidos, entregas, catálogo y usuarios (ver routes/staff.php).
        require __DIR__.'/staff.php';
    });
});
