<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Checkout;
use App\Services\InvoiceGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** El cliente registra y consulta sus propios pedidos, sin procesar pagos. */
class OrderController extends Controller
{
    /** El historial del cliente lista solo sus pedidos pagados (un pedido se registra al pagarse). */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        $paid = Order::where('customer_id', $request->user()->id)->where('payment_status', 'paid');

        $orders = (clone $paid)->with('items')->withCount('paymentAttempts');

        if (in_array($request->query('status'), ['preparing', 'on_way', 'delivered'], true)) {
            $orders->where('fulfillment_status', $request->query('status'));
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $digits = ltrim($search, '#');
            $orders->where(function ($query) use ($search, $digits): void {
                if ($digits !== '' && ctype_digit($digits)) {
                    $query->orWhere('id', (int) $digits);
                }
                $query->orWhereHas('items', fn ($items) => $items->where('product_name', 'ilike', OrderItem::containsPattern($search)));
            });
        }

        $since = match ($request->query('range')) {
            'today' => now('America/Guayaquil')->startOfDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };
        if ($since !== null) {
            $orders->where('created_at', '>=', $since);
        }

        $orders = $orders->orderByDesc('id')->paginate(10);

        return OrderResource::collection($orders)->additional(['stats' => [
            'total' => (clone $paid)->count(),
            'preparing' => (clone $paid)->where('fulfillment_status', 'preparing')->count(),
            'on_way' => (clone $paid)->where('fulfillment_status', 'on_way')->count(),
            'delivered' => (clone $paid)->where('fulfillment_status', 'delivered')->count(),
        ]]);
    }

    public function show(Request $request, int $order): OrderResource
    {
        $order = Order::where('customer_id', $request->user()->id)->findOrFail($order);
        Gate::authorize('view', $order);

        return new OrderResource($order->load('items.product.category', 'approvedPayment.card', 'statusHistory')->loadCount('paymentAttempts'));
    }

    /** El cliente descarga el comprobante en PDF de uno de sus pedidos pagados. */
    public function invoice(Request $request, int $order, InvoiceGenerator $invoices): StreamedResponse
    {
        $order = Order::where('customer_id', $request->user()->id)->where('payment_status', 'paid')->findOrFail($order);
        Gate::authorize('view', $order);

        return $invoices->download($order);
    }

    public function store(CheckoutRequest $request, Checkout $checkout): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);
        $result = $checkout->place($request, $request->validated());

        return (new OrderResource($result['order']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }
}
