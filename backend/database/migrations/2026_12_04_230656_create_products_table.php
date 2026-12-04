<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda el menú y exige que producto y categoría pertenezcan al mismo negocio.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->string('image_path', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_available')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'category_id'])->references(['tenant_id', 'id'])
                ->on('categories')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['tenant_id', 'category_id', 'is_active']);
            $table->index(['tenant_id', 'is_active', 'is_available']);
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_positive CHECK (price > 0)');
    }

    /**
     * Retira los productos al revertir esta migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
