<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Los estados habilitados cubren pagos y atención, sin cancelaciones ni reembolsos. */
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (
            (payment_status IN ('pending', 'failed') AND fulfillment_status IS NULL)
            OR (payment_status = 'paid' AND fulfillment_status IS NOT NULL
                AND fulfillment_status IN ('received', 'preparing', 'on_way', 'delivered')))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (
            (payment_status IN ('pending', 'failed') AND fulfillment_status IS NULL)
            OR (payment_status = 'paid' AND fulfillment_status IN ('received', 'preparing', 'on_way', 'delivered') AND fulfillment_status IS NOT NULL)
            OR (payment_status = 'refunded' AND fulfillment_status = 'cancelled' AND fulfillment_status IS NOT NULL))");
    }
};
