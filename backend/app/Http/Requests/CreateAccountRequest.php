<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

/** Valida una cuenta nueva; el controlador asigna su negocio y su rol. */
class CreateAccountRequest extends AccountRequest
{
    public function rules(): array
    {
        return array_merge($this->protectedFields(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'string', 'email:rfc', 'max:254',
                Rule::unique('users', 'email')->where('tenant_id', app(TenantContext::class)->id()),
            ],
            'password' => $this->passwordRules(),
            'is_active' => ['prohibited'],
        ]);
    }
}
