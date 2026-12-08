<?php

namespace Database\Seeders;

use App\Tenancy\TenantContext;

/**
 * Negocio de demostración «Burger City»: el mismo menú e imágenes que Fast Food y sus tarjetas ficticias.
 * El negocio y su administrador suelen existir ya (los registra el superadministrador desde su panel): si hay
 * un administrador no se toca, y solo si no hay ninguno se crea el de demostración. El logo, si ya tiene uno,
 * se conserva.
 */
class BurgerCitySeeder extends DemoBusinessSeeder
{
    public const SLUG = 'burger-city';

    public const ADMIN_EMAIL = 'burgercity@gmail.com';

    protected function slug(): string
    {
        return self::SLUG;
    }

    protected function businessName(): string
    {
        return 'Burger City';
    }

    protected function adminEmail(): string
    {
        return self::ADMIN_EMAIL;
    }

    protected function adminName(): string
    {
        return 'Administrador Burger City';
    }

    protected function adminPassword(): string
    {
        return 'burgercity123';
    }

    protected function logoAsset(): ?string
    {
        return null;
    }

    protected function cardPrefix(): string
    {
        return '930000000000';
    }

    protected function administrator(): void
    {
        if (app(TenantContext::class)->get()->users()->where('role', 'admin')->exists()) {
            return;
        }

        parent::administrator();
    }
}
