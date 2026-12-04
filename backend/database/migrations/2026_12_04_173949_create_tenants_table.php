<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Crea el registro de negocios con un nombre y un subdominio único para cada uno. */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 63)->unique();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        DB::statement("
            ALTER TABLE tenants
            ADD CONSTRAINT tenants_name_not_empty
            CHECK (btrim(name) <> '')
        ");

        DB::statement("
            ALTER TABLE tenants
            ADD CONSTRAINT tenants_slug_format
            CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')
        ");
    }

    /** Elimina la tabla de negocios al revertir esta migración. */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
