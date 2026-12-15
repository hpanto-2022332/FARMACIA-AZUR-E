<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Módulos de Expansión Futura (Feature Flags)
    |--------------------------------------------------------------------------
    | Mantener en false mientras la farmacia opere solo con control interno
    | de sucursales, inventario, caja y cierres contables.
    */
    'transfers_enabled' => (bool) env('TRANSFERS_ENABLED', false),
    'online_store_enabled' => (bool) env('ONLINE_STORE_ENABLED', false),
];
