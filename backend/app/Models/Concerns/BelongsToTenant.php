<?php

namespace App\Models\Concerns;

use App\Tenancy\TenantBuilder;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

/** Hace que un modelo comercial trabaje únicamente con el negocio actual. */
trait BelongsToTenant
{
    public function newEloquentBuilder(mixed $query): TenantBuilder
    {
        return new TenantBuilder($query);
    }

    /** Evita guardar, trasladar o eliminar una instancia perteneciente a otro negocio. */
    protected static function bootBelongsToTenant(): void
    {
        static::saving(static function (Model $model): void {
            $tenantId = app(TenantContext::class)->id();

            if ($model->exists && (int) $model->getRawOriginal('tenant_id') !== $tenantId) {
                throw new AuthorizationException('Esta cuenta pertenece a otro negocio.');
            }

            if ($model->getAttribute('tenant_id') !== null && (int) $model->getAttribute('tenant_id') !== $tenantId) {
                throw new AuthorizationException('No puedes trasladar datos entre negocios.');
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::deleting(static function (Model $model): void {
            if ((int) $model->getRawOriginal('tenant_id') !== app(TenantContext::class)->id()) {
                throw new AuthorizationException('Esta cuenta pertenece a otro negocio.');
            }
        });
    }
}
