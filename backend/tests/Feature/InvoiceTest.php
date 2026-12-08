<?php

namespace Tests\Feature;

use App\Jobs\GenerateInvoice;
use App\Models\DemoCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class InvoiceTest extends TenantTestCase
{
    private User $customer;

    private int $orderId;

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->createShoppingTables();
        $this->customer = $this->createAccount($this->business);
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            DemoCard::factory()->create(['number_digest' => DemoCard::digest('9000000000000001'), 'last_four' => '0001']);

            return Product::factory()->create(['price' => '8.50']);
        });
        $this->loginAs($this->cookies, $this->customer)->assertOk();
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart');
        $cart = $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/items', [
            'revision' => 1, 'product_id' => $product->id, 'quantity' => 2,
        ])->assertOk()->json('data');
        $this->orderId = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', [
            'checkout_key' => Str::uuid()->toString(), 'cart_revision' => $cart['revision'], 'cart_fingerprint' => $cart['fingerprint'],
            'billing_name' => 'Cliente de prueba', 'billing_email' => 'cliente@example.com', 'document_number' => '0102030405',
            'delivery_phone' => '0991234567', 'delivery_address' => 'Calle de prueba 123', 'delivery_reference' => 'Casa ficticia',
        ])->assertCreated()->json('data.id');
    }

    public function test_an_approved_payment_queues_the_invoice_but_a_declined_one_does_not(): void
    {
        Queue::fake();

        $this->pay(['cvv' => '999'])->assertCreated()->assertJsonPath('data.order.payment_status', 'failed');
        Queue::assertNothingPushed();

        $this->pay()->assertCreated()->assertJsonPath('data.order.payment_status', 'paid')
            ->assertJsonPath('data.order.invoice.ready', false);
        Queue::assertPushed(GenerateInvoice::class, fn (GenerateInvoice $job): bool => $job->orderId === $this->orderId && $job->tenantId === $this->business->id);
    }

    public function test_the_job_creates_a_private_pdf_even_without_a_business_context(): void
    {
        Queue::fake();
        $this->pay()->assertCreated();
        app(TenantContext::class)->clear();

        (new GenerateInvoice($this->orderId, $this->business->id))->handle(app(InvoiceGenerator::class), app(TenantContext::class));

        $number = 'F-'.str_pad((string) $this->orderId, 8, '0', STR_PAD_LEFT);
        $path = 'invoices/'.$this->business->id.'/'.$number.'.pdf';
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($path));
        $this->assertDatabaseHas('orders', ['id' => $this->orderId, 'invoice_number' => $number, 'invoice_path' => $path]);
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/pedidos/'.$this->orderId)
            ->assertOk()->assertJsonPath('data.invoice.ready', true)->assertJsonPath('data.invoice.number', $number);
    }

    public function test_generating_twice_keeps_the_same_number_and_file(): void
    {
        Queue::fake();
        $this->pay()->assertCreated();
        $generator = app(InvoiceGenerator::class);

        $first = app(TenantContext::class)->run($this->business, fn (): Order => $generator->generate(Order::findOrFail($this->orderId)));
        $issued = $first->invoice_issued_at;
        $second = app(TenantContext::class)->run($this->business, fn (): Order => $generator->generate(Order::findOrFail($this->orderId)));

        $this->assertSame($first->invoice_number, $second->invoice_number);
        $this->assertTrue($issued->equalTo($second->invoice_issued_at));
        $this->assertCount(1, Storage::disk('local')->allFiles('invoices'));
    }

    public function test_the_customer_downloads_the_pdf_and_it_is_generated_when_the_worker_has_not_run(): void
    {
        Queue::fake();
        $this->pay()->assertCreated();

        $response = $this->requestTo($this->cookies, $this->business, 'GET', '/api/pedidos/'.$this->orderId.'/comprobante')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('Comprobante-F-', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_only_the_owner_of_a_paid_order_can_download_it(): void
    {
        Queue::fake();
        $unpaid = $this->requestTo($this->cookies, $this->business, 'GET', '/api/pedidos/'.$this->orderId.'/comprobante');
        $unpaid->assertNotFound();

        $this->pay()->assertCreated();
        $visitor = [];
        $this->requestTo($visitor, $this->business, 'GET', '/api/pedidos/'.$this->orderId.'/comprobante')->assertUnauthorized();

        $stranger = $this->createAccount($this->business, ['email' => 'otro@example.com']);
        $this->loginAs($visitor, $stranger)->assertOk();
        $this->requestTo($visitor, $this->business, 'GET', '/api/pedidos/'.$this->orderId.'/comprobante')->assertNotFound();

        $foreign = $this->createAccount($this->other, ['email' => 'cliente@example.com']);
        $elsewhere = [];
        $this->loginAs($elsewhere, $foreign)->assertOk();
        $this->requestTo($elsewhere, $this->other, 'GET', '/api/pedidos/'.$this->orderId.'/comprobante')->assertNotFound();
    }

    public function test_business_staff_downloads_invoices_of_their_own_business_only(): void
    {
        Queue::fake();
        $this->pay()->assertCreated();
        $dispatcher = $this->createAccount($this->business, ['role' => 'dispatcher', 'email' => 'despacho@example.com']);
        $staff = [];
        $this->loginAs($staff, $dispatcher)->assertOk();

        $this->requestTo($staff, $this->business, 'GET', '/api/despacho/pedidos/'.$this->orderId.'/comprobante')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $outsider = [];
        $this->loginAs($outsider, $this->otherAdministrator)->assertOk();
        $this->requestTo($outsider, $this->other, 'GET', '/api/despacho/pedidos/'.$this->orderId.'/comprobante')->assertNotFound();

        $this->requestTo($this->cookies, $this->business, 'GET', '/api/despacho/pedidos/'.$this->orderId.'/comprobante')->assertForbidden();
    }

    private function pay(array $overrides = []): TestResponse
    {
        return $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos/'.$this->orderId.'/pagos', array_replace([
            'request_key' => Str::uuid()->toString(), 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123',
        ], $overrides));
    }
}
