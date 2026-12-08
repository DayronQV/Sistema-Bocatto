<?php

namespace App\Http\Requests;

/** Credenciales del personal en el dominio central; el código del negocio solo desempata correos repetidos. */
class CentralLoginRequest extends LoginRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'business_slug' => ['nullable', 'string', 'max:63', 'regex:/\A[a-z0-9]+(-[a-z0-9]+)*\z/'],
        ]);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $slug = $this->input('business_slug');
        if (is_string($slug)) {
            $this->merge(['business_slug' => mb_strtolower(trim($slug)) ?: null]);
        }
    }
}
