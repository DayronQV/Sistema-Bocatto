<?php

return [
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',
    'email' => 'Ingresa un correo electrónico válido.',
    'confirmed' => 'La confirmación de la contraseña no coincide.',
    'unique' => 'El correo electrónico ya está registrado en este negocio.',
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'prohibited' => 'El campo :attribute no puede enviarse en esta operación.',
    'current_password' => 'La contraseña actual no es correcta.',
    'max' => ['string' => 'El campo :attribute no debe superar :max caracteres.'],
    'min' => ['string' => 'El campo :attribute debe tener al menos :min caracteres.'],
    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo electrónico',
        'password' => 'contraseña',
        'password_confirmation' => 'confirmación de contraseña',
        'current_password' => 'contraseña actual',
        'is_active' => 'estado de la cuenta',
    ],
];
