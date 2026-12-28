<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    @include('pdf.estilos')
</head>
<body>
    @include('pdf.encabezado', ['slot' => new \Illuminate\Support\HtmlString(
        '<h1>'.e($titulo).'</h1><div>'.e($sucursal->nombre).'</div>'.
        '<div class="tenue">Vigentes al '.e($generado->timezone(config('app.timezone'))->format('d/m/Y')).'</div>'
    )])

    <table style="margin-top: 14px">
        <thead>
            <tr>
                <th>Producto</th>
                <th>Oferta</th>
                <th class="derecha">Precio</th>
                <th class="derecha">Con oferta</th>
                <th>Hasta</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($ofertas as $oferta)
                <tr>
                    <td>{{ $oferta['nombre'] }}<br><span class="tenue">{{ $oferta['sku'] }}@if ($oferta['laboratorio']) · {{ $oferta['laboratorio'] }}@endif</span></td>
                    <td class="oferta">{{ $oferta['oferta'] }}</td>
                    <td class="derecha">${{ number_format($oferta['precio'], 2) }}</td>
                    <td class="derecha"><strong>${{ number_format($oferta['con_oferta'], 2) }}</strong></td>
                    <td>{{ $oferta['hasta']->format('d/m/Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="centro tenue">No hay ofertas vigentes en esta sucursal.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="pie">{{ $marca['nombre'] }} · {{ count($ofertas) }} ofertas · Precios con IVA, por pieza al comprar la cantidad de la oferta</div>
</body>
</html>
