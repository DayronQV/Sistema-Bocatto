<?php

namespace App\Http\Requests;

/** Comprueba las credenciales enviadas al iniciar sesión. */
class LoginRequest extends AccountRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', $this->passwordSafety()],
            'remember' => ['sometimes', 'boolean'],
        ];
    }
}
