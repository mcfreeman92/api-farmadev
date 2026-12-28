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
        '<div class="tenue">Precios con IVA al '.e($generado->timezone(config('app.timezone'))->format('d/m/Y')).'</div>'
    )])

    <table style="margin-top: 14px">
        <thead>
            <tr>
                <th>Producto</th>
                <th>SKU</th>
                <th>Laboratorio</th>
                <th class="derecha">Precio</th>
                <th>Oferta</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($productos as $producto)
                <tr>
                    <td>{{ $producto['nombre'] }}</td>
                    <td class="tenue">{{ $producto['sku'] }}</td>
                    <td class="tenue">{{ $producto['laboratorio'] }}</td>
                    <td class="derecha">${{ number_format($producto['precio'], 2) }}</td>
                    <td class="oferta">{{ $producto['oferta'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="centro tenue">No hay productos con precio en esta sucursal.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="pie">{{ $marca['nombre'] }} · {{ count($productos) }} productos</div>
</body>
</html>
