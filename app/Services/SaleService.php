<?php

namespace App\Services;

/**
 * Alias compatible hacia OrderService para mantener retrocompatibilidad
 * mientras la arquitectura unificada POS + Online usa App\Services\OrderService.
 */
class SaleService extends OrderService
{
}
