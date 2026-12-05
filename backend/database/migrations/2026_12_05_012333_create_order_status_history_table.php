<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registra quién habilitó o avanzó la atención del pedido, sin sobrescribir su historial. */
    public function up(): void
    {
        Schema::create('order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id');
            $table->foreignId('actor_id');
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->timestampTz('created_at')->useCurrent();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'order_id', 'to_status']);
            $table->index(['tenant_id', 'actor_id']);
        });
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_status_history_transition_check CHECK (
            (from_status IS NULL AND to_status = 'received')
            OR (from_status IS NOT NULL AND ((from_status = 'received' AND to_status = 'preparing')
            OR (from_status = 'preparing' AND to_status = 'on_way')
            OR (from_status = 'on_way' AND to_status = 'delivered'))))");
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_history');
    }
};
