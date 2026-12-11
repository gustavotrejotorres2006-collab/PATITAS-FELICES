<?php

return [
    'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
    'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
    'modo' => env('MERCADOPAGO_MODO', 'prueba'),
    'minutos_retencion' => (int) env('MERCADOPAGO_MINUTOS_RETENCION', 30),
];
