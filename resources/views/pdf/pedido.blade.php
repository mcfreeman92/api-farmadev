@php($moneda = fn ($valor) => '$'.number_format((float) $valor, 2))
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Pedido {{ $pedido->folio }}</title>
    @include('pdf.estilos')
</head>
<body>
    @include('pdf.encabezado', ['slot' => new \Illuminate\Support\HtmlString(
        '<h1>Pedido '.e($pedido->folio).'</h1>'.
        '<div class="tenue">'.e($pedido->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i')).'</div>'.
        '<div>Sucursal: '.e($pedido->sucursal->nombre ?? '').'</div>'
    )])

    <h2>Cliente</h2>
    <table>
        <tr>
            <td style="width: 50%">
                <strong>{{ $pedido->user->name ?? '' }}</strong><br>
                <span class="tenue">{{ $pedido->user->email ?? '' }}</span>
            </td>
            <td>
                Entrega: {{ $pedido->tipo_entrega->etiqueta() }}<br>
                Comprobante: {{ $pedido->tipo_comprobante->etiqueta() }}<br>
                Pago: {{ $pedido->estadoPago->nombre ?? '' }}@if ($pedido->forma_pago) ({{ $pedido->forma_pago }})@endif<br>
                Envío: {{ $pedido->estadoEnvio->nombre ?? '' }}
            </td>
        </tr>
        @if ($pedido->direccion_envio)
            @php($d = $pedido->direccion_envio)
            <tr>
                <td colspan="2">
                    <strong>Dirección de envío:</strong>
                    {{ collect([$d['calle'] ?? null, $d['numero_exterior'] ?? null, ! empty($d['numero_interior']) ? 'Int. '.$d['numero_interior'] : null, $d['colonia'] ?? null, $d['codigo_postal'] ?? null, $d['ciudad'] ?? null, $d['estado'] ?? null])->filter()->join(', ') }}
                    @if (! empty($d['referencias']))<br><span class="tenue">{{ $d['referencias'] }}</span>@endif
                </td>
            </tr>
        @endif
        @if ($pedido->datos_facturacion)
            @php($f = $pedido->datos_facturacion)
            <tr>
                <td colspan="2">
                    <strong>Facturar a:</strong> {{ $f['razon_social'] ?? '' }} · RFC {{ $f['rfc'] ?? '' }}
                    @if (! empty($f['uso_cfdi'])) · Uso CFDI {{ $f['uso_cfdi'] }}@endif
                </td>
            </tr>
        @endif
    </table>

    <h2>Productos</h2>
    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="derecha">Cant.</th>
                <th class="derecha">Precio</th>
                <th class="derecha">Descuento</th>
                <th class="derecha">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pedido->lineas as $linea)
                <tr>
                    <td>
                        {{ $linea->nombre }}<br>
                        <span class="tenue">{{ $linea->sku }}@if ($linea->laboratorio) · {{ $linea->laboratorio }}@endif</span>
                        @if ($linea->etiqueta_promocion)<br><span class="oferta">{{ $linea->etiqueta_promocion }}</span>@endif
                    </td>
                    <td class="derecha">{{ $linea->cantidad }}</td>
                    <td class="derecha">{{ $moneda((float) $linea->precio_unitario * (1 + (float) $linea->iva_tasa / 100)) }}</td>
                    <td class="derecha">{{ (float) $linea->descuento > 0 ? '-'.$moneda($linea->descuento) : '' }}</td>
                    <td class="derecha">{{ $moneda($linea->total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totales" style="width: 45%; margin-left: 55%; margin-top: 8px">
        <tr><td>Subtotal</td><td class="derecha">{{ $moneda($pedido->subtotal) }}</td></tr>
        <tr><td>IVA</td><td class="derecha">{{ $moneda($pedido->iva) }}</td></tr>
        @if ((float) $pedido->descuento > 0)
            <tr><td>Ahorro</td><td class="derecha">{{ $moneda($pedido->descuento) }}</td></tr>
        @endif
        <tr class="total"><td>Total</td><td class="derecha">{{ $moneda($pedido->total) }}</td></tr>
    </table>

    @if ($pedido->notas)
        <h2>Notas</h2>
        <p>{{ $pedido->notas }}</p>
    @endif

    <div class="pie">Generado el {{ $generado->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
</body>
</html>
