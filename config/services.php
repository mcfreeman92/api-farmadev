<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        // Solo el ID de cliente: sirve para validar el token que manda el front.
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    // Pasarelas de pago. Las llaves solo viven en el .env del servidor.
    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'secret' => env('PAYPAL_SECRET'),
        // sandbox o live
        'modo' => env('PAYPAL_MODO', 'sandbox'),
        // Id del webhook en PayPal, para validar la firma de cada aviso.
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
    ],

    'openpay' => [
        'merchant_id' => env('OPENPAY_MERCHANT_ID'),
        'llave_privada' => env('OPENPAY_PRIVATE_KEY'),
        'llave_publica' => env('OPENPAY_PUBLIC_KEY'),
        'sandbox' => (bool) env('OPENPAY_SANDBOX', true),
        // Usuario y contraseña que se dan de alta en OpenPay para el webhook.
        'webhook_usuario' => env('OPENPAY_WEBHOOK_USUARIO'),
        'webhook_contrasena' => env('OPENPAY_WEBHOOK_CONTRASENA'),
        // A dónde regresa el cliente después de 3D Secure (página del front).
        'url_retorno' => env('OPENPAY_URL_RETORNO'),
    ],

    // SAP Business One (Service Layer). Opcional: solo corre si hay URL.
    'sap' => [
        'url' => env('SAP_URL'),
        'base_datos' => env('SAP_BASE_DATOS'),
        'usuario' => env('SAP_USUARIO'),
        'contrasena' => env('SAP_CONTRASENA'),
        // Certificado de la CA del servidor si no es de una CA pública. Nunca se apaga la verificación TLS.
        'ca' => env('SAP_CA'),
        'lista_precios' => (int) env('SAP_LISTA_PRECIOS', 1),
        // Cada cuántos minutos se sincroniza (0 = solo a mano con php artisan sap:sincronizar).
        'cada_minutos' => (int) env('SAP_CADA_MINUTOS', 0),
    ],

];
