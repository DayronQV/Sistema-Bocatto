<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Comprobante {{ $number }}</title>
<style>
    @page { margin: 0; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1c2a3d; margin: 0; }
    .band { background: #1d324e; color: #fff; padding: 26px 40px; }
    .band h1 { margin: 0; font-size: 22px; }
    .band p { margin: 4px 0 0; font-size: 10px; color: #cfd9e8; }
    .content { padding: 24px 40px; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .meta td { padding: 2px 0; }
    .label { color: #6a7a90; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; }
    h2 { font-size: 12px; margin: 22px 0 8px; color: #1d324e; border-bottom: 1px solid #d5dce8; padding-bottom: 4px; }
    .items th { background: #eef3fb; text-align: left; padding: 7px 8px; font-size: 10px; }
    .items td { padding: 7px 8px; border-bottom: 1px solid #e6ebf3; }
    .right { text-align: right; }
    .totals { width: 45%; margin-left: 55%; margin-top: 12px; }
    .totals td { padding: 4px 8px; }
    .grand td { font-size: 14px; font-weight: bold; border-top: 2px solid #1d324e; padding-top: 8px; }
    .note { margin-top: 30px; padding: 10px 12px; background: #f6f8fc; border: 1px solid #e0e6f0; color: #5b6a80; font-size: 9px; }
</style>
</head>
<body>
<div class="band">
    <table>
        <tr>
            <td>
                <h1>{{ $business->name }}</h1>
                @if ($business->tax_id)<p>RUC: {{ $business->tax_id }}</p>@endif
                @if ($business->address || $business->city)<p>{{ collect([$business->address, $business->city])->filter()->implode(', ') }}</p>@endif
                @if ($business->contact_phone || $business->contact_email)<p>{{ collect([$business->contact_phone, $business->contact_email])->filter()->implode(' · ') }}</p>@endif
            </td>
            <td class="right">
                <h1>Comprobante</h1>
                <p>N.º {{ $number }}</p>
                <p>Pedido #{{ $order->id }}</p>
            </td>
        </tr>
    </table>
</div>
<div class="content">
    <table class="meta">
        <tr>
            <td style="width:50%">
                <div class="label">Cliente</div>
                <strong>{{ $order->billing_name }}</strong><br>
                {{ $order->document_number }}<br>
                {{ $order->billing_email }}
            </td>
            <td style="width:50%">
                <div class="label">Fecha de pago</div>
                {{ ($payment?->created_at ?? $order->created_at)->timezone('America/Guayaquil')->format('d/m/Y H:i') }}
                <div class="label" style="margin-top:8px">Pago</div>
                @if ($payment?->card)Tarjeta terminada en {{ $payment->card->last_four }} — Aprobado @else Aprobado @endif
            </td>
        </tr>
    </table>

    <h2>Entrega a domicilio</h2>
    <table class="meta">
        <tr>
            <td style="width:50%">
                <div class="label">Dirección</div>
                {{ $order->delivery_address }}<br>
                <span style="color:#6a7a90">{{ $order->delivery_reference }}</span>
            </td>
            <td style="width:50%">
                <div class="label">Teléfono</div>
                {{ $order->delivery_phone }}
            </td>
        </tr>
    </table>

    <h2>Detalle</h2>
    <table class="items">
        <thead>
            <tr><th>Producto</th><th class="right">Cant.</th><th class="right">P. unitario</th><th class="right">Subtotal</th></tr>
        </thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->product_name }}</td>
                <td class="right">{{ $item->quantity }}</td>
                <td class="right">${{ number_format((float) $item->unit_price, 2) }}</td>
                <td class="right">${{ number_format((float) $item->unit_price * $item->quantity, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="right">${{ number_format((float) $subtotal, 2) }}</td></tr>
        <tr><td>Envío</td><td class="right">Gratis</td></tr>
        <tr class="grand"><td>Total (USD)</td><td class="right">${{ number_format((float) $order->total, 2) }}</td></tr>
    </table>

    <div class="note">
        Comprobante de pedido de una plataforma de demostración. No es una factura electrónica autorizada por el SRI
        ni tiene validez tributaria. Pago realizado con una tarjeta de prueba.
    </div>
</div>
</body>
</html>
