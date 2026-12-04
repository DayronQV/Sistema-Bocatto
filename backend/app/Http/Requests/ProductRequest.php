<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Valida precio, categoría e imagen sin aceptar rutas ni negocios del navegador. */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'description'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'category_id' => [$presence, 'required', 'integer', Rule::exists('categories', 'id')
                ->where('tenant_id', app(TenantContext::class)->id())],
            'name' => [$presence, 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'price' => [$presence, 'bail', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'is_available' => ['sometimes', 'required', 'boolean'],
            'image' => ['sometimes', 'nullable', 'bail', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
            'remove_image' => ['sometimes', 'boolean', Rule::prohibitedIf($this->hasFile('image'))],
            'id' => ['prohibited'],
            'tenant_id' => ['prohibited'],
            'image_path' => ['prohibited'],
        ];
    }
}
