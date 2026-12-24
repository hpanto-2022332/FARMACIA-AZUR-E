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
     * Productos activos por sucursal cuya existencia vigente (incluyendo 0 o lotes vencidos)
     * es menor o igual al umbral de alerta parametrizado (products.min_stock_alert).
     *
     * @return Collection<int, object{product_id:int, branch_id:int, stock_base:int, threshold_base:int}>
     */
    public static function lowStockRows(?int $branchId = null): Collection
    {
        $cacheKey = $branchId ?? 'all';

        if (isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        $today = now()->toDateString();

        return self::$requestCache[$cacheKey] = DB::table('branch_products')
            ->join('products', 'products.id', '=', 'branch_products.product_id')
            ->leftJoin('inventory_batches', function ($join) use ($today): void {
                $join->on('inventory_batches.product_id', '=', 'branch_products.product_id')
                    ->on('inventory_batches.branch_id', '=', 'branch_products.branch_id')
                    ->where('inventory_batches.expiration_date', '>=', $today);
            })
            ->where('products.is_active', true)
            ->where('branch_products.is_available', true)
            ->where('products.min_stock_alert', '>', 0)
            ->when($branchId !== null, fn ($q) => $q->where('branch_products.branch_id', $branchId))
            ->groupBy('branch_products.product_id', 'branch_products.branch_id', 'products.min_stock_alert')
            ->havingRaw('COALESCE(SUM(inventory_batches.quantity), 0) <= products.min_stock_alert')
            ->selectRaw(
                'branch_products.product_id as product_id, branch_products.branch_id as branch_id, '
                . 'COALESCE(SUM(inventory_batches.quantity), 0) as stock_base, products.min_stock_alert as threshold_base'
            )
            ->get();
    }
}
