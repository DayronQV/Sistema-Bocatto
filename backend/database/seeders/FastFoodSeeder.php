<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\DemoCard;
use App\Models\Product;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Negocio de demostración «Fast Food»: su logo, su administrador, categorías, productos con imagen y
 * tarjetas ficticias para probar pagos. Repetirlo no duplica nada ni repone el saldo gastado.
 */
class FastFoodSeeder extends Seeder
{
    public const SLUG = 'fast-food';

    public const ADMIN_EMAIL = 'fastfood@gmail.com';

    /** Contraseña de desarrollo del administrador de demostración (solo local o testing). */
    private const ADMIN_PASSWORD = 'fastfood123';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('El negocio de demostración solo se carga en local o testing.');
        }

        $createdPaths = [];
        try {
            DB::transaction(function () use (&$createdPaths): void {
                $tenant = $this->tenant($createdPaths);

                app(TenantContext::class)->run($tenant, function () use ($tenant, &$createdPaths): void {
                    $this->administrator();
                    $this->catalog($tenant, $createdPaths);
                    $this->cards();
                });
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($createdPaths);
            throw $exception;
        }
    }

    /** @param  list<string>  $createdPaths */
    private function tenant(array &$createdPaths): Tenant
    {
        $tenant = Tenant::firstOrNew(['slug' => self::SLUG]);
        $tenant->name = 'Fast Food';
        $tenant->contact_email ??= self::ADMIN_EMAIL;

        if ($tenant->logo_path === null) {
            $tenant->save();
            $path = 'tenant-logos/'.$tenant->id.'/'.Str::uuid().'.webp';
            $this->copyAsset('fastfood/logo.webp', $path);
            $createdPaths[] = $path;
            $tenant->logo_path = $path;
        }

        $tenant->save();

        return $tenant;
    }

    private function administrator(): void
    {
        $tenant = app(TenantContext::class)->get();
        $admin = $tenant->users()->firstOrNew(['email' => self::ADMIN_EMAIL]);

        if ($admin->exists) {
            if ($admin->role !== 'admin') {
                throw new RuntimeException('El correo de demostración ya pertenece a una cuenta sin rol de administrador.');
            }

            return;
        }

        $admin->name = 'Administrador Fast Food';
        $admin->password = self::ADMIN_PASSWORD;
        $admin->role = 'admin';
        $admin->is_active = true;
        $admin->save();
    }

    /** @param  list<string>  $createdPaths */
    private function catalog(Tenant $tenant, array &$createdPaths): void
    {
        foreach ($this->menu() as [$categoryName, $name, $description, $price, $image]) {
            $category = Category::firstOrCreate(['name' => $categoryName], ['is_active' => true]);
            $product = Product::firstOrNew(['category_id' => $category->id, 'name' => $name]);

            if ($product->exists) {
                continue;
            }

            $path = 'catalog/'.$tenant->id.'/'.Str::uuid().'.png';
            $this->copyAsset('bocatto/'.$image.'.png', $path);
            $createdPaths[] = $path;

            $product->image_path = $path;
            $product->fill(['description' => $description, 'price' => $price, 'is_active' => true, 'is_available' => true]);
            $product->save();
        }
    }

    /** Diez tarjetas ficticias del simulador: las cinco primeras con saldo. */
    private function cards(): void
    {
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
    }

    private function copyAsset(string $asset, string $destination): void
    {
        $source = database_path('seeders/assets/'.$asset);

        if (! is_file($source) || ! Storage::disk('local')->put($destination, file_get_contents($source))) {
            throw new RuntimeException('No se pudo cargar la imagen de demostración: '.$asset);
        }
    }

    /** @return list<array{string, string, string, string, string}> */
    private function menu(): array
    {
        return [
            ['Hamburguesas', 'Doble Clásica', 'Doble carne, queso cheddar, lechuga y tomate en pan de ajonjolí.', '5.50', 'burger'],
            ['Hamburguesas', 'Doble Fast Food', 'Nuestra doble hamburguesa con queso y salsa de la casa.', '6.50', 'burger'],
            ['Pizzas', 'Pizza Pepperoni', 'Salsa de tomate, mozzarella y generosas rodajas de pepperoni.', '8.50', 'pizza'],
            ['Pizzas', 'Pepperoni Familiar', 'Una pizza de pepperoni para compartir en familia.', '12.00', 'pizza'],
            ['Salchipapas', 'Salchipapa Clásica', 'Papas doradas, salchicha y tus salsas favoritas.', '4.00', 'fries'],
            ['Salchipapas', 'Salchipapa para Compartir', 'Una porción generosa de papas y salchichas para dos.', '6.00', 'fries'],
            ['Bebidas', 'Cola con Hielo', 'Cola fría servida con hielo. Vaso de 400 ml.', '1.50', 'drink'],
            ['Bebidas', 'Cola Grande', 'Tu bebida favorita bien fría. Vaso de 600 ml.', '2.00', 'drink'],
        ];
    }
}
