<?php

namespace Database\Seeders;

use App\Models\DemoCard;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Carga diez tarjetas solo para BOCATTO; repetirlo no repone el saldo gastado. */
class DemoCardSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Las tarjetas de demostración solo se cargan en local o testing.');
        }
        DB::transaction(function (): void {
            $tenant = Tenant::where('slug', 'bocatto')->lockForUpdate()->first();
            if ($tenant === null) {
                return;
            }
            app(TenantContext::class)->run($tenant, function (): void {
                for ($index = 1; $index <= 10; $index++) {
                    $number = '900000000000'.str_pad((string) $index, 4, '0', STR_PAD_LEFT);
                    $card = DemoCard::firstOrNew(['number_digest' => DemoCard::digest($number)]);
                    if ($card->exists) {
                        continue;
                    }
                    $card->fill([
                        'last_four' => substr($number, -4), 'holder_name' => 'CLIENTE DE PRUEBA',
                        'expires_on' => '2035-12-31', 'cvv_hash' => Hash::make('123'),
                        'balance' => $index <= 5 ? '100.00' : '0.00', 'is_active' => true,
                    ])->save();
                }
            });
        });
    }
}
