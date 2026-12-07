<?php

namespace Tests\Feature;

use App\Models\DemoCard;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoCardSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class DemoPaymentTest extends TenantTestCase
{
    private User $customer;

    private Product $product;

    private DemoCard $card;

    private int $orderId;

    private array $cookies = [];

    private array $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
        $this->customer = $this->createAccount($this->bocatto);
        [$this->product, $this->card] = app(TenantContext::class)->run($this->bocatto, fn (): array => [
            Product::factory()->create(['price' => '8.50']),
            DemoCard::factory()->create(['number_digest' => DemoCard::digest('9000000000000001'), 'last_four' => '0001']),
        ]);
        $this->loginAs($this->cookies, $this->customer)->assertOk();
        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/cart');
        $this->cart = $this->requestTo($this->cookies, $this->bocatto, 'POST', '/api/cart/items', [
            'revision' => 1, 'product_id' => $this->product->id, 'quantity' => 2,
        ])->assertOk()->json('data');
        $this->orderId = $this->placeOrder();
    }

    public function test_approval_debits_once_starts_preparing_and_empties_the_cart(): void
    {
        Log::spy();
        $response = $this->pay()->assertCreated()->assertJsonPath('data.attempt.outcome', 'approved')
            ->assertJsonPath('data.order.payment_status', 'paid')->assertJsonPath('data.order.fulfillment_status', 'preparing')
            ->assertJsonPath('data.attempt.amount', '17.00')->assertJsonPath('data.attempt.last_four', '0001');
        $this->assertDatabaseHas('demo_cards', ['id' => $this->card->id, 'balance' => '83.00']);
        $this->assertDatabaseCount('order_status_history', 1);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $this->orderId, 'actor_id' => $this->customer->id, 'to_status' => 'preparing']);
        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/cart')->assertOk()->assertJsonCount(0, 'data.items');
        $response->assertDontSee('9000000000000001')->assertJsonMissingPath('data.attempt.request_digest')
            ->assertJsonMissingPath('data.attempt.card_number')->assertJsonMissingPath('data.attempt.cvv');
        Log::shouldHaveReceived('info')->with('payment.result', \Mockery::on(fn (array $context): bool => ! isset($context['card_number'], $context['cvv']) && $context['amount'] === '17.00'
        ))->once();
        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/orders/'.$this->orderId)
            ->assertOk()->assertJsonPath('data.approved_payment.last_four', '0001')->assertJsonCount(1, 'data.status_history');
    }

    public function test_order_history_lists_only_paid_orders_with_stats(): void
    {
        // Un pedido confirmado pero no pagado no se registra en el historial.
        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/orders')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('stats.total', 0);

        $this->pay()->assertCreated();

        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/orders')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->orderId)
            ->assertJsonPath('data.0.fulfillment_status', 'preparing')
            ->assertJsonPath('stats.total', 1)->assertJsonPath('stats.preparing', 1)
            ->assertJsonPath('stats.on_way', 0)->assertJsonPath('stats.delivered', 0);

        // El filtro por estado respeta el flujo de atención.
        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/orders?status=delivered')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_repeated_request_or_another_key_does_not_charge_again(): void
    {
        $data = $this->data();
        $id = $this->pay($data)->assertCreated()->json('data.attempt.id');
        $this->pay($data)->assertOk()->assertJsonPath('data.attempt.id', $id);
        $this->pay()->assertOk()->assertJsonPath('data.attempt.id', $id);
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertDatabaseHas('demo_cards', ['id' => $this->card->id, 'balance' => '83.00']);
        $this->assertDatabaseCount('order_status_history', 1);
    }

    public function test_a_key_cannot_be_reused_with_different_credentials(): void
    {
        $data = $this->data(['cvv' => '999']);
        $this->pay($data)->assertCreated()->assertJsonPath('data.attempt.outcome', 'declined');
        $data['cvv'] = '123';
        $this->pay($data)->assertConflict();
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertDatabaseHas('demo_cards', ['balance' => '100.00']);
    }

    #[TestWith(['insufficient_balance', ['balance' => '0.00'], []])]
    #[TestWith(['expired_card', ['expires_on' => '2020-12-31'], ['expiry' => '12/20']])]
    #[TestWith(['inactive_card', ['is_active' => false], []])]
    #[TestWith(['invalid_details', [], ['cvv' => '999']])]
    #[TestWith(['invalid_details', [], ['holder_name' => 'OTRA PERSONA']])]
    #[TestWith(['invalid_details', [], ['expiry' => '11/35']])]
    #[TestWith(['unknown_card', [], ['card_number' => '9000000000000099']])]
    public function test_declined_payment_keeps_balance_cart_and_order_without_attention(string $code, array $attributes, array $input): void
    {
        app(TenantContext::class)->run($this->bocatto, fn () => $this->card->update($attributes));
        $before = DB::table('demo_cards')->where('id', $this->card->id)->value('balance');
        $this->pay($this->data($input))->assertCreated()->assertJsonPath('data.attempt.result_code', $code)
            ->assertJsonPath('data.order.payment_status', 'failed')->assertJsonPath('data.order.fulfillment_status', null)
            ->assertJsonPath('data.order.remaining_attempts', 2)->assertDontSee($input['card_number'] ?? '9000000000000001');
        $this->assertSame($before, DB::table('demo_cards')->where('id', $this->card->id)->value('balance'));
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseCount('order_status_history', 0);
    }

    public function test_only_three_processed_attempts_are_allowed_and_replays_do_not_consume_one(): void
    {
        $data = $this->data(['cvv' => '999']);
        $this->pay($data)->assertCreated();
        $this->pay($data)->assertOk()->assertJsonPath('data.order.remaining_attempts', 2);
        $this->pay($this->data(['cvv' => '999']))->assertCreated();
        $this->pay($this->data(['cvv' => '999']))->assertCreated()->assertJsonPath('data.order.remaining_attempts', 0);
        $this->pay()->assertConflict();
        $this->assertDatabaseCount('payment_attempts', 3);
        $this->assertDatabaseHas('demo_cards', ['balance' => '100.00']);
    }

    public function test_expired_order_is_rejected_but_can_be_replaced_from_the_cart(): void
    {
        DB::table('orders')->where('id', $this->orderId)->update(['created_at' => now()->subHours(24)]);
        $this->pay()->assertConflict();
        $this->assertDatabaseCount('payment_attempts', 0);
        $this->cart = $this->requestTo($this->cookies, $this->bocatto, 'POST', '/api/cart/reopen')->assertOk()->json('data');
        $this->orderId = $this->placeOrder();
        $this->pay()->assertCreated()->assertJsonPath('data.attempt.outcome', 'approved');
    }

    public function test_replaced_or_modified_cart_cannot_be_paid(): void
    {
        $original = $this->orderId;
        $this->cart = $this->requestTo($this->cookies, $this->bocatto, 'POST', '/api/cart/reopen')->assertOk()->json('data');
        $this->pay()->assertConflict();
        $this->orderId = $this->placeOrder();
        $this->requestTo($this->cookies, $this->bocatto, 'POST', '/api/orders/'.$original.'/payments', $this->data())->assertConflict();
        $this->pay()->assertCreated();
    }

    public function test_snapshot_price_is_preserved_but_unavailable_products_cannot_be_paid(): void
    {
        app(TenantContext::class)->run($this->bocatto, fn () => $this->product->update(['price' => '50.00']));
        $this->pay()->assertCreated()->assertJsonPath('data.attempt.amount', '17.00');
    }

    public function test_unavailable_product_blocks_payment_without_consuming_an_attempt(): void
    {
        app(TenantContext::class)->run($this->bocatto, fn () => $this->product->update(['is_available' => false]));
        $this->pay()->assertConflict();
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_other_customers_tenants_and_roles_cannot_pay_someone_elses_order(): void
    {
        $customer = $this->createAccount($this->bocatto);
        $cookies = [];
        $this->loginAs($cookies, $customer);
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/orders/'.$this->orderId.'/payments', $this->data())->assertNotFound();
        $foreign = $this->createAccount($this->other);
        $cookies = [];
        $this->loginAs($cookies, $foreign);
        $this->requestTo($cookies, $this->other, 'GET', '/api/payment-cards')->assertOk()->assertJsonCount(0, 'data');
        $this->requestTo($cookies, $this->other, 'POST', '/api/orders/'.$this->orderId.'/payments', $this->data())->assertNotFound();
        $cookies = [];
        $this->loginAs($cookies, $this->administrator);
        $this->requestTo($cookies, $this->bocatto, 'POST', '/api/orders/'.$this->orderId.'/payments', $this->data())->assertForbidden();
        $anonymous = [];
        $this->requestTo($anonymous, $this->bocatto, 'POST', '/api/orders/'.$this->orderId.'/payments', $this->data())->assertUnauthorized();
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_invalid_input_cannot_inject_amount_status_or_card_ownership(): void
    {
        $this->pay($this->data(['cvv' => 'x', 'expiry' => '99/35', 'amount' => '0.01', 'payment_status' => 'paid', 'demo_card_id' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['cvv', 'expiry', 'amount', 'payment_status', 'demo_card_id'])
            ->assertDontSee('9000000000000001');
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_any_failure_rolls_back_balance_attempt_history_and_cart(): void
    {
        OrderStatusHistory::creating(static function (): void {
            throw new \RuntimeException('Fallo de prueba');
        });
        $this->pay()->assertStatus(500)->assertDontSee('9000000000000001');
        $this->assertDatabaseCount('payment_attempts', 0);
        $this->assertDatabaseCount('order_status_history', 0);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('demo_cards', ['id' => $this->card->id, 'balance' => '100.00']);
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'payment_status' => 'pending']);
    }

    public function test_demo_seeder_creates_ten_cards_only_in_bocatto_and_never_refills_balances(): void
    {
        $this->seed(DemoCardSeeder::class);
        $this->assertSame(10, DB::table('demo_cards')->where('tenant_id', $this->bocatto->id)->count());
        $this->assertSame(5, DB::table('demo_cards')->where('balance', '100.00')->count());
        $this->assertSame(5, DB::table('demo_cards')->where('balance', '0.00')->count());
        $this->pay()->assertCreated();
        $this->seed(DemoCardSeeder::class);
        $this->assertDatabaseHas('demo_cards', ['id' => $this->card->id, 'balance' => '83.00']);
        $this->assertSame(0, DB::table('demo_cards')->where('tenant_id', $this->other->id)->count());
        $this->requestTo($this->cookies, $this->bocatto, 'GET', '/api/payment-cards')
            ->assertOk()->assertJsonCount(10, 'data')->assertDontSee('9000000000000001')->assertDontSee('cvv_hash')->assertDontSee('number_digest');
    }

    public function test_csrf_is_required_for_payment(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->pay()->assertStatus(419);
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    private function pay(?array $data = null): TestResponse
    {
        return $this->requestTo($this->cookies, $this->bocatto, 'POST', '/api/orders/'.$this->orderId.'/payments', $data ?? $this->data());
    }

    private function data(array $overrides = []): array
    {
        return array_replace(['request_key' => Str::uuid()->toString(), 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123'], $overrides);
    }

    private function placeOrder(): int
    {
        return $this->requestTo($this->cookies, $this->bocatto, 'POST', '/api/orders', [
            'checkout_key' => Str::uuid()->toString(), 'cart_revision' => $this->cart['revision'], 'cart_fingerprint' => $this->cart['fingerprint'],
            'billing_name' => 'Cliente de prueba', 'billing_email' => 'cliente@example.com', 'document_number' => '0102030405',
            'delivery_phone' => '0991234567', 'delivery_address' => 'Calle de prueba 123', 'delivery_reference' => 'Casa ficticia',
        ])->assertCreated()->json('data.id');
    }
}
