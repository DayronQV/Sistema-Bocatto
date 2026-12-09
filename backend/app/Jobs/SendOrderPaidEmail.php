<?php

namespace App\Jobs;

use App\Mail\OrderPaidMail;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\InvoiceGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envía en segundo plano el aviso de pago aprobado, para que el pago responda al instante aunque el correo tarde. */
class SendOrderPaidEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $orderId, public readonly int $tenantId) {}

    public function handle(TenantContext $context, InvoiceGenerator $invoices): void
    {
        $business = Tenant::query()->findOrFail($this->tenantId);

        // El trabajo corre fuera de una solicitud: debe fijar explícitamente el negocio al que pertenece.
        $context->run($business, function () use ($business, $invoices): void {
            $order = Order::query()->with(['items', 'customer'])->findOrFail($this->orderId);
            // La factura llega al correo con el que el cliente se registró; el de facturación es solo el respaldo.
            $recipient = $order->customer?->email ?: $order->billing_email;
            if ($order->payment_status !== 'paid' || blank($recipient)) {
                return;
            }

            // La factura se genera una sola vez: si el otro trabajo ya la creó, solo se reutiliza.
            $order = $invoices->generate($order);

            Mail::to($recipient)->send(new OrderPaidMail($order, $business));
        });
    }
}
