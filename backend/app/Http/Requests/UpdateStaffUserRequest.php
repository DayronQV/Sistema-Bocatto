<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

/** Valida datos y permisos del personal sin permitir cambiar contraseñas ni negocio. */
class UpdateStaffUserRequest extends AccountRequest
{
    public function rules(): array
    {
        return array_merge($this->protectedFields(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'string', 'email:rfc', 'max:254',
                Rule::unique('users', 'email')
                    ->where('tenant_id', app(TenantContext::class)->id())
                    ->ignore($this->route('user')->getKey()),
            ],
            'role' => ['required', 'string', Rule::in(User::STAFF_ROLES)],
            'is_active' => ['required', 'boolean'],
            'password' => ['prohibited'],
        ]);
    }
}
