<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

/** Conserva el negocio actual durante una solicitud o una operación interna. */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    /** Solo permite utilizar un negocio que ya existe en la base de datos. */
    public function set(Tenant $tenant): void
    {
        if (! $tenant->exists || $tenant->getKey() === null) {
            throw new LogicException('El negocio debe estar guardado antes de utilizar su contexto.');
        }

        $this->tenant = $tenant;
    }

    /** Impide consultar datos comerciales cuando no hay un negocio identificado. */
    public function id(): int
    {
        if ($this->tenant === null) {
            throw new AuthorizationException('No hay un negocio identificado para esta operación.');
        }

        return (int) $this->tenant->getKey();
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    /** Los seeders y procesos internos restauran el contexto al terminar su trabajo. */
    public function run(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
