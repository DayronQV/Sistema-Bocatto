<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** El comprobante en PDF de un pedido pagado: número, archivo y momento en que se generó. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('invoice_number', 20)->nullable();
            $table->string('invoice_path')->nullable();
            $table->timestampTz('invoice_issued_at')->nullable();
            $table->unique(['tenant_id', 'invoice_number']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'invoice_number']);
            $table->dropColumn(['invoice_number', 'invoice_path', 'invoice_issued_at']);
        });
    }
};
