<?php

namespace Tests\Feature;

use App\Models\DemoCard;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class DeliveryTest extends TenantTestCase
{
    private User $customer;

    private User $dispatcher;

    private User $courier;

    private Product $product;

    private int $orderId;

    private array $client = [];

    private array $staff = [];

    private array $rider = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
        $this->customer = $this->createAccount($this->business);
        $this->dispatcher = $this->createAccount($this->business, ['role' => 'dispatcher', 'email' => 'despacho@example.com']);
        $this->courier = $this->createAccount($this->business, ['role' => 'delivery', 'email' => 'repartidor@example.com']);
        [$this->product] = app(TenantContext::class)->run($this->business, fn (): array => [
            Product::factory()->create(['price' => '8.50']),
            DemoCard::factory()->create(['number_digest' => DemoCard::digest('9000000000000001'), 'last_four' => '0001']),
        ]);
        $this->loginAs($this->client, $this->customer)->assertOk();
        $this->orderId = $this->placePaidOrder();
        $this->loginAs($this->staff, $this->dispatcher)->assertOk();
        $this->loginAs($this->rider, $this->courier)->assertOk();
    }

    public function test_courier_lists_only_assigned_paid_orders_without_fiscal_data(): void
    {
        // Sin asignación el repartidor no ve el pedido.
        $this->requestTo($this->rider, $this->business, 'GET', '/api/delivery/orders')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('stats.total', 0);

        $this->assignToCourier();

        $this->requestTo($this->rider, $this->business, 'GET', '/api/delivery/orders')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->orderId)
            ->assertJsonPath('data.0.fulfillment_status', 'on_way')
            ->assertJsonPath('data.0.next_status', 'delivered')
            ->assertJsonPath('data.0.item_count', 1)
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.on_way', 1)
            ->assertJsonPath('stats.delivered', 0)
            ->assertJsonMissingPath('data.0.document_number')
            ->assertJsonMissingPath('data.0.billing_email');
    }

    public function test_courier_sees_on_way_deliveries_before_the_delivered_ones(): void
    {
        $this->assignToCourier();
        $second = $this->placePaidOrder();
        DB::table('orders')->where('id', $second)->update(['fulfillment_status' => 'on_way', 'delivery_id' => $this->courier->id]);
        $this->deliver()->assertOk();
        $third = $this->placePaidOrder();
        DB::table('orders')->where('id', $third)->update(['fulfillment_status' => 'on_way', 'delivery_id' => $this->courier->id]);

        // El pedido entregado va al final aunque sea el más antiguo; lo que sigue en camino, más reciente primero.
        $this->requestTo($this->rider, $this->business, 'GET', '/api/delivery/orders')->assertOk()
            ->assertJsonPath('data.*.id', [$third, $second, $this->orderId])
            ->assertJsonPath('data.2.fulfillment_status', 'delivered');
    }

    public function test_courier_sees_assigned_order_detail_with_delivery_data(): void
    {
        $this->assignToCourier();

        $this->requestTo($this->rider, $this->business, 'GET', '/api/delivery/orders/'.$this->orderId)
            ->assertOk()
            ->assertJsonPath('data.delivery_phone', '0991234567')
            ->assertJsonPath('data.delivery_address', 'Calle de prueba 123')
            ->assertJsonPath('data.delivery_reference', 'Casa ficticia')
            ->assertJsonPath('data.delivery_lat', -2.17)
            ->assertJsonPath('data.delivery_lng', -79.92)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonCount(2, 'data.status_history')
            ->assertJsonPath('data.status_history.1.status', 'on_way')
            ->assertJsonMissingPath('data.document_number');
    }

    public function test_courier_marks_assigned_order_as_delivered(): void
    {
        $this->assignToCourier();

        $this->deliver()->assertOk()->assertJsonPath('data.fulfillment_status', 'delivered')
            ->assertJsonPath('data.next_status', null)
            ->assertJsonCount(3, 'data.status_history')
            ->assertJsonPath('data.status_history.2.status', 'delivered');
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'fulfillment_status' => 'delivered']);
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $this->orderId, 'actor_id' => $this->courier->id, 'from_status' => 'on_way', 'to_status' => 'delivered',
        ]);

        // Un pedido ya entregado no vuelve a entregarse.
        $this->deliver()->assertForbidden();
        $this->assertDatabaseCount('order_status_history', 3);
    }

    public function test_courier_cannot_deliver_an_order_still_preparing(): void
    {
        // El pedido sigue en preparación y sin repartidor asignado.
        $this->deliver()->assertForbidden();
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'fulfillment_status' => 'preparing']);
        $this->assertDatabaseCount('order_status_history', 1);
    }

    public function test_courier_cannot_reach_orders_assigned_to_another_courier(): void
    {
        $other = $this->createAccount($this->business, ['role' => 'delivery', 'email' => 'otro-repartidor@example.com']);
        $this->assignToCourier($other);

        $this->requestTo($this->rider, $this->business, 'GET', '/api/delivery/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->requestTo($this->rider, $this->business, 'GET', '/api/delivery/orders/'.$this->orderId)->assertForbidden();
        $this->deliver()->assertForbidden();
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'fulfillment_status' => 'on_way']);
    }

    public function test_customer_sees_delivered_status_after_courier_confirms(): void
    {
        $this->assignToCourier();
        $this->deliver()->assertOk();

        $this->requestTo($this->client, $this->business, 'GET', '/api/orders/'.$this->orderId)
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'delivered')
            ->assertJsonCount(3, 'data.status_history')
            ->assertJsonPath('data.status_history.2.status', 'delivered');
    }

    public function test_dispatcher_customers_other_tenants_and_guests_cannot_reach_delivery(): void
    {
        $this->assignToCourier();

        // El despachador gestiona la atención, no las entregas.
        $this->requestTo($this->staff, $this->business, 'GET', '/api/delivery/orders')->assertForbidden();
        $this->requestTo($this->client, $this->business, 'GET', '/api/delivery/orders')->assertForbidden();

        $foreignCourier = $this->createAccount($this->other, ['role' => 'delivery', 'email' => 'repartidor@example.com']);
        $foreign = [];
        $this->loginAs($foreign, $foreignCourier)->assertOk();
        $this->requestTo($foreign, $this->other, 'GET', '/api/delivery/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->requestTo($foreign, $this->other, 'GET', '/api/delivery/orders/'.$this->orderId)->assertNotFound();
        $this->requestTo($foreign, $this->other, 'POST', '/api/delivery/orders/'.$this->orderId.'/delivered')->assertNotFound();

        $guest = [];
        $this->requestTo($guest, $this->business, 'GET', '/api/delivery/orders')->assertUnauthorized();
    }

    /** Mueve el pedido a «En camino» asignándolo a un repartidor del negocio. */
    private function assignToCourier(?User $courier = null): void
    {
        $courier ??= $this->courier;
        $this->requestTo($this->staff, $this->business, 'POST', '/api/fulfillment/orders/'.$this->orderId.'/status', [
            'to_status' => 'on_way', 'delivery_id' => $courier->id,
        ])->assertOk();
    }

    private function deliver(): TestResponse
    {
        return $this->requestTo($this->rider, $this->business, 'POST', '/api/delivery/orders/'.$this->orderId.'/delivered');
    }

    /** Registra y paga un pedido para el cliente de prueba, con ubicación de entrega. */
    private function placePaidOrder(): int
    {
        $cart = $this->requestTo($this->client, $this->business, 'POST', '/api/cart/items', [
            'revision' => $this->requestTo($this->client, $this->business, 'GET', '/api/cart')->json('data.revision'),
            'product_id' => $this->product->id, 'quantity' => 2,
        ])->assertOk()->json('data');

        $orderId = $this->requestTo($this->client, $this->business, 'POST', '/api/orders', [
            'checkout_key' => Str::uuid()->toString(), 'cart_revision' => $cart['revision'], 'cart_fingerprint' => $cart['fingerprint'],
            'billing_name' => 'Cliente de prueba', 'billing_email' => 'cliente@example.com', 'document_number' => '0102030405',
            'delivery_phone' => '0991234567', 'delivery_address' => 'Calle de prueba 123', 'delivery_reference' => 'Casa ficticia',
            'delivery_lat' => -2.17, 'delivery_lng' => -79.92,
        ])->assertCreated()->json('data.id');

        $this->requestTo($this->client, $this->business, 'POST', '/api/orders/'.$orderId.'/payments', [
            'request_key' => Str::uuid()->toString(), 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123',
        ])->assertCreated()->assertJsonPath('data.order.fulfillment_status', 'preparing');

        return $orderId;
    }
}
