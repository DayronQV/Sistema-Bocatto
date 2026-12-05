<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guarda las tarjetas ficticias del negocio, con saldo compartido para las pruebas. */
    public function up(): void
    {
        Schema::create('demo_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->char('number_digest', 64);
            $table->char('last_four', 4);
            $table->string('holder_name', 150);
            $table->date('expires_on');
            $table->string('cvv_hash');
            $table->decimal('balance', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number_digest']);
        });
        DB::statement('ALTER TABLE demo_cards ADD CONSTRAINT demo_cards_balance_check CHECK (balance >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_cards');
    }
};
