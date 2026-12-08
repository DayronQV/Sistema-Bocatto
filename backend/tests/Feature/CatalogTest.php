<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class CatalogTest extends TenantTestCase
{
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalogTables();
        Storage::fake('local');
        $this->customer = $this->createAccount($this->business);
    }

    public function test_authenticated_menu_contains_only_its_business(): void
    {
        $own = app(TenantContext::class)->run($this->business, fn () => Product::factory()->create(['name' => 'Pizza propia', 'price' => '8.50']));
        app(TenantContext::class)->run($this->other, fn () => Product::factory()->create(['name' => 'Producto ajeno']));
        app(TenantContext::class)->run($this->business, fn () => Product::factory()->create(['is_active' => false]));
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.price', '8.50')->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonMissingPath('data.0.tenant_id')->assertJsonMissingPath('data.0.image_path');
        $this->assertNull(app(TenantContext::class)->get());
    }

    public function test_deactivated_category_hides_its_products_but_keeps_their_records(): void
    {
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            $category = Category::factory()->create(['is_active' => false]);

            return Product::factory()->create(['category_id' => $category->id]);
        });
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products')->assertOk()->assertJsonCount(0, 'data');
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/categories')->assertOk()->assertJsonCount(0, 'data');
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$product->id)->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => true]);
    }

    public function test_unavailable_products_are_identified_and_can_be_filtered_out(): void
    {
        $product = app(TenantContext::class)->run($this->business, fn () => Product::factory()->create(['is_available' => false]));
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$product->id)
            ->assertOk()->assertJsonPath('data.is_available', false)->assertJsonPath('data.can_order', false);
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products?available=1')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_categories_count_only_active_products_of_the_same_business(): void
    {
        app(TenantContext::class)->run($this->business, function (): void {
            $category = Category::factory()->create();
            Product::factory()->count(2)->create(['category_id' => $category->id]);
            Product::factory()->create(['category_id' => $category->id, 'is_active' => false]);
        });
        app(TenantContext::class)->run($this->other, fn () => Product::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/categories')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.products_count', 2);
    }

    public function test_search_category_prices_and_order_work_together(): void
    {
        [$category, $first] = app(TenantContext::class)->run($this->business, function (): array {
            $category = Category::factory()->create();
            $first = Product::factory()->create(['category_id' => $category->id, 'name' => 'Pizza Pepperoni', 'price' => '7.50']);
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Pizza Familiar', 'price' => '12.00']);
            Product::factory()->create(['name' => 'Otra pizza', 'price' => '5.00']);

            return [$category, $first];
        });
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products?q=PIZZA&category_id='.$category->id.'&min_price=6&max_price=10&sort=price_desc')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products?max_price=8')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products?q=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_catalog_paginates_and_rejects_unbounded_or_invalid_filters(): void
    {
        app(TenantContext::class)->run($this->business, function (): void {
            $category = Category::factory()->create();
            Product::factory()->count(14)->create(['category_id' => $category->id]);
        });
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products?page=2')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 14);
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products?page=-1&sort=password&min_price=9&max_price=2')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'sort', 'max_price']);
    }

    public function test_foreign_ids_and_images_return_not_found_even_when_the_id_is_known(): void
    {
        $other = app(TenantContext::class)->run($this->other, fn () => Product::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$other->id)->assertNotFound();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$other->id.'/image')->assertNotFound();
    }

    public function test_images_are_served_only_for_visible_products_and_paths_are_not_trusted(): void
    {
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            $product = Product::factory()->create();
            $product->image_path = 'catalog/'.$this->business->id.'/image.png';
            Storage::disk('local')->put($product->image_path, file_get_contents(base_path('tests/Fixtures/pizza.png')));
            $product->save();

            return $product;
        });
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$product->id.'/image')
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/png');
        app(TenantContext::class)->run($this->business, fn () => $product->update(['is_active' => false]));
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$product->id.'/image')->assertNotFound();
    }

    public function test_image_revalidation_reuses_bytes_without_bypassing_visibility_or_tenant(): void
    {
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            $product = Product::factory()->create();
            $product->image_path = 'catalog/'.$this->business->id.'/original.png';
            Storage::disk('local')->put($product->image_path, file_get_contents(base_path('tests/Fixtures/pizza.png')));
            $product->save();

            return $product;
        });
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();
        $path = '/api/catalog/products/'.$product->id.'/image';
        $first = $this->requestTo($cookies, $this->business, 'GET', $path)->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('no-cache', $first->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $first->headers->get('Cache-Control'));
        $this->requestTo($cookies, $this->business, 'GET', $path, [], ['If-None-Match' => $etag])->assertStatus(304);
        $foreign = [];
        $this->loginAs($foreign, $this->otherAdministrator)->assertOk();
        $this->requestTo($foreign, $this->other, 'GET', $path, [], ['If-None-Match' => $etag])->assertNotFound();
        app(TenantContext::class)->run($this->business, function () use ($product): void {
            $newPath = 'catalog/'.$this->business->id.'/replacement.png';
            Storage::disk('local')->copy($product->image_path, $newPath);
            $product->image_path = $newPath;
            $product->save();
        });
        $changed = $this->requestTo($cookies, $this->business, 'GET', $path, [], ['If-None-Match' => $etag])->assertOk();
        $this->assertNotSame($etag, $changed->headers->get('ETag'));
        app(TenantContext::class)->run($this->business, fn () => $product->update(['is_active' => false]));
        $this->requestTo($cookies, $this->business, 'GET', $path, [], ['If-None-Match' => $changed->headers->get('ETag')])->assertNotFound();
    }

    public function test_versioned_image_addresses_are_cached_by_the_browser_but_stale_ones_revalidate(): void
    {
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            $product = Product::factory()->create();
            $product->image_path = 'catalog/'.$this->business->id.'/foto.png';
            Storage::disk('local')->put($product->image_path, file_get_contents(base_path('tests/Fixtures/pizza.png')));
            $product->save();

            return $product;
        });
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();

        // La dirección que entrega el catálogo lleva la versión vigente y se puede guardar una semana.
        $url = $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$product->id)->assertOk()->json('data.image_url');
        $versioned = $this->requestTo($cookies, $this->business, 'GET', parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))->assertOk();
        $this->assertStringContainsString('public', $versioned->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=604800', $versioned->headers->get('Cache-Control'));

        // Con una versión vieja o inventada se vuelve a validar la visibilidad en cada visita.
        $stale = $this->requestTo($cookies, $this->business, 'GET', parse_url($url, PHP_URL_PATH).'?v=0')->assertOk();
        $this->assertStringContainsString('no-cache', $stale->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', $stale->headers->get('Cache-Control'));
    }

    public function test_catalog_models_reject_queries_without_a_business(): void
    {
        app(TenantContext::class)->clear();
        $this->expectException(AuthorizationException::class);
        Product::count();
    }

    public function test_visitors_can_read_the_public_menu_but_not_inactive_items(): void
    {
        [$visible, $hidden] = app(TenantContext::class)->run($this->business, fn (): array => [
            Product::factory()->create(['name' => 'Hamburguesa visible']),
            Product::factory()->create(['name' => 'Pizza retirada', 'is_active' => false]),
        ]);
        $cookies = [];

        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/categories')->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products')->assertOk()
            ->assertSee('Hamburguesa visible')->assertDontSee('Pizza retirada');
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$visible->id)->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$hidden->id)->assertNotFound();
        $this->assertArrayNotHasKey('token', $cookies);
    }

    public function test_the_cart_and_purchases_still_require_an_account(): void
    {
        $cookies = [];

        foreach (['GET' => '/api/cart', 'POST' => '/api/pedidos'] as $method => $path) {
            $this->requestTo($cookies, $this->business, $method, $path)->assertUnauthorized();
        }
    }

    public function test_public_images_revalidate_and_disappear_when_the_product_is_hidden(): void
    {
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            $product = Product::factory()->create();
            $product->image_path = 'catalog/'.$this->business->id.'/image.png';
            Storage::disk('local')->put($product->image_path, file_get_contents(base_path('tests/Fixtures/pizza.png')));
            $product->save();

            return $product;
        });
        $cookies = [];
        $path = '/api/catalog/products/'.$product->id.'/image';

        $etag = $this->requestTo($cookies, $this->business, 'GET', $path)->assertOk()->headers->get('ETag');
        $this->requestTo($cookies, $this->business, 'GET', $path, [], ['If-None-Match' => $etag])->assertStatus(304);
        app(TenantContext::class)->run($this->business, fn () => $product->update(['is_active' => false]));
        $this->requestTo($cookies, $this->business, 'GET', $path, [], ['If-None-Match' => $etag])->assertNotFound();
    }
}
