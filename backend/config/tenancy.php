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
    ],
];
