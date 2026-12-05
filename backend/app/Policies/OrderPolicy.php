<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Tenancy\TenantContext;

/** El cliente consulta únicamente los pedidos de su cuenta y negocio. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'customer' && (int) $user->tenant_id === app(TenantContext::class)->id();
    }

    public function view(User $user, Order $order): bool
    {
        return $this->viewAny($user) && (int) $order->customer_id === (int) $user->id && (int) $order->tenant_id === (int) $user->tenant_id;
    }
}
