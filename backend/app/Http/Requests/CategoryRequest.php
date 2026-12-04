<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** El nombre y el estado se reciben del formulario; el negocio lo fija el servidor. */
class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'id' => ['prohibited'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
