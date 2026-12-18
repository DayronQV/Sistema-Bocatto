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
 * Negocio de demostración: su logo, su administrador, categorías, productos con imagen y tarjetas ficticias
 * para probar pagos. Todos los negocios de demostración comparten el mismo menú e imágenes. Repetirlo no
 * duplica nada ni repone el saldo gastado.
 */
abstract class DemoBusinessSeeder extends Seeder
{
    abstract protected function slug(): string;

    abstract protected function businessName(): string;

    abstract protected function adminEmail(): string;

    abstract protected function adminName(): string;

    /** Contraseña de desarrollo del administrador de demostración (solo local o testing). */
    abstract protected function adminPassword(): string;

    /** Imagen (dentro de database/seeders/assets) para el logo si el negocio aún no tiene uno; null para no cargar ninguno. */
    abstract protected function logoAsset(): ?string;

    /** Los doce primeros dígitos de las diez tarjetas básicas; los cuatro últimos son el número de tarjeta (0001 a 0010). */
    abstract protected function cardPrefix(): string;

    public function run(): void
    {
        if (! app()->environment('local', 'testing') && ! config('platform.demo_data')) {
            throw new RuntimeException('El negocio de demostración solo se carga en local, testing o con DEMO_DATA=true.');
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
        $tenant = Tenant::firstOrNew(['slug' => $this->slug()]);

        // Si el negocio ya existe se respetan sus datos de perfil: solo se completa lo que falta.
        if (! $tenant->exists) {
            $tenant->name = $this->businessName();
            $tenant->contact_email = $this->adminEmail();
        }

        if ($tenant->logo_path === null && $this->logoAsset() !== null) {
            $tenant->save();
            $path = 'tenant-logos/'.$tenant->id.'/'.Str::uuid().'.webp';
            $this->copyAsset($this->logoAsset(), $path);
            $createdPaths[] = $path;
            $tenant->logo_path = $path;
        }

        $tenant->save();

        return $tenant;
    }

    protected function administrator(): void
    {
        $tenant = app(TenantContext::class)->get();
        $admin = $tenant->users()->firstOrNew(['email' => $this->adminEmail()]);

        if ($admin->exists) {
            if ($admin->role !== 'admin') {
                throw new RuntimeException('El correo de demostración ya pertenece a una cuenta sin rol de administrador.');
            }

            return;
        }

        $admin->name = $this->adminName();
        $admin->password = $this->adminPassword();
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

            $path = 'catalog/'.$tenant->id.'/'.Str::uuid().'.webp';
            $this->copyAsset('bocatto/'.$image.'.webp', $path);
            $createdPaths[] = $path;

            $product->image_path = $path;
            $product->fill(['description' => $description, 'price' => $price, 'is_active' => true, 'is_available' => true]);
            $product->save();
        }
    }

    /** Saldo con el que arrancan las tarjetas de práctica que tienen fondos. */
    public const CARD_BALANCE = '200.00';

    /** Tarjetas de práctica sin saldo (para probar el rechazo por fondos insuficientes); las demás tienen saldo. */
    private const EMPTY_CARDS = [6, 7, 8, 9, 10];

    /** Veinte tarjetas ficticias del simulador: quince con saldo suficiente para pagar y cinco sin saldo. */
    private function cards(): void
    {
        for ($index = 1; $index <= 20; $index++) {
            $number = $this->cardPrefix().str_pad((string) $index, 4, '0', STR_PAD_LEFT);
            $card = DemoCard::firstOrNew(['number_digest' => DemoCard::digest($number)]);

            if ($card->exists) {
                continue;
            }

            $card->fill([
                'last_four' => substr($number, -4), 'holder_name' => 'CLIENTE DE PRUEBA',
                'expires_on' => '2035-12-31', 'cvv_hash' => Hash::make('123'),
                'balance' => in_array($index, self::EMPTY_CARDS, true) ? '0.00' : self::CARD_BALANCE, 'is_active' => true,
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
            ['Hamburguesas', 'Doble '.$this->businessName(), 'Nuestra doble hamburguesa con queso y salsa de la casa.', '6.50', 'burger'],
            ['Pizzas', 'Pizza Pepperoni', 'Salsa de tomate, mozzarella y generosas rodajas de pepperoni.', '8.50', 'pizza'],
            ['Pizzas', 'Pepperoni Familiar', 'Una pizza de pepperoni para compartir en familia.', '12.00', 'pizza'],
            ['Salchipapas', 'Salchipapa Clásica', 'Papas doradas, salchicha y tus salsas favoritas.', '4.00', 'fries'],
            ['Salchipapas', 'Salchipapa para Compartir', 'Una porción generosa de papas y salchichas para dos.', '6.00', 'fries'],
            ['Bebidas', 'Cola con Hielo', 'Cola fría servida con hielo. Vaso de 400 ml.', '1.50', 'drink'],
            ['Bebidas', 'Cola Grande', 'Tu bebida favorita bien fría. Vaso de 600 ml.', '2.00', 'drink'],
        ];
    }
}
