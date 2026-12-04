<?php

namespace App\Tenancy;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Aplica el negocio actual a las consultas y protege las escrituras de sus modelos. */
class TenantBuilder extends Builder
{
    /** Incluye las consultas internas que Eloquent utiliza para guardar modelos. */
    public function setModel(Model $model): static
    {
        parent::setModel($model);

        return $this->withGlobalScope('tenant', static function (Builder $builder): void {
            $builder->where(
                $builder->getModel()->qualifyColumn('tenant_id'),
                app(TenantContext::class)->id(),
            );
        });
    }

    /** El filtro comercial no se desactiva desde las consultas de la aplicación. */
    public function withoutGlobalScope(mixed $scope): static
    {
        if ($scope === 'tenant') {
            throw new AuthorizationException('El filtro del negocio no se puede desactivar.');
        }

        return parent::withoutGlobalScope($scope);
    }

    public function update(array $values): int
    {
        $this->validateTenant($values);

        return parent::update($values);
    }

    /** Las altas y cambios se realizan mediante operaciones que comprueban el negocio. */
    public function upsert(array $values, mixed $uniqueBy, mixed $update = null): int
    {
        throw new LogicException('Utiliza create() o update() para conservar los controles del negocio.');
    }

    public function increment(mixed $column, mixed $amount = 1, array $extra = []): int
    {
        $this->validateArithmetic([$column => $amount], $extra);

        return parent::increment($column, $amount, $extra);
    }

    public function decrement(mixed $column, mixed $amount = 1, array $extra = []): int
    {
        $this->validateArithmetic([$column => $amount], $extra);

        return parent::decrement($column, $amount, $extra);
    }

    public function incrementEach(array $columns, array $extra = []): int
    {
        $this->validateArithmetic($columns, $extra);

        return parent::incrementEach($columns, $extra);
    }

    public function decrementEach(array $columns, array $extra = []): int
    {
        $this->validateArithmetic($columns, $extra);

        return parent::decrementEach($columns, $extra);
    }

    public function forceDelete(): mixed
    {
        return $this->delete();
    }

    /** También comprueba el negocio en las inserciones internas de Eloquent. */
    public function __call($method, $parameters): mixed
    {
        $operation = strtolower($method);

        if (in_array($operation, ['insert', 'insertgetid', 'insertorignore', 'insertorignorereturning'], true)) {
            $values = $parameters[0];
            $batch = isset($values[0]) && is_array($values[0]);
            $rows = $batch ? $values : [$values];

            foreach ($rows as &$row) {
                $this->validateTenant($row);
                $row['tenant_id'] = app(TenantContext::class)->id();
            }
            unset($row);

            $parameters[0] = $batch ? $rows : $rows[0];
        } elseif (preg_match('/^(insert|update|delete|increment|decrement|upsert|truncate)/i', $operation) === 1) {
            throw new LogicException('Esta escritura requiere una operación que respete el negocio actual.');
        }

        return parent::__call($method, $parameters);
    }

    /** Una actualización no puede trasladar registros a otro negocio. */
    private function validateTenant(array $values): void
    {
        $tenantId = app(TenantContext::class)->id();

        if (array_key_exists('tenant_id', $values) && (int) $values['tenant_id'] !== $tenantId) {
            throw new AuthorizationException('No puedes asignar datos a otro negocio.');
        }
    }

    private function validateArithmetic(array $columns, array $extra): void
    {
        $this->validateTenant($extra);

        if (array_key_exists('tenant_id', $columns)) {
            throw new AuthorizationException('El negocio de un registro no se puede modificar.');
        }
    }
}
