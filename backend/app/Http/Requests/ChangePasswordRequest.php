<?php

namespace App\Http\Requests;

/** Exige la contraseña actual antes de cambiar la propia clave. */
class ChangePasswordRequest extends AccountRequest
{
    public function rules(): array
    {
        return array_merge($this->protectedFields(), [
            'current_password' => $this->currentPasswordRules(),
            'password' => $this->passwordRules(),
        ]);
    }
}
