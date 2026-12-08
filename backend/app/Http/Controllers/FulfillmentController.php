<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdvanceOrderRequest;
use App\Http\Resources\FulfillmentOrderResource;
use App\Http\Resources\UserResource;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\InvoiceGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** El administrador y el despachador consultan los pedidos del negocio y avanzan los pagados. */
class FulfillmentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manageFulfillment', Order::class);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['preparing', 'on_way', 'delivered'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        // Un pedido existe para la atención solo cuando ya está pagado.
        $orders = Order::where('payment_status', 'paid')
            ->with('delivery')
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

        // Una sola consulta agrupada en lugar de cuatro conteos.
        $byStatus = Order::where('payment_status', 'paid')
            ->selectRaw('fulfillment_status, count(*) as total')
            ->groupBy('fulfillment_status')->pluck('total', 'fulfillment_status');

        return FulfillmentOrderResource::collection($orders)->additional(['stats' => [
            'total' => (int) $byStatus->sum(),
            'preparing' => (int) ($byStatus['preparing'] ?? 0),
            'on_way' => (int) ($byStatus['on_way'] ?? 0),
            'delivered' => (int) ($byStatus['delivered'] ?? 0),
        ]]);
    }

    public function show(int $order): FulfillmentOrderResource
    {
        $order = Order::where('payment_status', 'paid')->findOrFail($order);
        Gate::authorize('viewFulfillment', $order);

        return new FulfillmentOrderResource($order->load('items.product.category', 'statusHistory.actor', 'delivery')->loadCount('items'));
    }

    /** El personal descarga el comprobante de un pedido pagado de su negocio. */
    public function invoice(int $order, InvoiceGenerator $invoices): StreamedResponse
    {
        $order = Order::where('payment_status', 'paid')->findOrFail($order);
        Gate::authorize('viewFulfillment', $order);

        return $invoices->download($order);
    }

    /** Lista los repartidores activos del negocio para asignarlos a un pedido. */
    public function couriers(): AnonymousResourceCollection
    {
        Gate::authorize('manageFulfillment', Order::class);

        return UserResource::collection(User::where('role', 'delivery')->where('is_active', true)->orderBy('name')->get());
    }

    /** Avanza un paso el flujo de atención y registra responsable y fecha, sin tocar el pago. */
    public function advance(AdvanceOrderRequest $request, int $order): FulfillmentOrderResource
    {
        $locked = Order::where('payment_status', 'paid')->findOrFail($order);
        Gate::authorize('advanceFulfillment', $locked);

        $updated = DB::transaction(function () use ($request, $order): Order {
            $locked = Order::whereKey($order)->lockForUpdate()->firstOrFail();
            abort_unless($locked->payment_status === 'paid' && $locked->superseded_at === null, 409, 'Este pedido no está habilitado para atención.');

            $current = $locked->fulfillment_status;
            $next = Order::FULFILLMENT_FLOW[$current] ?? null;
            abort_if($next === null, 409, 'El pedido ya fue entregado y no admite más cambios.');
            abort_unless($request->validated('to_status') === $next, 409, 'Ese estado no es el siguiente paso del pedido.');
            // Marcar «Entregado» es responsabilidad exclusiva del repartidor asignado.
            abort_if($next === 'delivered', 403, 'La entrega la confirma el repartidor asignado.');

            // Pasar a «En camino» exige asignar un repartidor activo del negocio.
            if ($next === 'on_way') {
                $courierId = (int) ($request->validated('delivery_id') ?? 0);
                if ($courierId <= 0) {
                    throw ValidationException::withMessages(['delivery_id' => 'Selecciona un repartidor para enviar el pedido.']);
                }
                $courier = User::where('role', 'delivery')->where('is_active', true)->whereKey($courierId)->lockForUpdate()->first();
                if ($courier === null) {
                    throw ValidationException::withMessages(['delivery_id' => 'El repartidor seleccionado no está disponible.']);
                }
                $locked->delivery_id = $courier->id;
            }

            OrderStatusHistory::create([
                'order_id' => $locked->id,
                'actor_id' => $request->user()->id,
                'from_status' => $current,
                'to_status' => $next,
            ]);
            $locked->fulfillment_status = $next;
            $locked->save();

            Log::info('fulfillment.advanced', [
                'tenant_id' => app(TenantContext::class)->id(),
                'actor_id' => $request->user()->id,
                'order_id' => $locked->id,
                'from_status' => $current,
                'to_status' => $next,
            ]);

            return $locked;
        });

        return new FulfillmentOrderResource($updated->load('items', 'statusHistory.actor', 'delivery')->loadCount('items'));
    }
}
