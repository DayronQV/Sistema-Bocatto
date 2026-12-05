<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Copia el nombre y precio aplicados para que el pedido mantenga su valor original. */
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id');
            $table->foreignId('product_id');
            $table->string('product_name', 150);
            $table->decimal('unit_price', 12, 2);
            $table->integer('quantity');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'order_id', 'product_id']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->index(['tenant_id', 'product_id']);
        });
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_positive_check CHECK (unit_price > 0 AND quantity BETWEEN 1 AND 99)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
