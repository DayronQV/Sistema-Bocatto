<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guarda la ubicación de entrega (opcional) que el cliente confirma en el mapa. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('delivery_lat', 10, 7)->nullable()->after('delivery_reference');
            $table->decimal('delivery_lng', 10, 7)->nullable()->after('delivery_lat');
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_location_check CHECK (
            (delivery_lat IS NULL AND delivery_lng IS NULL)
            OR (delivery_lat BETWEEN -90 AND 90 AND delivery_lng BETWEEN -180 AND 180))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_location_check');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_lat', 'delivery_lng']);
        });
    }
};
