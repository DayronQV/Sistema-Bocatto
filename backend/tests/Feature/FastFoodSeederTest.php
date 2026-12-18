<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DemoCard;
use App\Models\Product;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Database\Seeders\FastFoodSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class FastFoodSeederTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_it_creates_the_business_with_logo_admin_catalog_and_cards(): void
    {
        $this->seed(FastFoodSeeder::class);

        $tenant = Tenant::where('slug', 'fast-food')->firstOrFail();
        $this->assertSame('Fast Food', $tenant->name);
        $this->assertTrue($tenant->is_active);
        Storage::disk('local')->assertExists($tenant->logo_path);

        app(TenantContext::class)->run($tenant, function (): void {
            $this->assertSame(4, Category::count());
            $this->assertSame(8, Product::count());
            $this->assertSame(8, Product::whereNotNull('image_path')->count());
            $this->assertSame(20, DemoCard::count());
            $this->assertSame(15, DemoCard::where('balance', '>=', '200.00')->count());
            $this->assertSame(5, DemoCard::where('balance', '0.00')->count());
            Product::all()->each(fn (Product $product) => Storage::disk('local')->assertExists($product->image_path));
        });
    }

    public function test_the_administrator_can_log_in_from_the_central_domain_and_sees_the_catalog(): void
    {
        $this->seed(FastFoodSeeder::class);

        $cookies = [];
        $this->requestToCentral($cookies, 'POST', '/api/auth/login', ['email' => 'fastfood@gmail.com', 'password' => 'fastfood123'])
            ->assertOk()->assertJsonPath('data.role', 'admin');
        $this->requestToCentral($cookies, 'GET', '/api/auth/business')->assertOk()
            ->assertJsonPath('data.slug', 'fast-food')->assertJsonPath('data.name', 'Fast Food');
        $products = $this->requestToCentral($cookies, 'GET', '/api/admin/products')->assertOk()->assertJsonCount(8, 'data');

        // En el dominio central las imágenes salen por la ruta privada del administrador, no por el catálogo.
        $imageUrl = $products->json('data.0.image_url');
        $this->assertStringStartsWith('/api/admin/products/', $imageUrl);
        $this->requestToCentral($cookies, 'GET', $imageUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_running_it_twice_does_not_duplicate_anything(): void
    {
        $this->seed(FastFoodSeeder::class);
        $this->seed(FastFoodSeeder::class);

        $tenant = Tenant::where('slug', 'fast-food')->firstOrFail();
        $this->assertSame(1, Tenant::where('slug', 'fast-food')->count());
        app(TenantContext::class)->run($tenant, function () use ($tenant): void {
            $this->assertSame(1, $tenant->users()->where('email', 'fastfood@gmail.com')->count());
            $this->assertSame(8, Product::count());
            $this->assertSame(20, DemoCard::count());
        });
        $this->assertCount(1, Storage::disk('local')->files('tenant-logos/'.$tenant->id));
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->expectExceptionMessage('solo se carga en local, testing o con DEMO_DATA=true');
        app(FastFoodSeeder::class)->run();
    }

    public function test_demo_data_flag_allows_it_outside_local_for_the_hardened_deployment(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['platform.demo_data' => true]);

        app(FastFoodSeeder::class)->run();

        $this->assertTrue(Tenant::where('slug', 'fast-food')->exists());
    }
}
