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
        'telefono' => env('FARMADEV_TELEFONO'),
        'whatsapp' => env('FARMADEV_WHATSAPP'),
        'direccion' => env('FARMADEV_DIRECCION'),
        // Ruta en el disco public o URL completa.
        'logo' => env('FARMADEV_LOGO'),
    ],

    // Módulos de negocio encendidos. Vacío o "todos" = todos.
    'modulos' => env('FARMADEV_MODULOS', 'todos') === 'todos'
        ? null
        : $lista(env('FARMADEV_MODULOS')),

    // Pasarelas de pago ofrecidas en esta instalación (paypal, openpay, transferencia).
    'pasarelas' => $lista(env('FARMADEV_PASARELAS', '')),

    // Datos que ve el cliente para pagar por transferencia.
    'transferencia' => [
        'banco' => env('FARMADEV_TRANSFERENCIA_BANCO'),
        'beneficiario' => env('FARMADEV_TRANSFERENCIA_BENEFICIARIO'),
        'clabe' => env('FARMADEV_TRANSFERENCIA_CLABE'),
    ],

    // URLs del front nuevo a las que vuelve el cliente después de pagar (API v2).
    'api_v2' => [
        'url_pago_terminado' => env('FARMADEV_V2_URL_PAGO_TERMINADO'),
        'url_pago_cancelado' => env('FARMADEV_V2_URL_PAGO_CANCELADO'),
    ],

    'precios' => [
        // true: los precios cargados ya incluyen IVA. false: se suma la tasa de cada producto.
        'incluyen_iva' => (bool) env('FARMADEV_PRECIOS_INCLUYEN_IVA', true),
    ],

    'pedidos' => [
        // Monto mínimo de compra con IVA. 0 = sin mínimo.
        'monto_minimo' => (float) env('FARMADEV_MONTO_MINIMO', 0),
    ],

    'api_legado' => [
        // Forma de algunas respuestas según el front que use esta instalación:
        // "estandar" (La Farmacia Central, Luin, FarmadistOTC) o "dimefa".
        // Cambia el enlace del slider (link codificado o link1) y si
        // "sucursal" del usuario es el nombre o el objeto completo.
        'variante' => env('FARMADEV_API_LEGADO_VARIANTE', 'estandar'),
        // Intentos de inicio de sesión por minuto por correo e IP.
        'intentos_ingreso' => (int) env('FARMADEV_API_LEGADO_INTENTOS', 5),
        // Página del front donde el cliente elige su nueva contraseña. Recibe
        // token y email en la dirección. Vacío: se usa la pantalla del panel.
        'url_restablecer' => env('FARMADEV_URL_RESTABLECER'),
    ],

];
