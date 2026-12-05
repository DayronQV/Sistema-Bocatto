<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class ShoppingCartTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
    }

    public function test_guest_cart_uses_an_http_only_host_cookie_and_server_prices(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create(['price' => '0.10']));
        $cookies = [];
        $response = $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $cart = $response->json('data');
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'food_cart');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNull($cookie->getDomain());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 3, 'revision' => $cart['revision']])
            ->assertOk()->assertJsonPath('data.total', '0.30')->assertJsonPath('data.total_quantity', 3)
            ->assertJsonMissingPath('data.guest_token_hash')->assertJsonMissingPath('data.user_id');
        $this->assertSame(64, strlen(DB::table('carts')->value('guest_token_hash')));
    }

    public function test_quantity_edit_remove_and_stale_tab_are_handled(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create(['price' => '5.50']));
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $cart = $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertOk()->json('data');
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/cart/items/'.$product->id, ['quantity' => 2, 'revision' => 1])->assertConflict();
        $cart = $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/cart/items/'.$product->id, ['quantity' => 2, 'revision' => $cart['revision']])
            ->assertOk()->assertJsonPath('data.total', '11.00')->json('data');
        app(TenantContext::class)->run($this->bocatto, fn () => $product->update(['is_available' => false]));
        $this->requestTo($cookies, $this->bocatto, 'DELETE', '/api/cart/items/'.$product->id, ['revision' => $cart['revision']])
            ->assertOk()->assertJsonPath('data.total', '0.00')->assertJsonCount(0, 'data.items');
    }

    public function test_foreign_products_and_cookie_replay_do_not_mix_businesses(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $foreign = app(TenantContext::class)->run($this->other, fn () => Product::factory()->create());
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart');
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $foreign->id, 'quantity' => 1, 'revision' => 1])->assertUnprocessable();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertOk();
        $this->requestTo($cookies, $this->other, 'GET', '/api/cart')->assertOk()->assertJsonCount(0, 'data.items');
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_guest_selection_is_preserved_after_login_and_is_private_after_logout(): void
    {
        $customer = $this->createAccount($this->bocatto);
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart');
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 2, 'revision' => 1])->assertOk();
        $this->loginAs($cookies, $customer)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->assertJsonPath('data.items.0.quantity', 2)->assertJsonPath('data.conflict', null);
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/auth/logout')->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->assertJsonCount(0, 'data.items');
        $this->assertDatabaseHas('cart_items', ['product_id' => $product->id, 'quantity' => 2]);
    }

    #[TestWith(['account', 1])]
    #[TestWith(['guest', 2])]
    public function test_existing_and_guest_carts_require_an_explicit_choice(string $choice, int $expectedQuantity): void
    {
        $customer = $this->createAccount($this->bocatto);
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $accountCookies = [];
        $visitorCookies = [];
        $this->loginAs($accountCookies, $customer)->assertOk();
        $this->requestTo($accountCookies, $this->bocatto, 'GET', '/api/cart');
        $this->requestTo($accountCookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertOk();
        $this->requestTo($visitorCookies, $this->bocatto, 'GET', '/api/cart');
        $this->requestTo($visitorCookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 2, 'revision' => 1])->assertOk();
        $this->loginAs($visitorCookies, $customer)->assertOk();
        $conflict = $this->requestTo($visitorCookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->json('data.conflict');
        $this->assertSame(1, $conflict['account']['total_quantity']);
        $this->assertSame(2, $conflict['guest']['total_quantity']);
        $this->requestTo($visitorCookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 2])->assertConflict();
        $this->requestTo($visitorCookies, $this->bocatto, 'POST', '/api/cart/resolve', [
            'choice' => $choice, 'account_revision' => $conflict['account']['revision'], 'guest_revision' => $conflict['guest']['revision'],
        ])->assertOk()->assertJsonPath('data.conflict', null)->assertJsonPath('data.total_quantity', $expectedQuantity);
    }

    public function test_invalid_quantities_and_injected_prices_are_rejected(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart');
        foreach ([0, -1, 100, 1.5] as $quantity) {
            $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => $quantity, 'revision' => 1])
                ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1, 'price' => '0.01', 'tenant_id' => $this->other->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['price', 'tenant_id']);
    }

    public function test_employee_accounts_and_deactivated_customer_cannot_use_checkout_cart(): void
    {
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertForbidden();
        $customer = $this->createAccount($this->bocatto);
        $this->loginAs($cookies, $customer)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/auth/me')->assertOk()->assertJsonPath('data.id', $customer->id);
        app(TenantContext::class)->run($this->bocatto, function () use ($customer): void {
            $customer->is_active = false;
            $customer->save();
        });
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'is_active' => false]);
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertUnauthorized();
    }

    public function test_unavailable_product_or_category_cannot_be_added(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create(['is_available' => false]));
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart');
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertUnprocessable();
        app(TenantContext::class)->run($this->bocatto, function () use ($product): void {
            $product->update(['is_available' => true]);
            $product->category->update(['is_active' => false]);
        });
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertUnprocessable();
    }

    public function test_csrf_is_enforced_for_guest_cart_writes(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $cookies = [];
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart');
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertStatus(419);
    }
}
