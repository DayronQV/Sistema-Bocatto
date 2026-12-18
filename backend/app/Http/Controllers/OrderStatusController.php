<?php

namespace App\Http\Controllers;

use App\Http\Resources\FulfillmentOrderResource;
use Illuminate\Http\Request;

/**
 * Punto único PUT /pedidos/{id}/estado para avanzar el flujo de un pedido pagado. Delega según el rol en la
 * misma lógica de las rutas de despacho y reparto: el administrador o despachador lo pasa al siguiente paso
 * (En preparación → En camino, con repartidor) y el repartidor asignado confirma la entrega.
 */
class OrderStatusController extends Controller
{
    public function __invoke(Request $request, int $order): FulfillmentOrderResource
    {
        if ($request->user()->role === 'delivery') {
            return app()->call([app(DeliveryController::class), 'deliver'], ['order' => $order]);
        }

        return app()->call([app(FulfillmentController::class), 'advance'], ['order' => $order]);
    }
}
