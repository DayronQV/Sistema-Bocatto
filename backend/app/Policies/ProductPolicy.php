<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;

/** Protege el menú incluso si alguien solicita directamente la API. */
class ProductPolicy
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

    public function view(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->viewAny($user) && (int) $user->tenant_id === (int) $product->tenant_id;
    }
}
