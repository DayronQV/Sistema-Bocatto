<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Valida el alta de un negocio con su administrador inicial; el slug y el logo se controlan aquí. */
class BusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'slug', 'tax_id', 'contact_email', 'contact_phone', 'address', 'city', 'admin_name', 'admin_email'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $value = trim($value);
                if (in_array($field, ['slug', 'contact_email', 'admin_email'], true)) {
                    $value = mb_strtolower($value);
                }
                $this->merge([$field => $value === '' && ! in_array($field, ['name', 'slug', 'admin_name', 'admin_email'], true) ? null : $value]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->profileRules(), [
            'slug' => [
                'required', 'string', 'max:63', 'regex:/\A[a-z0-9]+(-[a-z0-9]+)*\z/',
                Rule::notIn(config('tenancy.reserved_slugs')),
                Rule::unique('tenants', 'slug'),
            ],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'admin_password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
            'is_active' => ['prohibited'],
            'remove_logo' => ['prohibited'],
        ]);
    }

    /** @return array<string, mixed> */
    protected function profileRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'tax_id' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'string', 'email:rfc', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/\A[0-9+()\-\s]{6,30}\z/'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'logo' => ['sometimes', 'nullable', 'bail', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=2048,max_height=2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Usa solo minúsculas, números y guiones (por ejemplo: mister-chef).',
            'slug.not_in' => 'Este código está reservado por la plataforma.',
            'slug.unique' => 'Ya existe un negocio con este código.',
            'contact_phone.regex' => 'Escribe un teléfono válido, solo con números, espacios, + ( ) o guiones.',
            'logo.dimensions' => 'El logo debe medir entre 64 y 2048 píxeles por lado.',
            'logo.max' => 'El logo no puede pesar más de 2 MB.',
            'admin_password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }
}
