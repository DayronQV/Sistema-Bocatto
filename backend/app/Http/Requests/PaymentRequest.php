<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Valida el formulario del simulador; nunca admite que el navegador decida el importe o resultado. */
class PaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['card_number', 'holder_name', 'expiry', 'cvv'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'card_number' ? str_replace(' ', '', $value) : $value]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'card_number' => ['required', 'string', 'regex:/^[0-9]{16}$/D'],
            'holder_name' => ['required', 'string', 'max:150', 'min:3'],
            'expiry' => ['required', 'string', 'regex:/^(0[1-9]|1[0-2])\/[0-9]{2}$/D'],
            'cvv' => ['required', 'string', 'regex:/^[0-9]{3}$/D'],
            'tenant_id' => ['prohibited'], 'customer_id' => ['prohibited'], 'demo_card_id' => ['prohibited'],
            'amount' => ['prohibited'], 'total' => ['prohibited'], 'outcome' => ['prohibited'],
            'payment_status' => ['prohibited'], 'fulfillment_status' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'card_number.regex' => 'Ingresa los 16 dígitos de una tarjeta ficticia habilitada.',
            'expiry.regex' => 'Usa el formato MM/AA de la tarjeta ficticia.',
            'cvv.regex' => 'Ingresa el código ficticio de 3 dígitos.',
        ];
    }
}
