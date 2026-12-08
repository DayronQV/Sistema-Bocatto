<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Reúne las validaciones comunes de las cuentas sin aceptar permisos del navegador. */
abstract class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'email'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => $field === 'email' ? mb_strtolower(trim($value)) : trim($value)]);
            }
        }
    }

    abstract public function rules(): array;

    protected function protectedFields(): array
    {
        return [
            'id' => ['prohibited'],
            'tenant_id' => ['prohibited'],
            'role' => ['prohibited'],
            'auth_version' => ['prohibited'],
        ];
    }

    protected function passwordRules(): array
    {
        return ['required', 'string', 'min:8', 'confirmed', $this->passwordSafety()];
    }

    protected function passwordSafety(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                $fail('La contraseña es demasiado larga o contiene caracteres no permitidos.');
            }
        };
    }

    protected function currentPasswordRules(): array
    {
        return ['bail', 'required', 'string', $this->passwordSafety(), 'current_password:sanctum'];
    }
}
