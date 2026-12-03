<?php

// Reglas del negocio configurables. env() solo se usa dentro de config/: con config:cache, fuera de aqui devuelve null.
return [
    'timezone' => env('BUSINESS_TIMEZONE', 'America/Guayaquil'),
    'tax_rate' => (int) env('TAX_RATE', 15), // IVA en %
    'payment_window_minutes' => (int) env('PAYMENT_WINDOW_MINUTES', 15), // plazo para pagar en linea
    'max_active_deliveries' => (int) env('MAX_ACTIVE_DELIVERIES', 3),
    'payment_webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),

    // El menu se sirve de cache; pasado "fresh" se recalcula sin hacer esperar al cliente
    'catalog_fresh_seconds' => 300,
    'catalog_stale_seconds' => 3600,

    // IP del balanceador, o * si el hosting garantiza que todo el trafico pasa por su proxy
    'trusted_proxies' => env('TRUSTED_PROXIES', []),
    // Muestra /docs/api fuera del entorno local
    'public_docs' => (bool) env('PUBLIC_DOCS', false),
];
