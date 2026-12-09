<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\Tenant;
use App\Services\CartSummary;
use App\Services\InvoiceGenerator;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Avisa al cliente de que su pago fue aprobado; se envía desde un trabajo que ya fijó el negocio. */
class OrderPaidMail extends Mailable
{
    public function __construct(public readonly Order $order, public readonly Tenant $business) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->business->name),
            subject: 'Pago aprobado · Pedido #'.$this->order->id.' · '.$this->business->name,
        );
    }

    /** Adjunta la factura en PDF; el trabajo que envía el correo se asegura de que ya exista. */
    public function attachments(): array
    {
        return [
            Attachment::fromStorageDisk('local', $this->order->invoice_path)
                ->as('Factura-'.InvoiceGenerator::numberFor($this->order).'.pdf')
                ->withMime('application/pdf'),
        ];
    }

    public function content(): Content
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return new Content(markdown: 'mail.order-paid', with: [
            'order' => $this->order,
            'business' => $this->business,
            'invoiceNumber' => InvoiceGenerator::numberFor($this->order),
            'lines' => $this->order->items->map(fn ($item): array => [
                'name' => str_replace('|', '/', $item->product_name),
                'quantity' => $item->quantity,
                'subtotal' => CartSummary::money(CartSummary::cents($item->unit_price) * $item->quantity),
            ]),
            'url' => $scheme.'://'.$this->business->slug.'.'.config('tenancy.base_domain'),
        ]);
    }
}
