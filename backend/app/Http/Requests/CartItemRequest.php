<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** La cantidad es limitada y la revisión evita sobrescribir cambios de otra pestaña. */
class CartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'integer', Rule::exists('products', 'id')->where('tenant_id', app(TenantContext::class)->id())],
            'quantity' => [$this->isMethod('DELETE') ? 'sometimes' : 'required', 'integer', 'min:1', 'max:99'],
            'revision' => ['required', 'integer', 'min:1'],
            'tenant_id' => ['prohibited'], 'cart_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'price' => ['prohibited'], 'total' => ['prohibited'], 'guest_token_hash' => ['prohibited'],
        ];
    }
}
