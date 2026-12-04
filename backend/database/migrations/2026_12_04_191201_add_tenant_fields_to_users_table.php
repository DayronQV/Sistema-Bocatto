<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relaciona cada cuenta con su negocio y permite repetir el correo entre negocios.
     */
    public function up(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException(
                'Primero debes asignar un negocio a los usuarios existentes.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);

            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->restrictOnDelete();

            $table->string('role', 16)->default('customer');
            $table->boolean('is_active')->default(true);

            $table->unique(['tenant_id', 'email']);
            $table->unique(['tenant_id', 'id']);
        });

        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT users_role_check
            CHECK (role IN ('admin', 'worker', 'customer'))
        ");

        DB::statement('
            ALTER TABLE users
            ADD CONSTRAINT users_email_normalized_check
            CHECK (email = lower(btrim(email)))
        ');
    }

    /**
     * Deshace estos campos solo si los correos pueden volver a ser únicos globalmente.
     */
    public function down(): void
    {
        if (DB::table('users')->select('email')->groupBy('email')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException(
                'No se puede revertir: hay correos compartidos entre negocios.'
            );
        }

        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_email_normalized_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'email']);
            $table->dropUnique(['tenant_id', 'id']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['role', 'is_active']);
            $table->unique('email');
        });
    }
};
