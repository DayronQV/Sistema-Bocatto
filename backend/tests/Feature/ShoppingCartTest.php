<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Tests\TenantTestCase;

class ShoppingCartTest extends TenantTestCase
{
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
        $this->customer = $this->createAccount($this->bocatto);
    }

    private function customerCookies(): array
    {
        $cookies = [];
        $this->loginAs($cookies, $this->customer)->assertOk();

        return $cookies;
    }

    public function test_customer_cart_uses_server_prices_and_belongs_only_to_its_account(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create(['price' => '0.10']));
        $cookies = $this->customerCookies();
        $response = $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $cart = $response->json('data');
        $this->assertNull(collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'food_cart'));
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 3, 'revision' => $cart['revision']])
            ->assertOk()->assertJsonPath('data.total', '0.30')->assertJsonPath('data.total_quantity', 3)
            ->assertJsonMissingPath('data.guest_token_hash')->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.conflict');
        $this->assertDatabaseHas('carts', ['user_id' => $this->customer->id, 'tenant_id' => $this->bocatto->id, 'guest_token_hash' => null]);
    }

    public function test_visitors_cannot_read_or_modify_a_cart_even_with_an_old_cookie(): void
    {
        $cookies = ['food_cart' => str_repeat('a', 64)];
        foreach (['GET' => '/api/cart', 'POST' => '/api/cart/items', 'PATCH' => '/api/cart/items/1', 'DELETE' => '/api/cart/items/1'] as $method => $path) {
            $this->requestTo($cookies, $this->bocatto, $method, $path, ['product_id' => 1, 'quantity' => 1, 'revision' => 1])->assertUnauthorized();
        }
        $this->assertDatabaseCount('carts', 0);
    }

    public function test_quantity_edit_remove_and_stale_tab_are_handled(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create(['price' => '5.50']));
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $cart = $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertOk()->json('data');
        $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/cart/items/'.$product->id, ['quantity' => 2, 'revision' => 1])->assertConflict();
        $cart = $this->requestTo($cookies, $this->bocatto, 'PATCH', '/api/cart/items/'.$product->id, ['quantity' => 2, 'revision' => $cart['revision']])
            ->assertOk()->assertJsonPath('data.total', '11.00')->json('data');
        app(TenantContext::class)->run($this->bocatto, fn () => $product->update(['is_available' => false]));
        $this->requestTo($cookies, $this->bocatto, 'DELETE', '/api/cart/items/'.$product->id, ['revision' => $cart['revision']])
            ->assertOk()->assertJsonPath('data.total', '0.00')->assertJsonCount(0, 'data.items');
    }

    public function test_foreign_products_and_session_replays_do_not_mix_businesses(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $foreign = app(TenantContext::class)->run($this->other, fn () => Product::factory()->create());
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $foreign->id, 'quantity' => 1, 'revision' => 1])->assertUnprocessable();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertOk();
        $replay = $cookies;
        $this->requestTo($replay, $this->other, 'GET', '/api/cart')->assertUnauthorized();
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_logout_discards_the_cart_and_does_not_expose_it_to_others(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 2, 'revision' => 1])->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/auth/logout')->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertUnauthorized();
        $otherCustomer = $this->createAccount($this->bocatto);
        $this->loginAs($cookies, $otherCustomer)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->assertJsonCount(0, 'data.items');
        // Al volver a entrar, la selección no comprada ya no reaparece.
        $this->loginAs($cookies, $this->customer)->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')
            ->assertOk()->assertJsonCount(0, 'data.items')->assertJsonMissingPath('data.conflict');
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_cart_choice_endpoint_does_not_exist(): void
    {
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/resolve', ['choice' => 'guest'])->assertNotFound();
    }

    public function test_invalid_quantities_and_injected_prices_are_rejected(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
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
        $this->loginAs($cookies, $this->customer)->assertOk();
        app(TenantContext::class)->run($this->bocatto, function (): void {
            $this->customer->is_active = false;
            $this->customer->save();
        });
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertUnauthorized();
    }

    public function test_unavailable_product_or_category_cannot_be_added(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create(['is_available' => false]));
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertUnprocessable();
        app(TenantContext::class)->run($this->bocatto, function () use ($product): void {
            $product->update(['is_available' => true]);
            $product->category->update(['is_active' => false]);
        });
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertUnprocessable();
    }

    public function test_csrf_is_enforced_for_authenticated_cart_writes(): void
    {
        $product = app(TenantContext::class)->run($this->bocatto, fn () => Product::factory()->create());
        $cookies = $this->customerCookies();
        $this->requestTo($cookies, $this->bocatto, 'GET', '/api/cart')->assertOk();
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/cart/items', ['product_id' => $product->id, 'quantity' => 1, 'revision' => 1])->assertStatus(419);
    }
}
