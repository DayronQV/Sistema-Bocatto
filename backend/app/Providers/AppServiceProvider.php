<?php

namespace App\Providers;

use App\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Crea un contexto de negocio independiente para cada ciclo de trabajo.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, static fn (): TenantContext => new TenantContext);
    }

    /**
     * Inicializa los servicios de la aplicación.
     */
    public function boot(): void
    {
        //
    }
}
