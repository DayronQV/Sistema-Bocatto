<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Código de un solo uso que entrega el acceso central. */
class HandoffExchangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'size:48', 'regex:/\A[A-Za-z0-9]+\z/'],
        ];
    }
}
