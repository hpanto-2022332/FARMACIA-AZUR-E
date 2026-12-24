<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockAlerts
{
    /** @var array<string|int, Collection<int, object{product_id:int, branch_id:int, stock_base:int, threshold_base:int}>> */
    private static array $requestCache = [];

    public static function flushCache(): void
    {
        self::$requestCache = [];
    }

    /**
     * Productos cuya existencia vigente (lotes no vencidos) por sucursal es menor o igual
     * al umbral de alerta parametrizado (products.min_stock_alert en unidades base).
     *
     * @return Collection<int, object{product_id:int, branch_id:int, stock_base:int, threshold_base:int}>
     */
    public static function lowStockRows(?int $branchId = null): Collection
    {
        $cacheKey = $branchId ?? 'all';

        if (isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        return self::$requestCache[$cacheKey] = DB::table('inventory_batches')
            ->join('products', 'products.id', '=', 'inventory_batches.product_id')
            ->where('products.is_active', true)
            ->where('products.min_stock_alert', '>', 0)
            ->where('inventory_batches.expiration_date', '>=', now()->toDateString())
            ->when($branchId !== null, fn ($q) => $q->where('inventory_batches.branch_id', $branchId))
            ->groupBy('inventory_batches.product_id', 'inventory_batches.branch_id', 'products.min_stock_alert')
            ->havingRaw('SUM(inventory_batches.quantity) <= products.min_stock_alert')
            ->selectRaw(
                'inventory_batches.product_id as product_id, inventory_batches.branch_id as branch_id, '
                . 'SUM(inventory_batches.quantity) as stock_base, products.min_stock_alert as threshold_base'
            )
            ->get();
    }
}
