<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\FulfillmentController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\StaffUserController;
use Illuminate\Support\Facades\Route;

// Rutas del personal: se registran dentro de un grupo con token válido y negocio identificado,
// tanto en el subdominio de cada negocio como en el dominio central de la plataforma.
// El personal del negocio consulta y avanza la atención de los pedidos pagados.
Route::middleware('role:admin,dispatcher')->group(function (): void {
    Route::get('/despacho/repartidores', [FulfillmentController::class, 'couriers'])->name('api.fulfillment.couriers');
    Route::apiResource('despacho/pedidos', FulfillmentController::class)->only(['index', 'show'])
        ->parameters(['pedidos' => 'order'])->where(['order' => '[0-9]+'])->names('api.fulfillment');
    Route::get('/despacho/pedidos/{order}/comprobante', [FulfillmentController::class, 'invoice'])->whereNumber('order')->name('api.fulfillment.invoice');
    // Avanza el flujo de atención un paso (En preparación → En camino).
    Route::put('/despacho/pedidos/{order}/estado', [FulfillmentController::class, 'advance'])
        ->whereNumber('order')->middleware('throttle:fulfillment')->name('api.fulfillment.advance');
});

// El repartidor consulta y entrega únicamente los pedidos asignados a su cuenta.
Route::middleware('role:delivery')->group(function (): void {
    Route::apiResource('reparto/pedidos', DeliveryController::class)->only(['index', 'show'])
        ->parameters(['pedidos' => 'order'])->where(['order' => '[0-9]+'])->names('api.delivery');
    // Confirma la entrega (En camino → Entregado); solo el repartidor asignado.
    Route::put('/reparto/pedidos/{order}/estado', [DeliveryController::class, 'deliver'])
        ->whereNumber('order')->middleware('throttle:fulfillment')->name('api.delivery.deliver');
});

// Punto único para avanzar el estado de un pedido: según el rol delega en despacho o en reparto.
Route::put('/pedidos/{order}/estado', OrderStatusController::class)
    ->whereNumber('order')->middleware(['role:admin,dispatcher,delivery', 'throttle:fulfillment'])->name('api.orders.status');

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
