<?php

namespace Tests\Feature;

use App\Jobs\GenerateInvoice;
use App\Jobs\SendOrderPaidEmail;
use App\Mail\OrderPaidMail;
use App\Models\DemoCard;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class OrderPaidEmailTest extends TenantTestCase
{
    private User $customer;

    private int $orderId;

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->customer = $this->createAccount($this->business);
        $product = app(TenantContext::class)->run($this->business, function (): Product {
            DemoCard::factory()->create(['number_digest' => DemoCard::digest('9000000000000001'), 'last_four' => '0001']);

            return Product::factory()->create(['name' => 'Hamburguesa doble', 'price' => '8.50']);
        });
        $this->loginAs($this->cookies, $this->customer)->assertOk();
        $this->requestTo($this->cookies, $this->business, 'GET', '/api/cart');
        $cart = $this->requestTo($this->cookies, $this->business, 'POST', '/api/cart/items', [
            'revision' => 1, 'product_id' => $product->id, 'quantity' => 2,
        ])->assertOk()->json('data');
        $this->orderId = $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos', [
            'checkout_key' => Str::uuid()->toString(), 'cart_revision' => $cart['revision'], 'cart_fingerprint' => $cart['fingerprint'],
            'billing_name' => 'Cliente de prueba', 'billing_email' => 'facturacion@example.com', 'document_number' => '0102030405',
            'delivery_phone' => '0991234567', 'delivery_address' => 'Calle de prueba 123', 'delivery_reference' => 'Casa ficticia',
        ])->assertCreated()->json('data.id');
    }

    public function test_an_approved_payment_queues_the_email_but_a_declined_one_does_not(): void
    {
        Queue::fake();

        $this->pay(['cvv' => '999'])->assertCreated()->assertJsonPath('data.order.payment_status', 'failed');
        Queue::assertNotPushed(SendOrderPaidEmail::class);

        $this->pay()->assertCreated()->assertJsonPath('data.order.payment_status', 'paid');
        Queue::assertPushed(SendOrderPaidEmail::class, fn (SendOrderPaidEmail $job): bool => $job->orderId === $this->orderId && $job->tenantId === $this->business->id);
        Queue::assertPushed(GenerateInvoice::class, 1);
    }

    public function test_the_job_emails_the_customer_the_order_summary_with_the_invoice_attached(): void
    {
        Queue::fake();
        Mail::fake();
        $this->pay()->assertCreated();
        app(TenantContext::class)->clear();

        $this->sendEmailJob();

        $number = 'F-'.str_pad((string) $this->orderId, 8, '0', STR_PAD_LEFT);
        $path = 'invoices/'.$this->business->id.'/'.$number.'.pdf';
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($path));
        Mail::assertSentCount(1);
        Mail::assertSent(OrderPaidMail::class, function (OrderPaidMail $mail) use ($number, $path): bool {
            $html = $mail->render();
            $invoice = Attachment::fromStorageDisk('local', $path)->as('Factura-'.$number.'.pdf')->withMime('application/pdf');

            return $mail->hasTo($this->customer->email)
                && ! $mail->hasTo('facturacion@example.com')
                && $mail->hasAttachment($invoice)
                && str_contains((string) $mail->envelope()->subject, 'Pedido #'.$this->orderId)
                && str_contains($html, 'Hamburguesa doble')
                && str_contains($html, '$17.00')
                && str_contains($html, 'Calle de prueba 123')
                && str_contains($html, $this->business->name)
                && str_contains($html, $number);
        });
    }

    public function test_the_job_sends_nothing_for_an_order_that_is_not_paid(): void
    {
        Mail::fake();

        $this->sendEmailJob();

        Mail::assertNothingSent();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function sendEmailJob(): void
    {
        (new SendOrderPaidEmail($this->orderId, $this->business->id))->handle(app(TenantContext::class), app(InvoiceGenerator::class));
    }

    private function pay(array $overrides = []): TestResponse
    {
        return $this->requestTo($this->cookies, $this->business, 'POST', '/api/pedidos/'.$this->orderId.'/pagos', array_replace([
            'request_key' => Str::uuid()->toString(), 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123',
        ], $overrides));
    }
}
