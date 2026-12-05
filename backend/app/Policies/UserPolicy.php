<?php

namespace App\Policies;

use App\Models\User;
use App\Tenancy\TenantContext;

/** Los permisos se comprueban en el servidor y siempre dentro del negocio actual. */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->isAdministrator($actor);
    }

    public function create(User $actor): bool
    {
        return $this->isAdministrator($actor);
    }

    public function view(User $actor, User $target): bool
    {
        return $this->isAdministrator($actor)
            && (int) $actor->tenant_id === (int) $target->tenant_id
            && in_array($target->role, User::STAFF_ROLES, true);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->view($actor, $target)
            && $actor->getKey() !== $target->getKey();
    }

    private function isAdministrator(User $actor): bool
    {
        return $actor->is_active
            && $actor->role === 'admin'
            && (int) $actor->tenant_id === app(TenantContext::class)->id();
    }
}
