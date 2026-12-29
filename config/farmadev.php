<?php

/*
|--------------------------------------------------------------------------
| Configuración de esta instalación
|--------------------------------------------------------------------------
|
| Cada cliente tiene su propia instalación. Estos valores salen del .env y
| la pantalla de Configuraciones del panel puede sobrescribir los que se
| marcan como editables (ver App\Modules\Sistema\Configuracion\Ajustes).
| Las credenciales nunca se guardan aquí: solo en variables de entorno.
|
*/

// Convierte "a, b,c" del .env en ['a', 'b', 'c'].
$lista = static fn (mixed $valor): array => array_values(array_filter(
    array_map('trim', explode(',', is_string($valor) ? $valor : '')),
));

return [

    'marca' => [
        'nombre' => env('FARMADEV_MARCA', env('APP_NAME', 'Farmadev')),
        'correo_contacto' => env('FARMADEV_CORREO_CONTACTO'),
    ],

    // Módulos de negocio encendidos. Vacío o "todos" = todos.
    'modulos' => env('FARMADEV_MODULOS', 'todos') === 'todos'
        ? null
        : $lista(env('FARMADEV_MODULOS')),

    // Pasarelas de pago ofrecidas en esta instalación (paypal, openpay, transferencia).
    'pasarelas' => $lista(env('FARMADEV_PASARELAS', '')),

    'precios' => [
        // true: los precios cargados ya incluyen IVA. false: se suma la tasa de cada producto.
        'incluyen_iva' => (bool) env('FARMADEV_PRECIOS_INCLUYEN_IVA', true),
    ],

];
