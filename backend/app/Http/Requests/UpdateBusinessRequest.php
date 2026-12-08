<?php

namespace App\Http\Requests;

/** Edita los datos de un negocio; el código (subdominio) no cambia una vez creado. */
class UpdateBusinessRequest extends BusinessRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->profileRules(), [
            'slug' => ['prohibited'],
            'is_active' => ['sometimes', 'boolean'],
            'remove_logo' => ['sometimes', 'boolean'],
            'admin_name' => ['prohibited'],
            'admin_email' => ['prohibited'],
            'admin_password' => ['prohibited'],
        ]);
    }

    public function messages(): array
    {
        return parent::messages() + ['slug.prohibited' => 'El código del negocio no se puede cambiar.'];
    }
}
