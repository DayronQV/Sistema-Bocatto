<?php

return [
    // Superadministrador que crea el seeder. En producción la contraseña debe venir del entorno.
    'admin' => [
        'name' => env('PLATFORM_ADMIN_NAME', 'Superadministrador'),
        'email' => env('PLATFORM_ADMIN_EMAIL', 'superadmin@bocatto.example'),
        'password' => env('PLATFORM_ADMIN_PASSWORD'),
    ],
];
