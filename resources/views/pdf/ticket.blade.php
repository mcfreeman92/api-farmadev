@php($moneda = fn ($valor) => '$'.number_format((float) $valor, 2))
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $pedido->folio }}</title>
    <style>
        @page { margin: 8px 10px; }
        body { font-family: 'DejaVu Sans Mono', monospace; font-size: 8px; color: #000; }
        .centro { text-align: center; }
        .derecha { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        hr { border: 0; border-top: 1px dashed #000; margin: 4px 0; }
        .grande { font-size: 10px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="centro">
        <div class="grande">{{ $marca['nombre'] }}</div>
        <div>{{ $pedido->sucursal->nombre ?? '' }}</div>
        @if ($pedido->sucursal?->direccion)<div>{{ $pedido->sucursal->direccion }}</div>@endif
        @if ($pedido->sucursal?->telefono)<div>Tel. {{ $pedido->sucursal->telefono }}</div>@endif
    </div>
    <hr>
    <div>Pedido: {{ $pedido->folio }}</div>
    <div>Fecha: {{ $pedido->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
    <div>Cliente: {{ $pedido->user->name ?? '' }}</div>
    @if ($pedido->vendedor)<div>Atendió: {{ $pedido->vendedor->name }}</div>@endif
    <hr>
    <table>
        @foreach ($pedido->lineas as $linea)
            <tr><td colspan="2">{{ $linea->nombre }}</td></tr>
            <tr>
                <td>{{ $linea->cantidad }} x {{ $moneda((float) $linea->precio_unitario * (1 + (float) $linea->iva_tasa / 100)) }}</td>
                <td class="derecha">{{ $moneda($linea->total) }}</td>
            </tr>
            @if ((float) $linea->descuento > 0)
                <tr><td>  {{ $linea->etiqueta_promocion }}</td><td class="derecha">-{{ $moneda($linea->descuento) }}</td></tr>
            @endif
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Subtotal</td><td class="derecha">{{ $moneda($pedido->subtotal) }}</td></tr>
        <tr><td>IVA</td><td class="derecha">{{ $moneda($pedido->iva) }}</td></tr>
        <tr class="grande"><td>TOTAL</td><td class="derecha">{{ $moneda($pedido->total) }}</td></tr>
        @if ((float) $pedido->descuento > 0)
            <tr><td>Ahorraste</td><td class="derecha">{{ $moneda($pedido->descuento) }}</td></tr>
        @endif
    </table>
    <hr>
    <div>Pago: {{ $pedido->estadoPago->nombre ?? '' }}@if ($pedido->forma_pago) ({{ $pedido->forma_pago }})@endif</div>
    <div>Entrega: {{ $pedido->tipo_entrega->etiqueta() }}</div>
    <div class="centro" style="margin-top: 6px">Gracias por tu compra</div>
</body>
</html>
