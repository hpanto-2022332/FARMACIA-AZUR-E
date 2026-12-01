<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Configuración de Facturación Electrónica en Línea (FEL - SAT Guatemala)
    |--------------------------------------------------------------------------
    | Usa "fake" en desarrollo local o pruebas sin certificador contratado.
    | Cuando la farmacia contrate un certificador (infile, digifact, etc.),
    | solo se cambia FEL_PROVIDER y sus credenciales en el archivo .env / Railway.
    */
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
