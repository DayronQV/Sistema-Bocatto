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

    /** El administrador y el despachador consultan los pedidos de su propio negocio. */
    public function manageFulfillment(User $user): bool
    {
        return $user->is_active && in_array($user->role, User::STAFF_ROLES, true) && (int) $user->tenant_id === app(TenantContext::class)->id();
    }

    /** El personal consulta los pedidos pagados de su negocio; un pedido existe al pagarse. */
    public function viewFulfillment(User $user, Order $order): bool
    {
        return $this->manageFulfillment($user) && (int) $order->tenant_id === (int) $user->tenant_id && $order->payment_status === 'paid';
    }

    /** Solo un pedido pagado y vigente puede avanzar en el flujo de atención. */
    public function advanceFulfillment(User $user, Order $order): bool
    {
        return $this->viewFulfillment($user, $order) && $order->superseded_at === null;
    }
}
