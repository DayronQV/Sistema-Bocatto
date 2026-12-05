<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rule;

/** El administrador elige un rol del personal; nunca recibe el negocio desde el formulario. */
class CreateStaffUserRequest extends CreateAccountRequest
{
    public function rules(): array
    {
        return array_replace(parent::rules(), [
            'role' => ['required', 'string', Rule::in(User::STAFF_ROLES)],
        ]);
    }
}
