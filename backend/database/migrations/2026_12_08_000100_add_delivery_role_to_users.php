<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Incorpora el rol «delivery» (repartidor) al conjunto de roles permitidos. */
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'dispatcher', 'delivery', 'customer'))");
    }

    /** Vuelve al conjunto anterior solo si ya no existen cuentas de repartidor. */
    public function down(): void
    {
        if (DB::table('users')->where('role', 'delivery')->exists()) {
            throw new RuntimeException('No se puede revertir: hay cuentas con el rol repartidor.');
        }

        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'dispatcher', 'customer'))");
    }
};
