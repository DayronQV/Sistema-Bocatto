<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Checkout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** El cliente registra y consulta sus propios pedidos, sin procesar pagos. */
class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection(Order::where('customer_id', $request->user()->id)->with('items')->withCount('paymentAttempts')->orderByDesc('id')->paginate(10));
    }

    public function show(Request $request, int $order): OrderResource
    {
        $order = Order::where('customer_id', $request->user()->id)->findOrFail($order);
        Gate::authorize('view', $order);

        return new OrderResource($order->load('items', 'approvedPayment.card', 'statusHistory')->loadCount('paymentAttempts'));
    }

    public function store(CheckoutRequest $request, Checkout $checkout): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);
        $result = $checkout->place($request, $request->validated());

        return (new OrderResource($result['order']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }
}
