<?php

namespace App\Filament\Widgets;

use App\Models\Branch;
use App\Models\Product;
use App\Support\StockAlerts;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class LowStockAlertsTable extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.low-stock-alerts-table';

    protected int | string | array $columnSpan = 'full';

    protected static ?int $sort = 3;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalBranchAccess()) {
            $branchId = $user->branch_id;
        } else {
            $rawBranchFilter = $this->pageFilters['branch_id'] ?? null;
            $branchId = filled($rawBranchFilter) ? (int) $rawBranchFilter : null;
        }

        $rawRows = StockAlerts::lowStockRows($branchId);
        $topRows = $rawRows->sortBy('stock_base')->take(25)->values();

        $products = Product::query()
            ->with(['presentations', 'branchProducts'])
            ->whereIn('id', $topRows->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');
        $branches = Branch::query()
            ->whereIn('id', $topRows->pluck('branch_id')->unique())
            ->get()
            ->keyBy('id');

        $rows = $topRows
            ->map(function (object $row) use ($products, $branches): ?array {
                $product = $products->get($row->product_id);
                $branch = $branches->get($row->branch_id);

                if (! $product || ! $branch) {
                    return null;
                }

                $alertQty = (int) ($product->alert_quantity ?? $product->min_stock_alert);
                $alertUnitLabel = match ($product->alert_unit) {
                    'caja' => $alertQty === 1 ? 'Caja' : 'Cajas',
                    'blister' => $alertQty === 1 ? 'Blíster' : 'Blísters',
                    default => $product->base_unit_name ?: 'Unidades',
                };

                return [
                    'branch_name' => $branch->name,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'shelf_location' => $product->shelfLocationForBranch($branch->id),
                    'stock_base' => (int) $row->stock_base,
                    'stock_formatted' => $product->formatBaseUnits((int) $row->stock_base),
                    'threshold_label' => "{$alertQty} {$alertUnitLabel} ({$row->threshold_base} u.)",
                ];
            })
            ->filter()
            ->values();

        return [
            'rows' => $rows,
            'totalCount' => $rawRows->count(),
        ];
    }
}
