<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guarda el pedido una sola vez y conserva el historial cuando se reemplaza uno pendiente. */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('cart_id');
            $table->bigInteger('cart_revision');
            $table->uuid('checkout_key');
            $table->char('request_hash', 64);
            $table->string('payment_status', 16)->default('pending');
            $table->string('fulfillment_status', 16)->nullable();
            $table->decimal('total', 12, 2);
            $table->string('billing_name', 180);
            $table->string('billing_email', 254);
            $table->string('document_number', 10);
            $table->string('delivery_phone', 10);
            $table->string('delivery_address', 255);
            $table->string('delivery_reference', 255);
            $table->timestampTz('superseded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id', 'checkout_key']);
            $table->unique(['tenant_id', 'cart_id', 'cart_revision']);
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreign(['tenant_id', 'cart_id'])->references(['tenant_id', 'id'])->on('carts')->restrictOnDelete();
            $table->index(['tenant_id', 'customer_id', 'created_at', 'id']);
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_positive_check CHECK (total > 0 AND cart_revision > 0)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (
            (payment_status IN ('pending', 'failed') AND fulfillment_status IS NULL)
            OR (payment_status = 'paid' AND fulfillment_status IN ('received', 'preparing', 'on_way', 'delivered') AND fulfillment_status IS NOT NULL)
            OR (payment_status = 'refunded' AND fulfillment_status = 'cancelled' AND fulfillment_status IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX orders_one_pending_per_cart ON orders (tenant_id, cart_id)
            WHERE payment_status IN ('pending', 'failed') AND superseded_at IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
