<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\FulfillmentController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\StaffUserController;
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
        // El catálogo, sus imágenes y las compras requieren una cuenta activa.
        Route::get('/catalog/categories', [CatalogController::class, 'categories'])->name('api.catalog.categories');
        Route::get('/catalog/products', [CatalogController::class, 'products'])->name('api.catalog.products.index');
        Route::get('/catalog/products/{product}/image', ProductImageController::class)->name('api.catalog.products.image');
        Route::get('/catalog/products/{product}', [CatalogController::class, 'show'])->name('api.catalog.products.show');
        Route::middleware('role:customer')->group(function (): void {
            Route::get('/cart', [CartController::class, 'show'])->name('api.cart.show');
            Route::post('/cart/items', [CartController::class, 'store'])->name('api.cart.items.store');
            Route::patch('/cart/items/{product}', [CartController::class, 'update'])->whereNumber('product')->name('api.cart.items.update');
            Route::delete('/cart/items/{product}', [CartController::class, 'destroy'])->whereNumber('product')->name('api.cart.items.destroy');
            Route::get('/payment-cards', [PaymentController::class, 'cards'])->name('api.payments.cards');
            Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->whereNumber('order')->middleware('throttle:payments')->name('api.payments.store');
            Route::post('/cart/reopen', [CartController::class, 'reopen'])->name('api.cart.reopen');
            Route::get('/orders', [OrderController::class, 'index'])->name('api.orders.index');
            Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('api.orders.show');
            Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:account-sensitive')->name('api.orders.store');
        });
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::patch('/auth/profile', [AuthController::class, 'updateProfile'])
            ->middleware('throttle:account-sensitive')->name('api.auth.profile');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
        Route::put('/auth/password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:account-sensitive')->name('api.auth.password');

        // El personal del negocio consulta y avanza la atención de los pedidos pagados.
        Route::middleware('role:admin,dispatcher')->group(function (): void {
            Route::get('/fulfillment/orders', [FulfillmentController::class, 'index'])->name('api.fulfillment.index');
            Route::get('/fulfillment/orders/{order}', [FulfillmentController::class, 'show'])->whereNumber('order')->name('api.fulfillment.show');
            Route::post('/fulfillment/orders/{order}/status', [FulfillmentController::class, 'advance'])
                ->whereNumber('order')->middleware('throttle:fulfillment')->name('api.fulfillment.advance');
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::get('/admin/products/{product}/image', ProductImageController::class)->name('api.admin.products.image');
            Route::apiResource('/admin/categories', CategoryController::class)
                ->except('destroy')->names('api.admin.categories');
            Route::apiResource('/admin/products', ProductController::class)
                ->except('destroy')->names('api.admin.products');
            Route::apiResource('/users', StaffUserController::class)
                ->except('destroy')->names('api.users');
        });
    });
});
