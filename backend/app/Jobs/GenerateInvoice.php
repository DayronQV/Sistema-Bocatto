<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\Tenant;
use App\Services\InvoiceGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Genera en segundo plano el comprobante de un pedido recién pagado, para que el pago responda al instante. */
class GenerateInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $orderId, public readonly int $tenantId) {}

    public function handle(InvoiceGenerator $invoices, TenantContext $context): void
    {
        // El trabajo corre fuera de una solicitud: debe fijar explícitamente el negocio al que pertenece.
        $context->run(Tenant::query()->findOrFail($this->tenantId), function () use ($invoices): void {
            $invoices->generate(Order::query()->findOrFail($this->orderId));
        });
    }
}
