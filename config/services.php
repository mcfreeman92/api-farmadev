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

    // Pasarelas de pago. Los valores se cargan en el panel (Pagos), se guardan
    // cifrados y CredencialesDePasarelas los pone aquí al arrancar.
    'paypal' => [
        'client_id' => null,
        'secret' => null,
        // sandbox o live
        'modo' => 'sandbox',
        // Id del webhook en PayPal, para validar la firma de cada aviso.
        'webhook_id' => null,
    ],

    'openpay' => [
        'merchant_id' => null,
        'llave_privada' => null,
        'llave_publica' => null,
        // sandbox o live
        'modo' => 'sandbox',
        // Usuario y contraseña que se dan de alta en OpenPay para el webhook.
        'webhook_usuario' => null,
        'webhook_contrasena' => null,
        // A dónde regresa el cliente después de 3D Secure (página del front).
        'url_retorno' => null,
    ],

    // SAP Business One (Service Layer). Opcional: se llena en Integraciones > SAP
    // del panel y se guarda cifrado en la base, no en el .env.
    'sap' => [
        'url' => null,
        'base_datos' => null,
        'usuario' => null,
        'contrasena' => null,
        // Certificado (PEM) de la CA del servidor si no es de una CA pública. Nunca se apaga la verificación TLS.
        'ca' => null,
        'cada_minutos' => 0,
    ],

];
