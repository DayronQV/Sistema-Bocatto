<?php

namespace App\Http\Requests;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Valida el estado solicitado; el servidor comprueba después que la transición sea válida. */
class AdvanceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to_status' => ['required', 'string', Rule::in(array_values(Order::FULFILLMENT_FLOW))],
            'delivery_id' => ['nullable', 'integer'],
            'tenant_id' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'fulfillment_status' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'to_status.in' => 'El estado solicitado no forma parte del flujo de atención.',
        ];
    }
}
