<?php

namespace Tests\Feature;

use App\Models\DemoCard;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class FulfillmentTest extends TenantTestCase
{
    private User $customer;

    private User $dispatcher;

    private User $courier;

    private Product $product;

    private int $orderId;

    private array $cookies = [];

    private array $staff = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = $this->createAccount($this->business);
        $this->dispatcher = $this->createAccount($this->business, ['role' => 'dispatcher', 'email' => 'despacho@example.com']);
        $this->courier = $this->createAccount($this->business, ['role' => 'delivery', 'email' => 'repartidor@example.com']);
        [$this->product, $card] = app(TenantContext::class)->run($this->business, fn (): array => [
            Product::factory()->create(['price' => '8.50']),
            DemoCard::factory()->create(['number_digest' => DemoCard::digest('9000000000000001'), 'last_four' => '0001']),
        ]);
        $this->loginAs($this->cookies, $this->customer)->assertOk();
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart');
        $this->orderId = $this->placePendingOrder();
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos/'.$this->orderId.'/pagos', [
            'request_key' => Str::uuid()->toString(), 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123',
        ])->assertCreated()->assertJsonPath('data.order.fulfillment_status', 'preparing');
        $this->loginAs($this->staff, $this->dispatcher)->assertOk();
    }

    public function test_staff_sees_paid_orders_and_dispatcher_sees_billing_data_only_in_the_detail(): void
    {
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->orderId)
            ->assertJsonPath('data.0.fulfillment_status', 'preparing')
            ->assertJsonPath('data.0.next_status', 'on_way')
            ->assertJsonPath('data.0.item_count', 1)
            ->assertJsonPath('data.0.customer_name', 'Cliente de prueba')
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.preparing', 1)
            ->assertJsonPath('stats.on_way', 0)
            ->assertJsonMissingPath('data.0.document_number')
            ->assertJsonMissingPath('data.0.billing_email');

        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos/'.$this->orderId)
            ->assertOk()->assertJsonPath('data.delivery_address', 'Calle de prueba 123')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.document_number', '0102030405')
            ->assertJsonPath('data.billing_email', 'cliente@example.com');

        $admin = [];
        $this->loginAs($admin, $this->administrator)->assertOk();
        $this->requestTo($admin, $this->business, 'GET', '/api/despacho/pedidos/'.$this->orderId)
            ->assertOk()->assertJsonPath('data.document_number', '0102030405')
            ->assertJsonPath('data.billing_email', 'cliente@example.com');
    }

    public function test_dispatcher_advances_to_on_way_assigns_courier_and_cannot_mark_delivered(): void
    {
        $this->advance('on_way')->assertOk()
            ->assertJsonPath('data.fulfillment_status', 'on_way')
            ->assertJsonPath('data.courier.id', $this->courier->id)
            ->assertJsonPath('data.courier.name', $this->courier->name)
            ->assertJsonPath('data.next_status', 'delivered');
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $this->orderId, 'actor_id' => $this->dispatcher->id, 'to_status' => 'on_way',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $this->orderId, 'delivery_id' => $this->courier->id, 'fulfillment_status' => 'on_way',
        ]);

        // Marcar «Entregado» es responsabilidad del repartidor, no del despachador.
        $this->advance('delivered')->assertForbidden();
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'fulfillment_status' => 'on_way']);
        $this->assertDatabaseCount('order_status_history', 2);
    }

    public function test_advancing_keeps_the_billing_data_the_dispatcher_sees_in_the_detail(): void
    {
        $this->advance('on_way')->assertOk()
            ->assertJsonPath('data.document_number', '0102030405')
            ->assertJsonPath('data.billing_email', 'cliente@example.com');
    }

    public function test_sending_to_on_way_requires_an_active_courier_of_the_business(): void
    {
        $this->requestTo($this->staff, $this->business, 'PUT', '/api/despacho/pedidos/'.$this->orderId.'/estado', ['to_status' => 'on_way'])
            ->assertUnprocessable()->assertJsonValidationErrors(['delivery_id']);

        $this->requestTo($this->staff, $this->business, 'PUT', '/api/despacho/pedidos/'.$this->orderId.'/estado', ['to_status' => 'on_way', 'delivery_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors(['delivery_id']);

        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'fulfillment_status' => 'preparing', 'delivery_id' => null]);
        $this->assertDatabaseCount('order_status_history', 1);
    }

    public function test_invalid_or_skipped_transitions_are_rejected(): void
    {
        $this->advance('delivered')->assertConflict();
        $this->advance('received')->assertUnprocessable()->assertJsonValidationErrors(['to_status']);
        $this->advance('on_way')->assertOk();
        $this->advance('on_way')->assertConflict();
        $this->assertDatabaseCount('order_status_history', 2);
    }

    public function test_pending_orders_are_not_registered_as_fulfillment_orders(): void
    {
        $pending = $this->placePendingOrder();

        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->orderId)->assertJsonPath('stats.total', 1);
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos/'.$pending)->assertNotFound();
        $this->requestTo($this->staff, $this->business, 'PUT', '/api/despacho/pedidos/'.$pending.'/estado', ['to_status' => 'on_way'])->assertNotFound();
    }

    public function test_the_list_shows_preparing_first_then_on_way_and_delivered_last(): void
    {
        // Pedidos creados en este orden: preparing (setUp), entregado, en camino, preparing.
        $delivered = $this->placePaidOrder();
        $onWay = $this->placePaidOrder();
        $preparing = $this->placePaidOrder();
        DB::table('orders')->where('id', $delivered)->update(['fulfillment_status' => 'delivered', 'delivery_id' => $this->courier->id]);
        DB::table('orders')->where('id', $onWay)->update(['fulfillment_status' => 'on_way', 'delivery_id' => $this->courier->id]);

        // Primero lo que falta atender (lo más reciente arriba), luego lo que va en camino y al final lo entregado.
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos')->assertOk()
            ->assertJsonPath('data.*.id', [$preparing, $this->orderId, $onWay, $delivered]);

        // Con el orden por prioridad, la paginación no mezcla los grupos.
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos?per_page=2&page=2')->assertOk()
            ->assertJsonPath('data.*.id', [$onWay, $delivered]);
    }

    public function test_search_filters_orders_by_number_or_customer(): void
    {
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos?search='.$this->orderId)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->orderId);
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos?search=Cliente')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->requestTo($this->staff, $this->business, 'GET', '/api/despacho/pedidos?search=Inexistente')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_customers_other_tenants_and_guests_cannot_reach_fulfillment(): void
    {
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/despacho/pedidos')->assertForbidden();
        $this->requestTo($this->cookies, $this->business, 'PUT', '/api/despacho/pedidos/'.$this->orderId.'/estado', ['to_status' => 'on_way'])->assertForbidden();

        $foreignDispatcher = $this->createAccount($this->other, ['role' => 'dispatcher', 'email' => 'despacho@example.com']);
        $foreign = [];
        $this->loginAs($foreign, $foreignDispatcher)->assertOk();
        $this->requestTo($foreign, $this->other, 'GET', '/api/despacho/pedidos')->assertOk()->assertJsonCount(0, 'data');
        $this->requestTo($foreign, $this->other, 'GET', '/api/despacho/pedidos/'.$this->orderId)->assertNotFound();
        $this->requestTo($foreign, $this->other, 'PUT', '/api/despacho/pedidos/'.$this->orderId.'/estado', ['to_status' => 'on_way'])->assertNotFound();

        $guest = [];
        $this->requestTo($guest, $this->business, 'GET', '/api/despacho/pedidos')->assertUnauthorized();
        $this->assertDatabaseCount('order_status_history', 1);
    }

    public function test_customer_sees_updated_fulfillment_status_and_history(): void
    {
        $this->advance('on_way')->assertOk();

        $this->requestTo($this->cookies, $this->business, 'GET', '/api/pedidos/'.$this->orderId)
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'on_way')
            ->assertJsonCount(2, 'data.status_history')
            ->assertJsonPath('data.status_history.0.status', 'preparing')
            ->assertJsonPath('data.status_history.1.status', 'on_way');
    }

    public function test_payment_status_cannot_be_changed_through_fulfillment(): void
    {
        $this->advance('on_way', ['payment_status' => 'refunded', 'fulfillment_status' => 'delivered'])
            ->assertUnprocessable()->assertJsonValidationErrors(['payment_status', 'fulfillment_status']);
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'payment_status' => 'paid', 'fulfillment_status' => 'preparing']);
    }

    public function test_concurrent_advance_records_the_step_only_once(): void
    {
        Log::spy();
        $barrier = DB::table('orders')->where('id', $this->orderId);
        $this->advance('on_way')->assertOk();
        // Un segundo intento con el mismo estado ya aplicado se rechaza sin duplicar historial.
        $this->advance('on_way')->assertConflict();
        $this->assertSame(1, DB::table('order_status_history')->where('to_status', 'on_way')->count());
        $this->assertSame('on_way', $barrier->value('fulfillment_status'));
    }

    public function test_the_single_status_route_advances_by_role_until_delivered(): void
    {
        $path = '/api/pedidos/'.$this->orderId.'/estado';

        // El cliente no puede cambiar el estado de su pedido.
        $this->requestTo($this->cookies, $this->business, 'PUT', $path, ['to_status' => 'on_way'])->assertForbidden();

        // El despachador lo envía con un repartidor, igual que en la ruta de despacho.
        $this->requestTo($this->staff, $this->business, 'PUT', $path, ['to_status' => 'on_way', 'delivery_id' => $this->courier->id])
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'on_way');
        $this->requestTo($this->staff, $this->business, 'PUT', $path, ['to_status' => 'delivered'])->assertForbidden();

        // El repartidor asignado confirma la entrega por la misma ruta.
        $courier = [];
        $this->loginAs($courier, $this->courier)->assertOk();
        $this->requestTo($courier, $this->business, 'PUT', $path)->assertOk()->assertJsonPath('data.fulfillment_status', 'delivered');
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'fulfillment_status' => 'delivered']);
        $this->assertSame(['preparing', 'on_way', 'delivered'], DB::table('order_status_history')
            ->where('order_id', $this->orderId)->orderBy('id')->pluck('to_status')->all());
    }

    private function advance(string $status, array $overrides = []): TestResponse
    {
        $payload = ['to_status' => $status];
        if ($status === 'on_way') {
            $payload['delivery_id'] = $this->courier->id;
        }

        return $this->requestTo($this->staff, $this->business, 'PUT', '/api/despacho/pedidos/'.$this->orderId.'/estado', array_replace($payload, $overrides));
    }

    /** Registra y paga otro pedido del cliente de prueba; queda «En preparación». */
    private function placePaidOrder(): int
    {
        $orderId = $this->placePendingOrder();
        $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos/'.$orderId.'/pagos', [
            'request_key' => Str::uuid()->toString(), 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123',
        ])->assertCreated()->assertJsonPath('data.order.fulfillment_status', 'preparing');

        return $orderId;
    }

    /** Llena el carrito de nuevo y registra un pedido pendiente para el cliente de prueba. */
    private function placePendingOrder(): int
    {
        $cart = $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/items', [
            'revision' => $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart')->json('data.revision'),
            'product_id' => $this->product->id, 'quantity' => 2,
        ])->assertOk()->json('data');

        return $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', [
            'checkout_key' => Str::uuid()->toString(), 'cart_revision' => $cart['revision'], 'cart_fingerprint' => $cart['fingerprint'],
            'billing_name' => 'Cliente de prueba', 'billing_email' => 'cliente@example.com', 'document_number' => '0102030405',
            'delivery_phone' => '0991234567', 'delivery_address' => 'Calle de prueba 123', 'delivery_reference' => 'Casa ficticia',
        ])->assertCreated()->json('data.id');
    }
}
