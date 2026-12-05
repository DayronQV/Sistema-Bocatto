<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Conserva las cuentas del personal con el rol despachador y renueva sus accesos. */
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::table('users')->where('role', 'worker')->update([
            'role' => 'dispatcher',
            'auth_version' => DB::raw('auth_version + 1'),
            'remember_token' => null,
        ]);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'dispatcher', 'customer'))");
    }

    /** Recupera el nombre anterior del rol sin eliminar cuentas. */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::table('users')->where('role', 'dispatcher')->update([
            'role' => 'worker',
            'auth_version' => DB::raw('auth_version + 1'),
            'remember_token' => null,
        ]);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'worker', 'customer'))");
    }
};
