<?php

// Servicios externos. Todos son opcionales: sin credenciales, el sistema funciona en modo de prueba.
return [
    // Canales de aviso al cliente, separados por coma: log, mail, whatsapp
    'notifications' => [
        'channels' => array_values(array_filter(array_map('trim', explode(',', (string) env('NOTIFY_CHANNELS', 'log'))))),
    ],

    // Correo real por API: https://developers.brevo.com. Se activa con MAIL_MAILER=brevo
    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    // Correo real desde una cuenta de Gmail, con el script docs/correo-gmail.gs. Se activa con MAIL_MAILER=google
    'google_mail' => [
        'url' => env('GOOGLE_MAIL_URL'),
        'token' => env('GOOGLE_MAIL_TOKEN'),
    ],

    // Tope de correos reales en 24 horas. Gmail permite 100 y Brevo gratuito 300.
    'mail_limits' => [
        'daily' => (int) env('MAIL_LIMITE_DIARIO', 90),
        'per_recipient' => (int) env('MAIL_LIMITE_POR_CORREO', 20),
    ],

    // WhatsApp Cloud API (Meta). La plantilla debe estar aprobada y llevar 3 variables: nombre, pedido, estado.
    'whatsapp' => [
        'url' => env('WHATSAPP_URL', 'https://graph.facebook.com/v26.0'),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'template' => env('WHATSAPP_TEMPLATE', 'estado_pedido'),
        'language' => env('WHATSAPP_LANGUAGE', 'es'),
    ],

    // Boton de pago por redireccion: https://docs.payphone.app/boton-de-pago-por-redireccion
    'payphone' => [
        'url' => env('PAYPHONE_URL', 'https://pay.payphonetodoesposible.com'),
        'token' => env('PAYPHONE_TOKEN'),
        'store_id' => env('PAYPHONE_STORE_ID'),
    ],

    // Facturacion electronica, ficha tecnica offline 2.32 del SRI
    'sri' => [
        // demo: firma con un certificado propio y no envia nada. pruebas / produccion: envia al SRI.
        'mode' => env('SRI_MODE', 'demo'),
        'ruc' => env('SRI_RUC', '9999999999001'),
        'legal_name' => env('SRI_RAZON_SOCIAL', 'EMPRESA DE DEMOSTRACION'),
        'trade_name' => env('SRI_NOMBRE_COMERCIAL', 'Comanda'),
        'address' => env('SRI_DIR_MATRIZ', 'Quito'),
        'keeps_accounting' => (bool) env('SRI_OBLIGADO_CONTABILIDAD', false),
        'rimpe' => env('SRI_RIMPE'), // texto exacto de la leyenda RIMPE, si aplica
        'certificate' => env('SRI_CERTIFICADO'), // ruta al archivo .p12
        'certificate_password' => env('SRI_CERTIFICADO_CLAVE'),
        // Por encima de este monto la factura exige los datos del comprador
        'final_consumer_limit_cents' => (int) env('SRI_LIMITE_CONSUMIDOR_FINAL', 5000),
        'hosts' => ['pruebas' => 'https://celcer.sri.gob.ec', 'produccion' => 'https://cel.sri.gob.ec'],
        'authorization_wait_seconds' => (int) env('SRI_ESPERA_AUTORIZACION', 3),
    ],
];
