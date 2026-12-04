<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Prepara menús ficticios separados; nunca reemplaza productos ya guardados. */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('El catálogo de demostración solo se carga en local o testing.');
        }

        $createdPaths = [];
        try {
            DB::transaction(function () use (&$createdPaths): void {
                $tenants = Tenant::whereIn('slug', ['bocatto', 'otro-local'])->orderBy('id')->lockForUpdate()->get();
                foreach ($tenants as $tenant) {
                    app(TenantContext::class)->run($tenant, function () use ($tenant, &$createdPaths): void {
                        foreach ($this->menu($tenant->slug) as [$categoryName, $name, $description, $price, $image]) {
                            $category = Category::firstOrCreate(['name' => $categoryName], ['is_active' => true]);
                            $product = Product::firstOrNew(['category_id' => $category->id, 'name' => $name]);
                            if ($product->exists) {
                                continue;
                            }

                            if ($image !== null) {
                                $source = database_path('seeders/assets/bocatto/'.$image.'.png');
                                $path = 'catalog/'.$tenant->id.'/'.Str::uuid().'.png';
                                if (! is_file($source) || ! Storage::disk('local')->put($path, file_get_contents($source))) {
                                    throw new RuntimeException('No se pudo cargar la imagen de demostración.');
                                }
                                $createdPaths[] = $path;
                                $product->image_path = $path;
                            }
                            $product->fill(['description' => $description, 'price' => $price, 'is_active' => true, 'is_available' => true]);
                            $product->save();
                        }
                    });
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($createdPaths);
            throw $exception;
        }
    }

    /** Estos ejemplos pertenecen a cada negocio, aunque compartan las mismas tablas. */
    private function menu(string $slug): array
    {
        if ($slug === 'bocatto') {
            return [
                ['Hamburguesas', 'Doble Clásica', 'Doble carne, queso cheddar, lechuga y tomate en pan de ajonjolí.', '5.50', 'burger'],
                ['Hamburguesas', 'Doble Bocatto', 'Nuestra doble hamburguesa con queso y salsa de la casa.', '6.50', 'burger'],
                ['Pizzas', 'Pizza Pepperoni', 'Salsa de tomate, mozzarella y generosas rodajas de pepperoni.', '8.50', 'pizza'],
                ['Pizzas', 'Pepperoni Familiar', 'Una pizza de pepperoni para compartir en familia.', '12.00', 'pizza'],
                ['Salchipapas', 'Salchipapa Clásica', 'Papas doradas, salchicha y tus salsas favoritas.', '4.00', 'fries'],
                ['Salchipapas', 'Salchipapa para Compartir', 'Una porción generosa de papas y salchichas para dos.', '6.00', 'fries'],
                ['Bebidas', 'Cola con Hielo', 'Cola fría servida con hielo. Vaso de 400 ml.', '1.50', 'drink'],
                ['Bebidas', 'Cola Grande', 'Tu bebida favorita bien fría. Vaso de 600 ml.', '2.00', 'drink'],
            ];
        }

        return [
            ['Pizzas', 'Pepperoni Personal', 'Pizza personal con mozzarella y pepperoni.', '6.00', null],
            ['Pizzas', 'Pepperoni Familiar', 'Pizza familiar preparada para compartir.', '11.00', null],
            ['Bebidas', 'Limonada', 'Limonada de la casa preparada al momento.', '2.00', null],
            ['Acompañamientos', 'Papas Fritas', 'Papas doradas con una pizca de sal.', '2.50', null],
        ];
    }
}
