<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Genera el comprobante en PDF de un pedido pagado y lo guarda en el almacenamiento privado del negocio.
 * Es idempotente: un pedido conserva siempre el mismo número y el mismo archivo.
 */
class InvoiceGenerator
{
    /** Número visible del comprobante; se deriva del pedido, así nunca cambia ni se repite. */
    public static function numberFor(Order $order): string
    {
        return 'F-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT);
    }

    public function generate(Order $order): Order
    {
        if ($order->payment_status !== 'paid') {
            throw new LogicException('Solo un pedido pagado tiene comprobante.');
        }

        $disk = Storage::disk('local');
        if ($order->invoice_path !== null && $disk->exists($order->invoice_path)) {
            return $order;
        }

        $tenantId = app(TenantContext::class)->id();
        abort_unless((int) $order->tenant_id === $tenantId, 404);

        $number = self::numberFor($order);
        $path = 'invoices/'.$tenantId.'/'.$number.'.pdf';
        $disk->put($path, $this->render($order, $number));

        $order->forceFill([
            'invoice_number' => $number,
            'invoice_path' => $path,
            'invoice_issued_at' => $order->invoice_issued_at ?? now(),
        ])->save();

        return $order;
    }

    /** Entrega el PDF; si el trabajo en segundo plano aún no lo generó, se genera en este momento. */
    public function download(Order $order): StreamedResponse
    {
        $order = $this->generate($order);

        return Storage::disk('local')->download($order->invoice_path, 'Comprobante-'.$order->invoice_number.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function render(Order $order, string $number): string
    {
        $order->load('items', 'approvedPayment.card');
        $html = view('invoices.order', [
            'order' => $order,
            'number' => $number,
            'business' => Tenant::query()->findOrFail($order->tenant_id),
            'payment' => $order->approvedPayment,
            'subtotal' => $order->total,
        ])->render();

        // Sin recursos remotos: el comprobante solo usa el contenido de este pedido.
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', [resource_path('views/invoices')]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }
}
