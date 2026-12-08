<?php

$baseDomain = strtolower(
    trim((string) env('TENANCY_BASE_DOMAIN', 'localhost'))
);

return [
    'base_domain' => $baseDomain,

    'central_domains' => [
        $baseDomain,
        '127.0.0.1',
    ],

    'reserved_slugs' => [
        'www',
        'api',
        'admin',
        'app',
        // BOCATTO es la plataforma (el SaaS), no un negocio: su slug no puede pertenecer a ningún tenant.
        'bocatto',
    ],
];
