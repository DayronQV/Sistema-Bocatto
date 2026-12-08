<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class OptimizeCatalogImagesTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalogTables();
        Storage::fake('local');
    }

    public function test_command_converts_old_photos_to_webp_once_and_keeps_every_business_isolated(): void
    {
        $products = [];
        foreach ([$this->business, $this->other] as $business) {
            $products[$business->id] = app(TenantContext::class)->run($business, function () use ($business): Product {
                $product = Product::factory()->create();
                $product->image_path = 'catalog/'.$business->id.'/vieja.png';
                Storage::disk('local')->put($product->image_path, file_get_contents(base_path('tests/Fixtures/pizza.png')));
                $product->save();

                return $product;
            });
        }

        $this->artisan('catalog:optimize-images')->assertSuccessful();

        foreach ([$this->business, $this->other] as $business) {
            $path = app(TenantContext::class)->run($business, fn () => $products[$business->id]->fresh()->image_path);
            $this->assertStringStartsWith('catalog/'.$business->id.'/', $path);
            $this->assertStringEndsWith('.webp', $path);
            Storage::disk('local')->assertExists($path);
            Storage::disk('local')->assertMissing('catalog/'.$business->id.'/vieja.png');
        }

        // Una segunda pasada no vuelve a convertir lo que ya está optimizado.
        $before = app(TenantContext::class)->run($this->business, fn () => $products[$this->business->id]->fresh()->image_path);
        $this->artisan('catalog:optimize-images')->assertSuccessful();
        $after = app(TenantContext::class)->run($this->business, fn () => $products[$this->business->id]->fresh()->image_path);
        $this->assertSame($before, $after);
    }
}
