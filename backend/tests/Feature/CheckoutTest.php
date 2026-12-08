<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class CheckoutTest extends TenantTestCase
{
    private User $customer;

    private Product $product;

    private array $cookies = [];

    private array $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
        $this->customer = $this->createAccount($this->business);
        $this->product = app(TenantContext::class)->run($this->business, fn () => Product::factory()->create(['name' => 'Pizza original', 'price' => '8.50']));
        $this->loginAs($this->cookies, $this->customer)->assertOk();
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart')->assertOk();
        $this->cart = $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/items', ['product_id' => $this->product->id, 'quantity' => 2, 'revision' => 1])->assertOk()->json('data');
    }

    public function test_order_is_pending_has_immutable_details_and_does_not_empty_cart(): void
    {
        $response = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())
            ->assertCreated()->assertJsonPath('data.payment_status', 'pending')->assertJsonPath('data.fulfillment_status', null)
            ->assertJsonPath('data.total', '17.00')->assertJsonPath('data.delivery_fee', '0.00')
            ->assertJsonPath('data.items.0.unit_price', '8.50')->assertJsonMissingPath('data.request_hash')
            ->assertJsonMissingPath('data.delivery_city');
        $id = $response->json('data.id');
        app(TenantContext::class)->run($this->business, fn () => $this->product->update(['name' => 'Nombre nuevo', 'price' => '20.00']));
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/pedidos/'.$id)
            ->assertOk()->assertJsonPath('data.items.0.name', 'Pizza original')->assertJsonPath('data.total', '17.00');
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_duplicate_confirmation_and_different_keys_do_not_duplicate_order(): void
    {
        $data = $this->data();
        $first = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertCreated()->json('data.id');
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertOk()->assertJsonPath('data.id', $first);
        $data['checkout_key'] = Str::uuid()->toString();
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertOk()->assertJsonPath('data.id', $first);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_same_key_with_other_data_is_rejected_and_original_stays_intact(): void
    {
        $data = $this->data();
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertCreated();
        $data['delivery_address'] = 'Una dirección diferente';
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertConflict();
        $this->assertDatabaseHas('orders', ['delivery_address' => 'Avenida Principal y Calle Segunda']);
    }

    public function test_price_change_requires_an_updated_confirmation(): void
    {
        $data = $this->data();
        app(TenantContext::class)->run($this->business, fn () => $this->product->update(['price' => '9.00']));
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertConflict();
        $this->assertDatabaseCount('orders', 0);
        $this->cart = $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart')->json('data');
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())->assertCreated()->assertJsonPath('data.total', '18.00');
    }

    public function test_unavailable_product_cannot_be_ordered_even_with_a_fresh_fingerprint(): void
    {
        app(TenantContext::class)->run($this->business, fn () => $this->product->update(['is_available' => false]));
        $this->cart = $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart')->json('data');
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_client_can_modify_pending_selection_and_previous_order_remains_as_history(): void
    {
        $first = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())->assertCreated()->json('data.id');
        $this->cart = $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/reopen')->assertOk()->json('data');
        $this->cart = $this->requestTo($this->cookies, $this->business, 'PATCH', '/api/cart/items/'.$this->product->id, ['quantity' => 1, 'revision' => $this->cart['revision']])->assertOk()->json('data');
        $data = $this->data(['delivery_reference' => 'Referencia corregida']);
        $second = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertCreated()->assertJsonPath('data.total', '8.50')->json('data.id');
        $this->assertNotSame($first, $second);
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/pedidos/'.$first)->assertOk()->assertJsonPath('data.total', '17.00');
        $this->assertNotNull(DB::table('orders')->where('id', $first)->value('superseded_at'));
        $this->assertDatabaseCount('orders', 2);
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $data)->assertOk()->assertJsonPath('data.id', $second);
    }

    public function test_delivery_details_can_be_corrected_after_explicitly_reopening_pending_order(): void
    {
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())->assertCreated();
        $this->cart = $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/reopen')->assertOk()->json('data');
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data(['delivery_address' => 'Nueva dirección de prueba']))->assertCreated();
        $this->assertDatabaseCount('orders', 2);
    }

    public function test_only_the_owner_customer_can_read_the_order_and_other_tenant_ids_are_not_visible(): void
    {
        $id = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())->assertCreated()->json('data.id');
        $otherCustomer = $this->createAccount($this->business);
        $otherCookies = [];
        $this->loginAs($otherCookies, $otherCustomer)->assertOk();
        $this->requestTo($otherCookies, $this->business, 'GET', '/api/pedidos/'.$id)->assertNotFound();
        $this->requestTo($otherCookies, $this->business, 'GET', '/api/pedidos')->assertOk()->assertJsonCount(0, 'data');
        $foreign = $this->createAccount($this->other);
        $foreignCookies = [];
        $this->loginAs($foreignCookies, $foreign)->assertOk();
        $this->requestTo($foreignCookies, $this->other, 'GET', '/api/pedidos/'.$id)->assertNotFound();
        $anonymous = [];
        $this->requestTo($anonymous, $this->business, 'GET', '/api/pedidos/'.$id)->assertUnauthorized();
    }

    public function test_invalid_cedula_phone_prices_and_city_fields_are_rejected(): void
    {
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data([
            'document_number' => '123', 'delivery_phone' => '123', 'total' => '0.01', 'delivery_city' => 'Cuenca', 'payment_status' => 'paid',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['document_number', 'delivery_phone', 'total', 'delivery_city', 'payment_status']);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_historical_order_fields_cannot_be_modified_through_the_model(): void
    {
        $id = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())->assertCreated()->json('data.id');
        $this->expectException(\LogicException::class);
        app(TenantContext::class)->run($this->business, fn () => Order::findOrFail($id)->update(['total' => '0.01']));
    }

    public function test_logout_cancels_the_unpaid_pending_order_and_empties_the_cart(): void
    {
        $id = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())
            ->assertCreated()->json('data.id');

        $this->requestTo($this->cookies, $this->business, 'POST', '/api/auth/logout')->assertOk();

        app(TenantContext::class)->run($this->business, function () use ($id): void {
            $order = Order::findOrFail($id);
            $this->assertNotNull($order->superseded_at, 'El pedido no pagado debe cancelarse al cerrar sesión.');
            $this->assertSame('pending', $order->payment_status);
        });
        $this->assertDatabaseCount('cart_items', 0);

        // Al volver a entrar no queda carrito ni pedido pendiente que reabrir.
        $this->loginAs($this->cookies, $this->customer)->assertOk();
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart')->assertOk()->assertJsonCount(0, 'data.items');
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/reopen')->assertConflict();
    }

    public function test_optional_delivery_location_is_stored_and_returned_to_the_owner(): void
    {
        $order = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data([
            'delivery_lat' => -2.1453211, 'delivery_lng' => -79.9678543,
        ]))->assertCreated()->json('data');

        $this->assertSame(-2.1453211, $order['delivery_lat']);
        $this->assertSame(-79.9678543, $order['delivery_lng']);
        $this->assertDatabaseHas('orders', ['id' => $order['id'], 'delivery_lat' => -2.1453211, 'delivery_lng' => -79.9678543]);
    }

    public function test_order_without_location_keeps_coordinates_null(): void
    {
        $order = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data())
            ->assertCreated()->json('data');

        $this->assertNull($order['delivery_lat']);
        $this->assertNull($order['delivery_lng']);
    }

    public function test_out_of_range_or_half_filled_coordinates_are_rejected(): void
    {
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data([
            'delivery_lat' => 120, 'delivery_lng' => 500,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['delivery_lat', 'delivery_lng']);

        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', $this->data([
            'delivery_lat' => -2.14,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['delivery_lng']);

        $this->assertDatabaseCount('orders', 0);
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'checkout_key' => Str::uuid()->toString(), 'cart_revision' => $this->cart['revision'], 'cart_fingerprint' => $this->cart['fingerprint'],
            'billing_name' => 'Cliente de Prueba', 'billing_email' => 'cliente@example.com', 'document_number' => '0102030405',
            'delivery_phone' => '0991234567', 'delivery_address' => 'Avenida Principal y Calle Segunda', 'delivery_reference' => 'Casa blanca de prueba',
        ], $overrides);
    }
}
