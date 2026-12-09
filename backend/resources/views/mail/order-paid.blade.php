<x-mail::message>
# ¡Pago aprobado!

Hola {{ $order->billing_name }}, recibimos el pago de tu pedido **#{{ $order->id }}** en **{{ $business->name }}**.
Ya lo estamos preparando.

<x-mail::table>
| Producto | Cant. | Subtotal |
| :-- | :-: | --: |
@foreach ($lines as $line)
| {{ $line['name'] }} | {{ $line['quantity'] }} | ${{ $line['subtotal'] }} |
@endforeach
| **Total** | | **${{ $order->total }}** |
</x-mail::table>

**Entrega:** {{ $order->delivery_address }}

Adjuntamos tu factura N.º {{ $invoiceNumber }} en PDF. También puedes descargarla desde tu cuenta, en la sección de pedidos.

<x-mail::button :url="$url">
Ver mi pedido
</x-mail::button>

Gracias por tu compra,<br>
{{ $business->name }}
</x-mail::message>
