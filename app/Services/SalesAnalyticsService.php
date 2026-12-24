<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Laboratory;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesAnalyticsService
{
    /**
     * @return array<int, string>
     */
    protected static function shortMonths(): array
    {
        return [
            1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr',
            5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago',
            9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
        ];
    }

    /**
     * Resuelve el rango de fechas y su período comparativo inmediato anterior.
     *
     * @return array{start: Carbon, end: Carbon, prev_start: Carbon, prev_end: Carbon, label: string, prev_label: string}
     */
    public function resolvePeriod(string $periodType, ?string $referenceDate = null): array
    {
        $ref = $referenceDate ? Carbon::parse($referenceDate) : now();
        $months = self::shortMonths();
        $fullMonths = AccountingClosingService::monthNames();

        if ($periodType === 'mensual') {
            $start = $ref->copy()->startOfMonth()->startOfDay();
            $end = $ref->copy()->endOfMonth()->endOfDay();
            $prevStart = $ref->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay();
            $prevEnd = $prevStart->copy()->endOfMonth()->endOfDay();

            return [
                'start' => $start,
                'end' => $end,
                'prev_start' => $prevStart,
                'prev_end' => $prevEnd,
                'label' => ($fullMonths[$start->month] ?? $start->format('M')) . ' ' . $start->year,
                'prev_label' => ($fullMonths[$prevStart->month] ?? $prevStart->format('M')) . ' ' . $prevStart->year,
            ];
        }

        if ($periodType === 'ultimos_30') {
            $end = $ref->copy()->endOfDay();
            $start = $ref->copy()->subDays(29)->startOfDay();
            $prevEnd = $start->copy()->subDay()->endOfDay();
            $prevStart = $prevEnd->copy()->subDays(29)->startOfDay();

            return [
                'start' => $start,
                'end' => $end,
                'prev_start' => $prevStart,
                'prev_end' => $prevEnd,
                'label' => $start->format('d') . ' ' . $months[$start->month] . ' – ' . $end->format('d') . ' ' . $months[$end->month] . ' ' . $end->year,
                'prev_label' => $prevStart->format('d') . ' ' . $months[$prevStart->month] . ' – ' . $prevEnd->format('d') . ' ' . $months[$prevEnd->month],
            ];
        }

        // Default: semanal (Lunes a Domingo)
        $start = $ref->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $end = $start->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();
        $prevStart = $start->copy()->subWeek()->startOfDay();
        $prevEnd = $end->copy()->subWeek()->endOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'prev_start' => $prevStart,
            'prev_end' => $prevEnd,
            'label' => 'Semana ' . $start->format('d') . ' ' . $months[$start->month] . ' – ' . $end->format('d') . ' ' . $months[$end->month] . ' ' . $end->year,
            'prev_label' => $prevStart->format('d') . ' ' . $months[$prevStart->month] . ' – ' . $prevEnd->format('d') . ' ' . $months[$prevEnd->month],
        ];
    }

    /**
     * KPIs ejecutivos con comparación frente al período anterior y margen bruto estimado.
     *
     * @return array<string, int|float|bool>
     */
    public function buildOverview(
        Carbon $start,
        Carbon $end,
        Carbon $prevStart,
        Carbon $prevEnd,
        ?int $branchId = null
    ): array {
        $current = Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total_sales, COALESCE(SUM(discount_amount), 0) as discounts_total')
            ->first();

        $previous = Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->selectRaw('COALESCE(SUM(total), 0) as total_sales')
            ->first();

        $totalSales = round((float) ($current->total_sales ?? 0), 2);
        $prevTotalSales = round((float) ($previous->total_sales ?? 0), 2);
        $ordersCount = (int) ($current->orders_count ?? 0);
        $discountsTotal = round((float) ($current->discounts_total ?? 0), 2);
        $avgTicket = $ordersCount > 0 ? round($totalSales / $ordersCount, 2) : 0.0;

        $growthPct = $prevTotalSales > 0
            ? round((($totalSales - $prevTotalSales) / $prevTotalSales) * 100, 1)
            : ($totalSales > 0 ? 100.0 : 0.0);

        $itemStats = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('inventory_batches', 'inventory_batches.id', '=', 'order_items.inventory_batch_id')
            ->where('orders.order_status', 'completado')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->selectRaw(
                'COALESCE(SUM(order_items.units_deducted), 0) as units_sold, '
                . 'COALESCE(SUM(order_items.units_deducted * COALESCE(inventory_batches.cost_price, 0)), 0) as est_cost, '
                . 'SUM(CASE WHEN COALESCE(inventory_batches.cost_price, 0) = 0 THEN 1 ELSE 0 END) as missing_cost_lines'
            )
            ->first();

        $unitsSold = (int) ($itemStats->units_sold ?? 0);
        $estCost = round((float) ($itemStats->est_cost ?? 0), 2);
        $estProfit = round($totalSales - $estCost, 2);
        $marginPct = $totalSales > 0 ? round(($estProfit / $totalSales) * 100, 1) : 0.0;

        return [
            'total_sales' => $totalSales,
            'prev_total_sales' => $prevTotalSales,
            'growth_pct' => $growthPct,
            'orders_count' => $ordersCount,
            'average_ticket' => $avgTicket,
            'units_sold' => $unitsSold,
            'discounts_total' => $discountsTotal,
            'estimated_cost' => $estCost,
            'estimated_profit' => $estProfit,
            'margin_pct' => $marginPct,
            'has_missing_costs' => ((int) ($itemStats->missing_cost_lines ?? 0)) > 0,
        ];
    }

    /**
     * Serie diaria para gráfica de línea (incluye días en Q0.00).
     *
     * @return array{labels: array<int, string>, totals: array<int, float>, counts: array<int, int>}
     */
    public function dailySalesSeries(Carbon $start, Carbon $end, ?int $branchId = null): array
    {
        $rows = DB::table('orders')
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('DATE(created_at) as sale_date, COALESCE(SUM(total), 0) as total_sum, COUNT(*) as qty')
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->keyBy('sale_date');

        $months = self::shortMonths();
        $labels = [];
        $totals = [];
        $counts = [];

        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();

        while ($cursor->lte($last)) {
            $key = $cursor->toDateString();
            $record = $rows->get($key);

            $labels[] = $cursor->format('d') . ' ' . ($months[$cursor->month] ?? '');
            $totals[] = round((float) ($record->total_sum ?? 0), 2);
            $counts[] = (int) ($record->qty ?? 0);
            $cursor->addDay();
        }

        return [
            'labels' => $labels,
            'totals' => $totals,
            'counts' => $counts,
        ];
    }

    /**
     * Comparativa de ventas entre sucursales activas.
     *
     * @return array{labels: array<int, string>, totals: array<int, float>, counts: array<int, int>}
     */
    public function salesByBranch(Carbon $start, Carbon $end): array
    {
        $branches = Branch::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']);

        $rows = DB::table('orders')
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('branch_id')
            ->selectRaw('branch_id, COALESCE(SUM(total), 0) as total_sum, COUNT(*) as qty')
            ->get()
            ->keyBy('branch_id');

        $labels = [];
        $totals = [];
        $counts = [];

        foreach ($branches as $branch) {
            $r = $rows->get($branch->id);
            $labels[] = str_replace('Sucursal ', '', $branch->name);
            $totals[] = round((float) ($r->total_sum ?? 0), 2);
            $counts[] = (int) ($r->qty ?? 0);
        }

        return [
            'labels' => $labels,
            'totals' => $totals,
            'counts' => $counts,
        ];
    }

    /**
     * Distribución neta por método de pago en el período.
     *
     * @return array{labels: array<int, string>, totals: array<int, float>}
     */
    public function salesByPaymentMethod(Carbon $start, Carbon $end, ?int $branchId = null): array
    {
        $paymentTotals = OrderPayment::query()
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as total_amount')
            ->whereHas('order', function ($q) use ($branchId, $start, $end): void {
                $q->when($branchId !== null, fn ($sub) => $sub->where('branch_id', $branchId))
                    ->whereBetween('created_at', [$start, $end])
                    ->where('order_status', 'completado');
            })
            ->groupBy('payment_method')
            ->pluck('total_amount', 'payment_method');

        $changeGiven = (float) Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$start, $end])
            ->sum('change_given');

        $cashNet = max(0, round((float) ($paymentTotals['efectivo'] ?? 0) - $changeGiven, 2));
        $card = round((float) ($paymentTotals['tarjeta_pos'] ?? 0), 2);
        $transfer = round((float) ($paymentTotals['transferencia'] ?? 0), 2);

        return [
            'labels' => ['Efectivo', 'Tarjeta POS', 'Transferencia'],
            'totals' => [$cashNet, $card, $transfer],
        ];
    }

    /**
     * Ranking de medicamentos más vendidos (por ingresos y unidades).
     *
     * @return Collection<int, array<string, int|float|string|null>>
     */
    public function topSellingProducts(Carbon $start, Carbon $end, ?int $branchId = null, int $limit = 10): Collection
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('inventory_batches', 'inventory_batches.id', '=', 'order_items.inventory_batch_id')
            ->where('orders.order_status', 'completado')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->groupBy('order_items.product_id')
            ->selectRaw(
                'order_items.product_id as product_id, '
                . 'SUM(order_items.units_deducted) as units_sold, '
                . 'SUM(order_items.subtotal) as revenue, '
                . 'SUM(order_items.units_deducted * COALESCE(inventory_batches.cost_price, 0)) as est_cost'
            )
            ->orderByDesc('revenue')
            ->orderByDesc('units_sold')
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $productIds = $rows->pluck('product_id')->all();
        $products = Product::query()
            ->with(['laboratory', 'branchProducts'])
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $stockByProduct = $this->currentStockByProduct($productIds, $branchId);

        return $rows->map(function (object $row) use ($products, $stockByProduct, $branchId): array {
            $product = $products->get($row->product_id);
            $revenue = round((float) $row->revenue, 2);
            $estCost = round((float) $row->est_cost, 2);

            return [
                'product_id' => (int) $row->product_id,
                'sku' => (string) ($product?->sku ?? '-'),
                'name' => (string) ($product?->name ?? "Producto #{$row->product_id}"),
                'laboratory_name' => (string) ($product?->laboratory?->name ?? 'Sin asignar'),
                'shelf_location' => $branchId ? ($product?->shelfLocationForBranch($branchId) ?: '-') : ($product?->shelf_location ?: '-'),
                'units_sold' => (int) $row->units_sold,
                'revenue' => $revenue,
                'estimated_profit' => round($revenue - $estCost, 2),
                'current_stock' => (int) ($stockByProduct[$row->product_id]['qty'] ?? 0),
            ];
        })->values();
    }

    /**
     * Medicamentos CON EXISTENCIA que menos rotaron o no tuvieron ventas en el período
     * (ordenados por menor venta y mayor capital inmovilizado al costo).
     *
     * @return Collection<int, array<string, int|float|string>>
     */
    public function leastSellingProducts(Carbon $start, Carbon $end, ?int $branchId = null, int $limit = 10): Collection
    {
        $today = now()->toDateString();

        $stockRows = DB::table('inventory_batches')
            ->join('products', 'products.id', '=', 'inventory_batches.product_id')
            ->where('products.is_active', true)
            ->where('inventory_batches.quantity', '>', 0)
            ->where('inventory_batches.expiration_date', '>=', $today)
            ->when($branchId !== null, fn ($q) => $q->where('inventory_batches.branch_id', $branchId))
            ->groupBy('inventory_batches.product_id')
            ->selectRaw(
                'inventory_batches.product_id as product_id, '
                . 'SUM(inventory_batches.quantity) as current_stock, '
                . 'SUM(inventory_batches.quantity * COALESCE(inventory_batches.cost_price, 0)) as stock_cost_value'
            )
            ->get();

        if ($stockRows->isEmpty()) {
            return collect();
        }

        $salesByProduct = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.order_status', 'completado')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.units_deducted) as units_sold, SUM(order_items.subtotal) as revenue')
            ->get()
            ->keyBy('product_id');

        $ranked = $stockRows
            ->map(function (object $stock) use ($salesByProduct): array {
                $sale = $salesByProduct->get($stock->product_id);

                return [
                    'product_id' => (int) $stock->product_id,
                    'current_stock' => (int) $stock->current_stock,
                    'stock_cost_value' => round((float) $stock->stock_cost_value, 2),
                    'units_sold' => (int) ($sale->units_sold ?? 0),
                    'revenue' => round((float) ($sale->revenue ?? 0), 2),
                ];
            })
            ->sort(function (array $a, array $b): int {
                if ($a['units_sold'] !== $b['units_sold']) {
                    return $a['units_sold'] <=> $b['units_sold'];
                }
                if ($a['stock_cost_value'] !== $b['stock_cost_value']) {
                    return $b['stock_cost_value'] <=> $a['stock_cost_value'];
                }

                return $b['current_stock'] <=> $a['current_stock'];
            })
            ->take($limit)
            ->values();

        $products = Product::query()
            ->with(['laboratory', 'branchProducts'])
            ->whereIn('id', $ranked->pluck('product_id')->all())
            ->get()
            ->keyBy('id');

        return $ranked->map(function (array $row) use ($products, $branchId): array {
            $product = $products->get($row['product_id']);

            return [
                'product_id' => $row['product_id'],
                'sku' => (string) ($product?->sku ?? '-'),
                'name' => (string) ($product?->name ?? "Producto #{$row['product_id']}"),
                'laboratory_name' => (string) ($product?->laboratory?->name ?? 'Sin asignar'),
                'shelf_location' => $branchId ? ($product?->shelfLocationForBranch($branchId) ?: '-') : ($product?->shelf_location ?: '-'),
                'current_stock' => $row['current_stock'],
                'stock_cost_value' => $row['stock_cost_value'],
                'units_sold' => $row['units_sold'],
                'revenue' => $row['revenue'],
            ];
        });
    }

    /**
     * Casas farmacéuticas líderes por ventas del período.
     *
     * @return Collection<int, array{laboratory_id: int|null, name: string, units_sold: int, revenue: float}>
     */
    public function topLaboratories(Carbon $start, Carbon $end, ?int $branchId = null, int $limit = 8): Collection
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.order_status', 'completado')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->groupBy('products.laboratory_id')
            ->selectRaw('products.laboratory_id as laboratory_id, SUM(order_items.units_deducted) as units_sold, SUM(order_items.subtotal) as revenue')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();

        $labIds = $rows->pluck('laboratory_id')->filter()->all();
        $labs = Laboratory::query()->whereIn('id', $labIds)->pluck('name', 'id');

        return $rows->map(fn (object $row): array => [
            'laboratory_id' => $row->laboratory_id ? (int) $row->laboratory_id : null,
            'name' => $row->laboratory_id ? (string) ($labs[$row->laboratory_id] ?? 'Sin asignar') : 'Sin casa farmacéutica',
            'units_sold' => (int) $row->units_sold,
            'revenue' => round((float) $row->revenue, 2),
        ])->values();
    }

    /**
     * Desempeño de ventas por empleada / cajero en el período.
     *
     * @return Collection<int, array{user_id: int|null, name: string, orders_count: int, total_sales: float, average_ticket: float}>
     */
    public function salesByCashier(Carbon $start, Carbon $end, ?int $branchId = null): Collection
    {
        $rows = DB::table('orders')
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('cashier_id')
            ->selectRaw('cashier_id, COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total_sales')
            ->orderByDesc('total_sales')
            ->get();

        $userIds = $rows->pluck('cashier_id')->filter()->all();
        $users = User::query()->whereIn('id', $userIds)->pluck('name', 'id');

        return $rows->map(function (object $row) use ($users): array {
            $count = (int) $row->orders_count;
            $total = round((float) $row->total_sales, 2);

            return [
                'user_id' => $row->cashier_id ? (int) $row->cashier_id : null,
                'name' => $row->cashier_id ? (string) ($users[$row->cashier_id] ?? "Usuario #{$row->cashier_id}") : 'Sin usuario',
                'orders_count' => $count,
                'total_sales' => $total,
                'average_ticket' => $count > 0 ? round($total / $count, 2) : 0.0,
            ];
        })->values();
    }

    /**
     * @param  array<int, int|string>  $productIds
     * @return array<int, array{qty: int}>
     */
    protected function currentStockByProduct(array $productIds, ?int $branchId): array
    {
        if (empty($productIds)) {
            return [];
        }

        $rows = DB::table('inventory_batches')
            ->whereIn('product_id', $productIds)
            ->where('quantity', '>', 0)
            ->where('expiration_date', '>=', now()->toDateString())
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as qty')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r->product_id] = ['qty' => (int) $r->qty];
        }

        return $map;
    }

    /**
     * Sugerencia automática de compra (Reorden inteligente) según ventas recientes
     * y días de cobertura configurados.
     *
     * @return Collection<int, array<string, int|float|string|null>>
     */
    public function reorderSuggestions(?int $branchId = null, int $coverageDays = 14, int $lookbackDays = 30, int $limit = 15): Collection
    {
        $coverageDays = max(1, $coverageDays);
        $lookbackDays = max(1, $lookbackDays);
        $today = now()->toDateString();
        $from = now()->subDays($lookbackDays - 1)->startOfDay();
        $to = now()->endOfDay();

        $soldRows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.order_status', 'completado')
            ->whereBetween('orders.created_at', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.units_deducted) as sold_qty')
            ->get()
            ->keyBy('product_id');

        $stockRows = DB::table('inventory_batches')
            ->where('quantity', '>', 0)
            ->where('expiration_date', '>=', $today)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as qty, SUM(quantity * COALESCE(cost_price, 0)) as cost_sum')
            ->get()
            ->keyBy('product_id');

        $candidates = Product::query()
            ->with(['laboratory', 'presentations'])
            ->where('is_active', true)
            ->where(function ($q) use ($soldRows, $branchId): void {
                $soldIds = $soldRows->keys()->all();
                if (! empty($soldIds)) {
                    $q->whereIn('id', $soldIds)->orWhere('min_stock_alert', '>', 0);
                } else {
                    $q->where('min_stock_alert', '>', 0);
                }

                if ($branchId !== null) {
                    $q->where(function ($sub) use ($branchId): void {
                        $sub->whereHas('branchProducts', fn ($bp) => $bp->where('branch_id', $branchId))
                            ->orWhereHas('inventoryBatches', fn ($ib) => $ib->where('branch_id', $branchId));
                    });
                }
            })
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        // Último costo conocido para productos actualmente agotados.
        $missingCostIds = $candidates
            ->filter(fn (Product $p): bool => (int) ($stockRows->get($p->id)->qty ?? 0) === 0)
            ->pluck('id')
            ->all();

        $latestCostMap = [];
        if (! empty($missingCostIds)) {
            $costRows = DB::table('inventory_batches')
                ->whereIn('product_id', $missingCostIds)
                ->where('cost_price', '>', 0)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->orderByDesc('id')
                ->get(['product_id', 'cost_price']);
            foreach ($costRows as $cr) {
                if (! isset($latestCostMap[(int) $cr->product_id])) {
                    $latestCostMap[(int) $cr->product_id] = (float) $cr->cost_price;
                }
            }
        }

        $suggestions = [];
        foreach ($candidates as $product) {
            $sold30d = (int) ($soldRows->get($product->id)->sold_qty ?? 0);
            $stockEntry = $stockRows->get($product->id);
            $currentStock = (int) ($stockEntry->qty ?? 0);
            $costSum = (float) ($stockEntry->cost_sum ?? 0.0);

            $dailyRate = $sold30d / $lookbackDays;
            $targetStock = max((int) $product->min_stock_alert, (int) ceil($dailyRate * $coverageDays));
            $suggestedUnits = max(0, $targetStock - $currentStock);

            if ($suggestedUnits <= 0) {
                continue;
            }

            $daysOfCover = $dailyRate > 0 ? round($currentStock / $dailyRate, 1) : null;
            $avgCost = $currentStock > 0
                ? round($costSum / $currentStock, 4)
                : (float) ($latestCostMap[$product->id] ?? 0.0);

            $suggestions[] = [
                'product_id' => $product->id,
                'sku' => (string) $product->sku,
                'name' => (string) $product->name,
                'laboratory_name' => (string) ($product->laboratory?->name ?? 'Sin asignar'),
                'current_stock' => $currentStock,
                'current_stock_formatted' => $product->formatBaseUnits($currentStock),
                'sold_30d' => $sold30d,
                'daily_rate' => round($dailyRate, 2),
                'days_of_cover' => $daysOfCover,
                'target_stock' => $targetStock,
                'suggested_units' => $suggestedUnits,
                'suggested_formatted' => $product->formatBaseUnits($suggestedUnits),
                'avg_cost' => round($avgCost, 4),
                'estimated_cost' => round($suggestedUnits * $avgCost, 2),
            ];
        }

        return collect($suggestions)
            ->sort(function (array $a, array $b): int {
                $aOut = $a['current_stock'] === 0 ? 0 : 1;
                $bOut = $b['current_stock'] === 0 ? 0 : 1;
                if ($aOut !== $bOut) {
                    return $aOut <=> $bOut;
                }

                $aCov = $a['days_of_cover'] ?? 999999;
                $bCov = $b['days_of_cover'] ?? 999999;
                if ($aCov !== $bCov) {
                    return $aCov <=> $bCov;
                }

                return $b['sold_30d'] <=> $a['sold_30d'];
            })
            ->take($limit)
            ->values();
    }

    /**
     * Clasificación ABC de ingresos del período:
     * A = top ~80% de ingresos, B = siguiente ~15%, C = restante ~5%.
     *
     * @return array{
     *     total_revenue: float,
     *     total_skus: int,
     *     map: array<int, string>,
     *     summary: array<string, array{count: int, revenue: float, pct: float}>
     * }
     */
    public function abcClassification(Carbon $start, Carbon $end, ?int $branchId = null): array
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.order_status', 'completado')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.subtotal) as revenue')
            ->orderByDesc('revenue')
            ->get();

        $totalRevenue = round((float) $rows->sum('revenue'), 2);
        $summary = [
            'A' => ['count' => 0, 'revenue' => 0.0, 'pct' => 0.0],
            'B' => ['count' => 0, 'revenue' => 0.0, 'pct' => 0.0],
            'C' => ['count' => 0, 'revenue' => 0.0, 'pct' => 0.0],
        ];
        $map = [];
        $cumulativePct = 0.0;

        foreach ($rows as $row) {
            $rev = round((float) $row->revenue, 2);
            $share = $totalRevenue > 0 ? ($rev / $totalRevenue) * 100 : 0.0;

            if ($cumulativePct < 80.0) {
                $class = 'A';
            } elseif ($cumulativePct < 95.0) {
                $class = 'B';
            } else {
                $class = 'C';
            }

            $map[(int) $row->product_id] = $class;
            $summary[$class]['count']++;
            $summary[$class]['revenue'] = round($summary[$class]['revenue'] + $rev, 2);
            $cumulativePct += $share;
        }

        foreach (['A', 'B', 'C'] as $c) {
            $summary[$c]['pct'] = $totalRevenue > 0
                ? round(($summary[$c]['revenue'] / $totalRevenue) * 100, 1)
                : 0.0;
        }

        return [
            'total_revenue' => $totalRevenue,
            'total_skus' => $rows->count(),
            'map' => $map,
            'summary' => $summary,
        ];
    }

    /**
     * Alerta de inventario estancado (>N días sin venta), priorizando riesgo de vencimiento
     * y mayor capital inmovilizado al costo.
     *
     * @return Collection<int, array<string, int|float|string|bool|null>>
     */
    public function stagnantStockAlerts(?int $branchId = null, int $stagnantDays = 60, int $limit = 15): Collection
    {
        $stagnantDays = max(1, $stagnantDays);
        $today = now()->startOfDay();
        $since = now()->subDays($stagnantDays)->startOfDay();

        $recentlySoldIds = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.order_status', 'completado')
            ->where('orders.created_at', '>=', $since)
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->distinct()
            ->pluck('order_items.product_id')
            ->all();

        $stockRows = DB::table('inventory_batches')
            ->join('products', 'products.id', '=', 'inventory_batches.product_id')
            ->where('products.is_active', true)
            ->where('inventory_batches.quantity', '>', 0)
            ->where('inventory_batches.expiration_date', '>=', $today->toDateString())
            ->when($branchId !== null, fn ($q) => $q->where('inventory_batches.branch_id', $branchId))
            ->when(! empty($recentlySoldIds), fn ($q) => $q->whereNotIn('inventory_batches.product_id', $recentlySoldIds))
            ->groupBy('inventory_batches.product_id')
            ->selectRaw(
                'inventory_batches.product_id as product_id, '
                . 'SUM(inventory_batches.quantity) as current_stock, '
                . 'MIN(inventory_batches.expiration_date) as min_exp, '
                . 'SUM(inventory_batches.quantity * COALESCE(inventory_batches.cost_price, 0)) as stock_cost_value'
            )
            ->get();

        if ($stockRows->isEmpty()) {
            return collect();
        }

        $products = Product::query()
            ->with(['laboratory', 'presentations', 'branchProducts'])
            ->whereIn('id', $stockRows->pluck('product_id')->all())
            ->get()
            ->keyBy('id');

        return $stockRows
            ->map(function (object $row) use ($products, $today, $branchId): ?array {
                $product = $products->get($row->product_id);
                if (! $product) {
                    return null;
                }

                $minExp = $row->min_exp ? Carbon::parse($row->min_exp)->startOfDay() : null;
                $daysToExpiry = $minExp ? (int) $today->diffInDays($minExp, false) : null;
                $isExpiryRisk = $daysToExpiry !== null && $daysToExpiry <= 90;
                $qty = (int) $row->current_stock;

                return [
                    'product_id' => $product->id,
                    'sku' => (string) $product->sku,
                    'name' => (string) $product->name,
                    'laboratory_name' => (string) ($product->laboratory?->name ?? 'Sin asignar'),
                    'shelf_location' => $branchId ? ($product->shelfLocationForBranch($branchId) ?: '-') : ($product->shelf_location ?: '-'),
                    'current_stock' => $qty,
                    'stock_formatted' => $product->formatBaseUnits($qty),
                    'stock_cost_value' => round((float) $row->stock_cost_value, 2),
                    'min_exp' => $minExp ? $minExp->format('d/m/Y') : '-',
                    'days_to_expiry' => $daysToExpiry,
                    'is_expiry_risk' => $isExpiryRisk,
                    'action_label' => $isExpiryRisk ? 'Promoción urgente (por vencer)' : 'Evaluar descuento / rotación',
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b): int {
                if ($a['is_expiry_risk'] !== $b['is_expiry_risk']) {
                    return $a['is_expiry_risk'] ? -1 : 1;
                }
                if ($a['stock_cost_value'] !== $b['stock_cost_value']) {
                    return $b['stock_cost_value'] <=> $a['stock_cost_value'];
                }

                return $b['current_stock'] <=> $a['current_stock'];
            })
            ->take($limit)
            ->values();
    }

    /**
     * Progreso real frente a las metas semanales o mensuales configuradas por sucursal.
     *
     * @return Collection<int, array<string, int|float|string|bool>>
     */
    public function branchGoalProgress(string $periodType, Carbon $start, Carbon $end, ?int $branchId = null): Collection
    {
        $settings = app(SystemSettingsService::class);
        $goalKeyPrefix = $periodType === 'semanal' ? 'goal_weekly_branch_' : 'goal_monthly_branch_';

        $branches = Branch::query()
            ->where('is_active', true)
            ->when($branchId !== null, fn ($q) => $q->whereKey($branchId))
            ->orderBy('id')
            ->get(['id', 'name', 'code']);

        $salesByBranch = DB::table('orders')
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$start, $end])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('branch_id')
            ->pluck(DB::raw('COALESCE(SUM(total), 0)'), 'branch_id');

        return $branches->map(function (Branch $branch) use ($settings, $goalKeyPrefix, $salesByBranch): array {
            $goal = round(max(0, $settings->getFloat($goalKeyPrefix . $branch->id, 0.0)), 2);
            $actual = round((float) ($salesByBranch[$branch->id] ?? 0.0), 2);
            $pct = $goal > 0 ? round(($actual / $goal) * 100, 1) : 0.0;

            return [
                'branch_id' => $branch->id,
                'branch_name' => (string) $branch->name,
                'branch_code' => (string) $branch->code,
                'goal' => $goal,
                'actual' => $actual,
                'pct' => $pct,
                'bar_pct' => min(100.0, $pct),
                'remaining' => max(0.0, round($goal - $actual, 2)),
                'achieved' => $goal > 0 && $actual >= $goal,
            ];
        })->values();
    }
}
