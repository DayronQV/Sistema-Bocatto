<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Cada carrito tiene un propietario; el visitante se identifica con un hash seguro. */
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable();
            $table->char('guest_token_hash', 64)->nullable();
            $table->bigInteger('revision')->default(1);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'guest_token_hash']);
            $table->foreign(['tenant_id', 'user_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE carts ADD CONSTRAINT carts_owner_check CHECK ((user_id IS NULL) <> (guest_token_hash IS NULL))');
        DB::statement('ALTER TABLE carts ADD CONSTRAINT carts_revision_positive CHECK (revision > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};
