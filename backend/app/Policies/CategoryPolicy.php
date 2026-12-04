<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Tenancy\TenantContext;

/** Solo el administrador puede modificar las categorías de su negocio. */
class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'admin'
            && (int) $user->tenant_id === app(TenantContext::class)->id();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Category $category): bool
    {
        return $this->update($user, $category);
    }

    public function update(User $user, Category $category): bool
    {
        return $this->viewAny($user) && (int) $user->tenant_id === (int) $category->tenant_id;
    }
}
