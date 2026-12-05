<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** El cliente elige su selección; el navegador no decide quién es su propietario. */
class ResolveCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'choice' => ['required', Rule::in(['account', 'guest'])],
            'account_revision' => ['required', 'integer', 'min:1'],
            'guest_revision' => ['required', 'integer', 'min:1'],
            'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'], 'cart_id' => ['prohibited'],
        ];
    }
}
