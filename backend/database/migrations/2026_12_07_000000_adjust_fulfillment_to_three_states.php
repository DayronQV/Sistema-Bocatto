<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** El pedido pagado inicia en «En preparación»; la atención usa solo tres estados. */
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_check');
        DB::statement('ALTER TABLE order_status_history DROP CONSTRAINT order_status_history_transition_check');

        // Convierte los pedidos existentes de «Recibido» a «En preparación» sin perder su avance.
        DB::statement("UPDATE order_status_history SET from_status = NULL WHERE from_status = 'received' AND to_status = 'preparing'");
        DB::statement("DELETE FROM order_status_history a WHERE a.from_status IS NULL AND a.to_status = 'received'
            AND EXISTS (SELECT 1 FROM order_status_history b WHERE b.order_id = a.order_id AND b.from_status IS NULL AND b.to_status = 'preparing')");
        DB::statement("UPDATE order_status_history SET to_status = 'preparing' WHERE from_status IS NULL AND to_status = 'received'");
        DB::statement("UPDATE orders SET fulfillment_status = 'preparing' WHERE fulfillment_status = 'received'");

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (
            (payment_status IN ('pending', 'failed') AND fulfillment_status IS NULL)
            OR (payment_status = 'paid' AND fulfillment_status IS NOT NULL
                AND fulfillment_status IN ('preparing', 'on_way', 'delivered')))");
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_status_history_transition_check CHECK (
            (from_status IS NULL AND to_status = 'preparing')
            OR (from_status = 'preparing' AND to_status = 'on_way')
            OR (from_status = 'on_way' AND to_status = 'delivered'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_check');
        DB::statement('ALTER TABLE order_status_history DROP CONSTRAINT order_status_history_transition_check');

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (
            (payment_status IN ('pending', 'failed') AND fulfillment_status IS NULL)
            OR (payment_status = 'paid' AND fulfillment_status IS NOT NULL
                AND fulfillment_status IN ('received', 'preparing', 'on_way', 'delivered')))");
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_status_history_transition_check CHECK (
            (from_status IS NULL AND to_status = 'received')
            OR (from_status IS NOT NULL AND ((from_status = 'received' AND to_status = 'preparing')
            OR (from_status = 'preparing' AND to_status = 'on_way')
            OR (from_status = 'on_way' AND to_status = 'delivered'))))");
    }
};
