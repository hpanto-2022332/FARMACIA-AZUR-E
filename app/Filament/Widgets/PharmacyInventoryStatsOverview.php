<?php

namespace App\Filament\Widgets;

use App\Models\InventoryBatch;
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

        $activeProductsCount = Product::query()->where('is_active', true)->count();

        $lowStockCount = InventoryBatch::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('quantity', '>', 0)
            ->whereColumn(
                'quantity',
                '<=',
                DB::raw('(select min_stock_alert from products where products.id = inventory_batches.product_id)')
            )
            ->count();

        $expiring30 = InventoryBatch::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('quantity', '>', 0)
            ->whereDate('expiration_date', '>=', $today)
            ->whereDate('expiration_date', '<=', now()->addDays(30)->toDateString())
            ->count();

        $expiring60 = InventoryBatch::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('quantity', '>', 0)
            ->whereDate('expiration_date', '>', now()->addDays(30)->toDateString())
            ->whereDate('expiration_date', '<=', now()->addDays(60)->toDateString())
            ->count();

        $expiring90 = InventoryBatch::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where('quantity', '>', 0)
            ->whereDate('expiration_date', '>', now()->addDays(60)->toDateString())
            ->whereDate('expiration_date', '<=', now()->addDays(90)->toDateString())
            ->count();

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

