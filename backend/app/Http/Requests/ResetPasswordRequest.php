<?php

namespace App\Http\Requests;

/** El administrador confirma su identidad antes de restablecer otra cuenta. */
class ResetPasswordRequest extends AccountRequest
{
    public function rules(): array
    {
        return array_merge($this->protectedFields(), [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'current_password' => $this->currentPasswordRules(),
            'password' => $this->passwordRules(),
        ]);
    }
}
