<?php

namespace App\Http\Controllers;

use App\Http\Resources\FulfillmentOrderResource;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** El repartidor consulta y entrega únicamente los pedidos que le fueron asignados. */
class DeliveryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manageDeliveries', Order::class);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['on_way', 'delivered'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $mine = Order::where('payment_status', 'paid')->where('delivery_id', $request->user()->id);

        $orders = (clone $mine)
            ->withCount('items')
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('fulfillment_status', $status))
            ->when($validated['search'] ?? null, function ($query, string $term): void {
                $term = trim($term);
                $query->where(function ($inner) use ($term): void {
                    $inner->where('billing_name', 'ilike', '%'.$term.'%');
                    if (ctype_digit($term)) {
                        $inner->orWhere('id', (int) $term);
                    }
                });
            })
            // Lo pendiente primero: en preparación, luego en camino y al final lo entregado; dentro de cada grupo, lo más reciente.
            ->orderByRaw(Order::PRIORITY_ORDER_SQL)
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 5);

        $byStatus = (clone $mine)->selectRaw('fulfillment_status, count(*) as total')
            ->groupBy('fulfillment_status')->pluck('total', 'fulfillment_status');

        return FulfillmentOrderResource::collection($orders)->additional(['stats' => [
            'total' => (int) $byStatus->sum(),
            'on_way' => (int) ($byStatus['on_way'] ?? 0),
            'delivered' => (int) ($byStatus['delivered'] ?? 0),
        ]]);
    }

    public function show(int $order): FulfillmentOrderResource
    {
        $order = Order::where('payment_status', 'paid')->findOrFail($order);
        Gate::authorize('viewAssigned', $order);

        return new FulfillmentOrderResource($order->load('items.product.category', 'statusHistory.actor', 'delivery')->loadCount('items'));
    }

    /** Marca como «Entregado» un pedido asignado que está en camino. */
    public function deliver(Request $request, int $order): FulfillmentOrderResource
    {
        $locked = Order::where('payment_status', 'paid')->findOrFail($order);
        Gate::authorize('deliver', $locked);

        $updated = DB::transaction(function () use ($request, $order): Order {
            $locked = Order::whereKey($order)->lockForUpdate()->firstOrFail();
            abort_unless(
                $locked->payment_status === 'paid'
                    && $locked->superseded_at === null
                    && (int) $locked->delivery_id === (int) $request->user()->id
                    && $locked->fulfillment_status === 'on_way',
                409,
                'Este pedido no está disponible para marcar como entregado.'
            );

            OrderStatusHistory::create([
                'order_id' => $locked->id,
                'actor_id' => $request->user()->id,
                'from_status' => 'on_way',
                'to_status' => 'delivered',
            ]);
            $locked->fulfillment_status = 'delivered';
            $locked->save();

            Log::info('delivery.delivered', [
                'tenant_id' => app(TenantContext::class)->id(),
                'actor_id' => $request->user()->id,
                'order_id' => $locked->id,
            ]);

            return $locked;
        });

        return new FulfillmentOrderResource($updated->load('items.product.category', 'statusHistory.actor', 'delivery')->loadCount('items'));
    }
}
