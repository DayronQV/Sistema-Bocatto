<?php

return [
    // Superadministrador que crea el seeder. En producción la contraseña debe venir del entorno.
    'admin' => [
        'name' => env('PLATFORM_ADMIN_NAME', 'Superadministrador'),
        'email' => env('PLATFORM_ADMIN_EMAIL', 'superadmin@bocatto.example'),
        'password' => env('PLATFORM_ADMIN_PASSWORD'),
    ],

    // Carga los negocios de demostración (Fast Food y Burger City) fuera de local, por ejemplo en el
    // despliegue endurecido de compose.yaml que se usa para revisar el proyecto en otra máquina.
    'demo_data' => (bool) env('DEMO_DATA', false),
];
