<?php

namespace App\Filament\Widgets;

use App\Models\Branch;
use App\Services\SalesAnalyticsService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class WeeklySalesOverviewChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->canViewInternalSales() ?? false;
    }

    protected function resolveBranchId(): ?int
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalBranchAccess()) {
            return $user->branch_id;
        }

        $raw = $this->pageFilters['branch_id'] ?? null;

        return filled($raw) ? (int) $raw : null;
    }

    public function getHeading(): string
    {
        return 'Ventas de los Últimos 7 Días (Q)';
    }

    public function getDescription(): string
    {
        $branchId = $this->resolveBranchId();
        $branchLabel = $branchId
            ? (Branch::query()->whereKey($branchId)->value('name') ?? "Sucursal #{$branchId}")
            : 'Todas las sucursales';

        $end = now()->endOfDay();
        $start = now()->subDays(6)->startOfDay();
        $prevEnd = $start->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays(6)->startOfDay();

        $overview = app(SalesAnalyticsService::class)->buildOverview($start, $end, $prevStart, $prevEnd, $branchId);
        $sign = $overview['growth_pct'] >= 0 ? '+' : '';

        return "{$branchLabel} · Total: Q"
            . number_format((float) $overview['total_sales'], 2)
            . " ({$overview['orders_count']} ventas · {$sign}{$overview['growth_pct']}% vs semana previa)";
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $branchId = $this->resolveBranchId();
        $series = app(SalesAnalyticsService::class)->dailySalesSeries(
            now()->subDays(6)->startOfDay(),
            now()->endOfDay(),
            $branchId
        );

        return [
            'datasets' => [
                [
                    'label' => 'Ventas Netas (Q)',
                    'data' => $series['totals'],
                    'borderColor' => '#386DC3',
                    'backgroundColor' => 'rgba(56, 109, 195, 0.18)',
                    'fill' => true,
                    'tension' => 0.35,
                    'borderWidth' => 2.5,
                    'pointRadius' => 4,
                    'pointHoverRadius' => 6,
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
