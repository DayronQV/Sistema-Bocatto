<?php

namespace Database\Seeders;

/** Negocio de demostración «Fast Food»: logo, administrador, menú con imágenes y tarjetas ficticias. */
class FastFoodSeeder extends DemoBusinessSeeder
{
    public const SLUG = 'fast-food';

    public const ADMIN_EMAIL = 'fastfood@gmail.com';

    protected function slug(): string
    {
        return self::SLUG;
    }

    protected function businessName(): string
    {
        return 'Fast Food';
    }

    protected function adminEmail(): string
    {
        return self::ADMIN_EMAIL;
    }

    protected function adminName(): string
    {
        return 'Administrador Fast Food';
    }

    protected function adminPassword(): string
    {
        return 'fastfood123';
    }

    protected function logoAsset(): ?string
    {
        return 'fastfood/logo.webp';
    }

    protected function cardPrefix(): string
    {
        return '900000000000';
    }
}
