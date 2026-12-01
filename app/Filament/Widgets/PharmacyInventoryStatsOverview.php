<?php

namespace App\Filament\Widgets;

use App\Models\Product;
use App\Models\StockTransfer;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PharmacyInventoryStatsOverview extends StatsOverviewWidget
{
    protected ?string $heading = 'Resumen Operativo de Inventario';

    protected function getStats(): array
    {
        $user = auth()->user();
        $branchId = ($user && ! $user->isSuperAdmin()) ? $user->branch_id : null;
        $today = now()->toDateString();
        $in30 = now()->addDays(30)->toDateString();
        $in60 = now()->addDays(60)->toDateString();
        $in90 = now()->addDays(90)->toDateString();

        $activeProductsCount = Product::query()->where('is_active', true)->count();

        // Consolidamos stock bajo y vencimientos (30/60/90d) en una sola consulta indexada.
        $batchMetrics = DB::table('inventory_batches')
            ->join('products', 'products.id', '=', 'inventory_batches.product_id')
            ->when($branchId !== null, fn ($q) => $q->where('inventory_batches.branch_id', $branchId))
            ->where('inventory_batches.quantity', '>', 0)
            ->selectRaw(
                'SUM(CASE WHEN inventory_batches.quantity <= products.min_stock_alert THEN 1 ELSE 0 END) as low_stock_count, '
                . 'SUM(CASE WHEN inventory_batches.expiration_date >= ? AND inventory_batches.expiration_date <= ? THEN 1 ELSE 0 END) as expiring_30, '
                . 'SUM(CASE WHEN inventory_batches.expiration_date > ? AND inventory_batches.expiration_date <= ? THEN 1 ELSE 0 END) as expiring_60, '
                . 'SUM(CASE WHEN inventory_batches.expiration_date > ? AND inventory_batches.expiration_date <= ? THEN 1 ELSE 0 END) as expiring_90',
                [$today, $in30, $in30, $in60, $in60, $in90]
            )
            ->first();

        $lowStockCount = (int) ($batchMetrics?->low_stock_count ?? 0);
        $expiring30 = (int) ($batchMetrics?->expiring_30 ?? 0);
        $expiring60 = (int) ($batchMetrics?->expiring_60 ?? 0);
        $expiring90 = (int) ($batchMetrics?->expiring_90 ?? 0);

        $pendingTransfers = StockTransfer::query()
            ->when($branchId !== null, function (Builder $q) use ($branchId): void {
                $q->where(function (Builder $sub) use ($branchId): void {
                    $sub->where('from_branch_id', $branchId)
                        ->orWhere('to_branch_id', $branchId);
                });
            })
            ->whereIn('status', ['pendiente', 'en_transito'])
            ->count();

        return [
            Stat::make('Medicamentos Activos', $activeProductsCount)
                ->description($branchId ? 'Catálogo disponible' : 'Vista global (todas las sucursales)')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('primary'),

            Stat::make('Lotes con Stock Bajo', $lowStockCount)
                ->description('Debajo o igual al mínimo de alerta')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($lowStockCount > 0 ? 'danger' : 'success'),

            Stat::make('Próximos a Vencer (≤ 90 días)', $expiring30 + $expiring60 + $expiring90)
                ->description("30d: {$expiring30} | 60d: {$expiring60} | 90d: {$expiring90}")
                ->icon(Heroicon::OutlinedClock)
                ->color(($expiring30 + $expiring60 + $expiring90) > 0 ? 'warning' : 'success'),

            Stat::make('Traslados Activos', $pendingTransfers)
                ->description('Pendientes o en tránsito')
                ->icon(Heroicon::OutlinedTruck)
                ->color($pendingTransfers > 0 ? 'info' : 'gray'),
        ];
    }
}

