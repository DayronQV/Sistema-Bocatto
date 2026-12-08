<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Índices para las consultas calientes: la cola de despacho, la cola del repartidor
     * y la búsqueda de cuentas por correo en el login central (que no conoce el negocio).
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['tenant_id', 'payment_status', 'fulfillment_status', 'id'], 'orders_queue_idx');
            $table->index(['tenant_id', 'delivery_id', 'fulfillment_status'], 'orders_delivery_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index('email', 'users_email_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_queue_idx');
            $table->dropIndex('orders_delivery_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_email_lookup_idx');
        });
    }
};
