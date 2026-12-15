<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Configuración de Facturación Electrónica en Línea (FEL - SAT Guatemala)
    |--------------------------------------------------------------------------
    | Por defecto "enabled" es false para operar solo como registro interno de
    | ventas mientras la farmacia factura manualmente. Al contratar certificador
    | solo activa FEL_ENABLED=true y configura FEL_PROVIDER y credenciales.
    */
    'enabled' => (bool) env('FEL_ENABLED', false),

    'provider' => env('FEL_PROVIDER', 'fake'),

    // Tipo de DTE predeterminado: 'FACT' (Régimen General con IVA 12%) o 'FPEQ' (Pequeño Contribuyente).
    'dte_type' => env('FEL_DTE_TYPE', 'FACT'),

    // Monto límite legal en quetzales para emitir factura como Consumidor Final (CF).
    'cf_max_amount' => (float) env('FEL_CF_MAX_AMOUNT', 2500.00),

    'issuer' => [
        'nit' => env('FEL_ISSUER_NIT', '12345678-9'),
        'name' => env('FEL_ISSUER_NAME', 'FARMACIA AZUR-E, S.A.'),
    ],

    'certifier' => [
        'name' => env('FEL_CERTIFIER_NAME', 'Certificador Sandbox FEL (Modo Pruebas)'),
        'nit' => env('FEL_CERTIFIER_NIT', '00000000-K'),
    ],
];
