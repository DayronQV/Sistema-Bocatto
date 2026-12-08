<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class CatalogAdministrationTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalogTables();
        Storage::fake('local');
    }

    public function test_administration_requires_an_active_administrator(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/products')->assertUnauthorized();
        foreach (['dispatcher', 'customer'] as $role) {
            $user = $this->createAccount($this->business, ['role' => $role]);
            $this->loginAs($cookies, $user)->assertOk();
            $this->requestTo($cookies, $this->business, 'GET', '/api/admin/products')->assertForbidden();
            $this->requestTo($cookies, $this->business, 'POST', '/api/admin/categories', ['name' => 'Sin permiso'])->assertForbidden();
        }
    }

    public function test_administrator_can_create_edit_and_retire_a_category_without_deleting_products(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $id = $this->requestTo($cookies, $this->business, 'POST', '/api/admin/categories', ['name' => ' Pizzas '])
            ->assertCreated()->assertJsonPath('data.name', 'Pizzas')->json('data.id');
        $product = app(TenantContext::class)->run($this->business, fn () => Product::factory()->create(['category_id' => $id]));
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/categories/'.$id, ['name' => 'Pizza artesanal', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.products_count', 1);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => true]);
        $this->requestTo($cookies, $this->business, 'DELETE', '/api/admin/categories/'.$id)->assertMethodNotAllowed();
    }

    public function test_product_creation_uses_server_business_and_decimal_price(): void
    {
        $category = app(TenantContext::class)->run($this->business, fn () => Category::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $response = $this->requestTo($cookies, $this->business, 'POST', '/api/admin/products', $this->productData($category->id))
            ->assertCreated()->assertJsonPath('data.price', '8.50')->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_available', true)->assertJsonMissingPath('data.image_path');
        $this->assertDatabaseHas('products', ['id' => $response->json('data.id'), 'tenant_id' => $this->business->id, 'category_id' => $category->id]);
    }

    #[TestWith(['0'])]
    #[TestWith(['-2'])]
    #[TestWith(['1.999'])]
    #[TestWith(['10000000000'])]
    public function test_invalid_prices_are_rejected(string $price): void
    {
        $category = app(TenantContext::class)->run($this->business, fn () => Category::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'POST', '/api/admin/products', $this->productData($category->id, ['price' => $price]))
            ->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_foreign_category_and_injected_business_or_image_path_are_rejected(): void
    {
        $category = app(TenantContext::class)->run($this->other, fn () => Category::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'POST', '/api/admin/products', $this->productData($category->id, [
            'tenant_id' => $this->other->id, 'image_path' => '../private.txt',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'tenant_id', 'image_path']);
    }

    public function test_foreign_category_and_product_cannot_be_edited_or_read_by_admin(): void
    {
        $product = app(TenantContext::class)->run($this->other, fn () => Product::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/products/'.$product->id, ['name' => 'Ajeno'])->assertNotFound();
        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/products/'.$product->id.'/image')->assertNotFound();
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/categories/'.$product->category_id, ['name' => 'Ajena'])->assertNotFound();
    }

    public function test_admin_can_toggle_availability_and_retire_products_without_deleting_them(): void
    {
        $product = app(TenantContext::class)->run($this->business, fn () => Product::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/products/'.$product->id, ['is_available' => false])
            ->assertOk()->assertJsonPath('data.can_order', false);
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/products/'.$product->id, ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/products?active=0')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('products', 1);
    }

    public function test_upload_replace_remove_and_private_preview_keep_files_in_the_business_folder(): void
    {
        $category = app(TenantContext::class)->run($this->business, fn () => Category::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $id = $this->requestTo($cookies, $this->business, 'POST', '/api/admin/products', $this->productData($category->id, ['image' => $this->image()]))
            ->assertCreated()->json('data.id');
        $first = DB::table('products')->where('id', $id)->value('image_path');
        Storage::disk('local')->assertExists($first);
        $this->assertStringStartsWith('catalog/'.$this->business->id.'/', $first);
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/products/'.$id, ['image' => $this->image(), 'is_active' => false])->assertOk();
        $second = DB::table('products')->where('id', $id)->value('image_path');
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/products/'.$id.'/image')->assertOk();
        $this->requestTo($cookies, $this->business, 'GET', '/api/catalog/products/'.$id.'/image')->assertNotFound();
        $this->requestTo($cookies, $this->business, 'PATCH', '/api/admin/products/'.$id, ['remove_image' => true])->assertOk()->assertJsonPath('data.image_url', null);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_uploaded_photos_are_stored_as_webp_no_larger_than_the_display_size(): void
    {
        $category = app(TenantContext::class)->run($this->business, fn () => Category::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        // La fotografía de prueba mide 1600x1200: se reduce a 1000x750 y se guarda como WebP, mucho más liviana.
        $id = $this->requestTo($cookies, $this->business, 'POST', '/api/admin/products', $this->productData($category->id, ['image' => $this->image()]))
            ->assertCreated()->json('data.id');
        $path = DB::table('products')->where('id', $id)->value('image_path');

        $this->assertStringEndsWith('.webp', $path);
        [$width, $height] = array_values(getimagesizefromstring(Storage::disk('local')->get($path)));
        $this->assertSame([1000, 750], [$width, $height]);
        $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('local')->get($path))['mime']);
    }

    public function test_svg_disguised_files_oversized_uploads_and_arbitrary_paths_are_rejected(): void
    {
        $category = app(TenantContext::class)->run($this->business, fn () => Category::factory()->create());
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        foreach ([
            UploadedFile::fake()->createWithContent('ataque.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('foto.png', '<?php echo "not-an-image";'),
            UploadedFile::fake()->create('grande.png', 5121, 'image/png'),
        ] as $image) {
            $this->requestTo($cookies, $this->business, 'POST', '/api/admin/products', $this->productData($category->id, ['image' => $image]))
                ->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $this->assertSame([], Storage::disk('local')->allFiles('catalog'));
    }

    public function test_database_rejects_cross_business_category_even_when_model_events_are_bypassed(): void
    {
        $category = app(TenantContext::class)->run($this->other, fn () => Category::factory()->create());
        $this->expectException(QueryException::class);
        DB::table('products')->insert([
            'tenant_id' => $this->business->id, 'category_id' => $category->id, 'name' => 'Invalido',
            'price' => '1.00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_database_rejects_non_positive_price(): void
    {
        $category = app(TenantContext::class)->run($this->business, fn () => Category::factory()->create());
        $this->expectException(QueryException::class);
        DB::table('products')->insert([
            'tenant_id' => $this->business->id, 'category_id' => $category->id, 'name' => 'Invalido',
            'price' => '0.00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function productData(int $categoryId, array $overrides = []): array
    {
        return array_replace(['name' => 'Pizza Pepperoni', 'category_id' => $categoryId, 'price' => '8.50', 'description' => 'Pizza del negocio.'], $overrides);
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pizza.png', file_get_contents(base_path('tests/Fixtures/pizza.png')));
    }
}
