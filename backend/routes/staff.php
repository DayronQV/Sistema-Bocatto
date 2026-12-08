<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\FulfillmentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\StaffUserController;
use Illuminate\Support\Facades\Route;

// Rutas del personal: se registran dentro de un grupo con token válido y negocio identificado,
// tanto en el subdominio de cada negocio como en el dominio central de la plataforma.
// El personal del negocio consulta y avanza la atención de los pedidos pagados.
Route::middleware('role:admin,dispatcher')->group(function (): void {
    Route::get('/fulfillment/orders', [FulfillmentController::class, 'index'])->name('api.fulfillment.index');
    Route::get('/fulfillment/couriers', [FulfillmentController::class, 'couriers'])->name('api.fulfillment.couriers');
    Route::get('/fulfillment/orders/{order}', [FulfillmentController::class, 'show'])->whereNumber('order')->name('api.fulfillment.show');
    Route::get('/fulfillment/orders/{order}/invoice', [FulfillmentController::class, 'invoice'])->whereNumber('order')->name('api.fulfillment.invoice');
    Route::post('/fulfillment/orders/{order}/status', [FulfillmentController::class, 'advance'])
        ->whereNumber('order')->middleware('throttle:fulfillment')->name('api.fulfillment.advance');
});

// El repartidor consulta y entrega únicamente los pedidos asignados a su cuenta.
Route::middleware('role:delivery')->group(function (): void {
    Route::get('/delivery/orders', [DeliveryController::class, 'index'])->name('api.delivery.index');
    Route::get('/delivery/orders/{order}', [DeliveryController::class, 'show'])->whereNumber('order')->name('api.delivery.show');
    Route::post('/delivery/orders/{order}/delivered', [DeliveryController::class, 'deliver'])
        ->whereNumber('order')->middleware('throttle:fulfillment')->name('api.delivery.deliver');
});

Route::middleware('role:admin')->group(function (): void {
    Route::get('/admin/dashboard', DashboardController::class)->name('api.admin.dashboard');
    Route::get('/admin/products/{product}/image', ProductImageController::class)->name('api.admin.products.image');
    Route::apiResource('/admin/categories', CategoryController::class)
        ->except('destroy')->names('api.admin.categories');
    Route::apiResource('/admin/products', ProductController::class)
        ->except('destroy')->names('api.admin.products');
    Route::apiResource('/users', StaffUserController::class)
        ->except('destroy')->names('api.users');
});
