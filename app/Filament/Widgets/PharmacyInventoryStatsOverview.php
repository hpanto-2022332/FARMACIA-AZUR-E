<?php

namespace App\Filament\Widgets;

use App\Models\Branch;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\SystemSettingsService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PharmacyInventoryStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Resumen Operativo de Inventario';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalBranchAccess()) {
            $branchId = $user->branch_id;
        } else {
            $rawBranchFilter = $this->pageFilters['branch_id'] ?? null;
            $branchId = filled($rawBranchFilter) ? (int) $rawBranchFilter : null;
        }

        $branchName = $branchId
            ? (Branch::query()->whereKey($branchId)->value('name') ?? "Sucursal #{$branchId}")
            : 'Vista global (todas las sucursales)';

        $settings = app(SystemSettingsService::class);
        $dCrit = max(1, $settings->getInt('expiry_days_critical', 30));
        $dWarn = max($dCrit + 1, $settings->getInt('expiry_days_warning', 60));
        $dNotice = max($dWarn + 1, $settings->getInt('expiry_days_notice', 90));

        $today = now()->toDateString();
        $in30 = now()->addDays($dCrit)->toDateString();
        $in60 = now()->addDays($dWarn)->toDateString();
        $in90 = now()->addDays($dNotice)->toDateString();

        $activeProductsCount = Product::query()
            ->where('is_active', true)
            ->when($branchId !== null, function (Builder $query) use ($branchId): void {
                $query->where(function (Builder $sub) use ($branchId): void {
                    $sub->whereHas('branchProducts', fn (Builder $bp) => $bp->where('branch_id', $branchId))
                        ->orWhereHas('inventoryBatches', fn (Builder $ib) => $ib->where('branch_id', $branchId));
                });
            })
            ->count();

        // Consolidamos existencias totales, stock bajo y vencimientos (30/60/90d) en una sola consulta.
        $batchMetrics = DB::table('inventory_batches')
            ->join('products', 'products.id', '=', 'inventory_batches.product_id')
            ->when($branchId !== null, fn ($q) => $q->where('inventory_batches.branch_id', $branchId))
            ->where('inventory_batches.quantity', '>', 0)
            ->selectRaw(
                'COALESCE(SUM(inventory_batches.quantity), 0) as total_units, '
                . 'SUM(CASE WHEN inventory_batches.quantity <= products.min_stock_alert THEN 1 ELSE 0 END) as low_stock_count, '
                . 'SUM(CASE WHEN inventory_batches.expiration_date >= ? AND inventory_batches.expiration_date <= ? THEN 1 ELSE 0 END) as expiring_30, '
                . 'SUM(CASE WHEN inventory_batches.expiration_date > ? AND inventory_batches.expiration_date <= ? THEN 1 ELSE 0 END) as expiring_60, '
                . 'SUM(CASE WHEN inventory_batches.expiration_date > ? AND inventory_batches.expiration_date <= ? THEN 1 ELSE 0 END) as expiring_90',
                [$today, $in30, $in30, $in60, $in60, $in90]
            )
            ->first();

        $totalUnits = (int) ($batchMetrics?->total_units ?? 0);
        $expiring30 = (int) ($batchMetrics?->expiring_30 ?? 0);
        $expiring60 = (int) ($batchMetrics?->expiring_60 ?? 0);
        $expiring90 = (int) ($batchMetrics?->expiring_90 ?? 0);

        if ($user?->canViewInternalSales() ?? false) {
            $todaySalesRow = Order::query()
                ->where('order_status', 'completado')
                ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
                ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
                ->selectRaw('COALESCE(SUM(total), 0) as total_sum, COUNT(*) as orders_count')
                ->first();

            $todayTotal = (float) ($todaySalesRow->total_sum ?? 0);
            $todayCount = (int) ($todaySalesRow->orders_count ?? 0);

            $thirdStat = Stat::make('Ventas de Hoy (Q)', 'Q' . number_format($todayTotal, 2))
                ->description("{$todayCount} venta(s) hoy — {$branchName}")
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success');
        } else {
            $outOfStockCount = Product::query()
                ->where('is_active', true)
                ->when($branchId !== null, function (Builder $query) use ($branchId): void {
                    $query->where(function (Builder $sub) use ($branchId): void {
                        $sub->whereHas('branchProducts', fn (Builder $bp) => $bp->where('branch_id', $branchId))
                            ->orWhereHas('inventoryBatches', fn (Builder $ib) => $ib->where('branch_id', $branchId));
                    });
                })
                ->whereDoesntHave('inventoryBatches', fn (Builder $ib) => $ib
                    ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
                    ->where('quantity', '>', 0)
                    ->where('expiration_date', '>=', $today))
                ->count();

            $thirdStat = Stat::make('Productos Agotados', number_format($outOfStockCount))
                ->description("Sin existencias vigentes — {$branchName}")
                ->icon(Heroicon::OutlinedExclamationCircle)
                ->color($outOfStockCount > 0 ? 'danger' : 'success');
        }

        $stats = [
            Stat::make('Medicamentos Activos', number_format($activeProductsCount))
                ->description($branchName)
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('primary'),

            Stat::make('Existencias Totales', number_format($totalUnits))
                ->description("Unidades base — {$branchName}")
                ->icon(Heroicon::OutlinedCube)
                ->color('info'),

            $thirdStat,

            Stat::make("Próximos a Vencer (≤ {$dNotice} días)", number_format($expiring30 + $expiring60 + $expiring90))
                ->description("{$dCrit}d: {$expiring30} | {$dWarn}d: {$expiring60} | {$dNotice}d: {$expiring90}")
                ->icon(Heroicon::OutlinedClock)
                ->color(($expiring30 + $expiring60 + $expiring90) > 0 ? 'warning' : 'success'),
        ];

        if ((bool) config('pharmacy.transfers_enabled', false)) {
            $pendingTransfers = StockTransfer::query()
                ->when($branchId !== null, function (Builder $q) use ($branchId): void {
                    $q->where(function (Builder $sub) use ($branchId): void {
                        $sub->where('from_branch_id', $branchId)
                            ->orWhere('to_branch_id', $branchId);
                    });
                })
                ->whereIn('status', ['pendiente', 'en_transito'])
                ->count();

            $stats[] = Stat::make('Traslados Activos', $pendingTransfers)
                ->description('Pendientes o en tránsito')
                ->icon(Heroicon::OutlinedTruck)
                ->color($pendingTransfers > 0 ? 'info' : 'gray');
        }

        return $stats;
    }
}

