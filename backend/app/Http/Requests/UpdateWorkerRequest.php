<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

/** Modifica los datos y el estado del trabajador sin cambiar su rol o negocio. */
class UpdateWorkerRequest extends AccountRequest
{
    public function rules(): array
    {
        return array_merge($this->protectedFields(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'string', 'email:rfc', 'max:254',
                Rule::unique('users', 'email')
                    ->where('tenant_id', app(TenantContext::class)->id())
                    ->ignore($this->route('worker')->getKey()),
            ],
            'is_active' => ['required', 'boolean'],
            'password' => ['prohibited'],
        ]);
    }
}
