<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

/** Permite editar los datos propios, sin cambiar permisos ni pertenencia al negocio. */
class UpdateProfileRequest extends AccountRequest
{
    public function rules(): array
    {
        return array_merge($this->protectedFields(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'string', 'email:rfc', 'max:254',
                Rule::unique('users', 'email')
                    ->where('tenant_id', app(TenantContext::class)->id())
                    ->ignore($this->user()->getKey()),
            ],
            'current_password' => $this->input('email') !== $this->user()->email
                ? $this->currentPasswordRules()
                : ['nullable', 'string', $this->passwordSafety()],
            'is_active' => ['prohibited'],
            'password' => ['prohibited'],
        ]);
    }
}
