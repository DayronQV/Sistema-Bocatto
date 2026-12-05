<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentAttemptResource;
use App\Models\DemoCard;
use App\Services\DemoPayments;
use Illuminate\Http\JsonResponse;

/** Permite al cliente pagar sus pedidos y consultar únicamente las tarjetas de prueba de su negocio. */
class PaymentController extends Controller
{
    public function cards(): JsonResponse
    {
        return response()->json(['data' => DemoCard::orderBy('id')->get()->map(fn (DemoCard $card): array => [
            'last_four' => $card->last_four, 'holder_name' => $card->holder_name,
            'expiry' => $card->expires_on->format('m/y'), 'balance' => $card->balance, 'is_active' => $card->is_active,
        ])]);
    }

    public function store(PaymentRequest $request, int $order, DemoPayments $payments): JsonResponse
    {
        $result = $payments->pay($request, $order, $request->validated());
        $result['order']->load('items', 'approvedPayment.card', 'statusHistory')->loadCount('paymentAttempts');

        return response()->json(['data' => [
            'attempt' => (new PaymentAttemptResource($result['attempt']->load('card')))->resolve($request),
            'order' => (new OrderResource($result['order']))->resolve($request),
        ]], $result['created'] ? 201 : 200);
    }
}
