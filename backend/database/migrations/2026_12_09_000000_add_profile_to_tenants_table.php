<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Añade los datos de contacto, el logo y el estado (activo o suspendido) de cada negocio. */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('tax_id', 30)->nullable()->after('slug');
            $table->string('contact_email', 254)->nullable()->after('tax_id');
            $table->string('contact_phone', 30)->nullable()->after('contact_email');
            $table->string('address', 255)->nullable()->after('contact_phone');
            $table->string('city', 100)->nullable()->after('address');
            $table->string('logo_path')->nullable()->after('city');
            $table->boolean('is_active')->default(true)->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['tax_id', 'contact_email', 'contact_phone', 'address', 'city', 'logo_path', 'is_active']);
        });
    }
};
