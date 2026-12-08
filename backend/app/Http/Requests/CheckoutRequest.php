<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Solicita cédula y dirección, sin ciudades ni datos de tarjeta. */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['billing_name', 'billing_email', 'document_number', 'delivery_phone', 'delivery_address', 'delivery_reference'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => $field === 'billing_email' ? mb_strtolower(trim($this->input($field))) : trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'checkout_key' => ['required', 'uuid'],
            'cart_revision' => ['required', 'integer', 'min:1'],
            'cart_fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'billing_name' => ['required', 'string', 'min:3', 'max:180'],
            'billing_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'document_number' => ['required', 'string', 'regex:/^[0-9]{10}$/D'],
            'delivery_phone' => ['required', 'string', 'regex:/^09[0-9]{8}$/D'],
            'delivery_address' => ['required', 'string', 'min:5', 'max:255'],
            'delivery_reference' => ['required', 'string', 'min:3', 'max:255'],
            'delivery_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:delivery_lng'],
            'delivery_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:delivery_lat'],
            'tenant_id' => ['prohibited'], 'customer_id' => ['prohibited'], 'cart_id' => ['prohibited'],
            'total' => ['prohibited'], 'payment_status' => ['prohibited'], 'fulfillment_status' => ['prohibited'],
            'delivery_city' => ['prohibited'], 'document_type' => ['prohibited'],
            'card_number' => ['prohibited'], 'cvv' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'document_number.regex' => 'Ingresa los 10 dígitos de la cédula.',
            'delivery_phone.regex' => 'Ingresa un celular de 10 dígitos que comience con 09.',
        ];
    }
}
