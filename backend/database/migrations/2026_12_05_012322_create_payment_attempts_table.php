<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Conserva resultados del simulador, sin guardar el número completo ni el CVV. */
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id');
            $table->foreignId('demo_card_id')->nullable();
            $table->uuid('request_key');
            $table->char('request_digest', 64);
            $table->smallInteger('attempt_number');
            $table->string('outcome', 16);
            $table->string('result_code', 40);
            $table->decimal('amount', 12, 2);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'order_id', 'request_key']);
            $table->unique(['tenant_id', 'order_id', 'attempt_number']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'demo_card_id'])->references(['tenant_id', 'id'])->on('demo_cards')->restrictOnDelete();
            $table->index(['tenant_id', 'demo_card_id']);
        });
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_result_check CHECK (
            amount > 0 AND attempt_number BETWEEN 1 AND 3
            AND outcome IN ('approved', 'declined') AND (outcome <> 'approved' OR demo_card_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX payment_attempts_one_approval ON payment_attempts (tenant_id, order_id) WHERE outcome = 'approved'");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
