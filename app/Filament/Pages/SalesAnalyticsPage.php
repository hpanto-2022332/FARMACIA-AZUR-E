<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Services\SalesAnalyticsService;
use App\Services\SystemSettingsService;
use App\Support\BranchContext;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use UnitEnum;

class SalesAnalyticsPage extends Page
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string | UnitEnum | null $navigationGroup = 'Contabilidad y Cierres';

    protected static ?string $navigationLabel = 'Analítica y Gráficas de Ventas';

    protected static ?string $title = 'Analítica Semanal y Mensual de Ventas';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.sales-analytics-page';

    public string $periodType = 'semanal';

    public string $referenceDate = '';

    public string $branchFilter = 'all';

    public static function canAccess(): bool
    {
        return auth()->user()?->canViewAccounting() ?? false;
    }

    public function mount(): void
    {
        $this->referenceDate = now()->toDateString();
        $scopedBranchId = BranchContext::activeBranchId();
        $this->branchFilter = $scopedBranchId !== null ? (string) $scopedBranchId : 'all';
    }

    public function setPeriod(string $type): void
    {
        if (in_array($type, ['semanal', 'mensual', 'ultimos_30'], true)) {
            $this->periodType = $type;
            $this->flushComputed();
        }
    }

    public function shiftPeriod(int $direction): void
    {
        $date = $this->referenceDate ? Carbon::parse($this->referenceDate) : now();

        if ($this->periodType === 'mensual') {
            $date = $direction < 0 ? $date->subMonthNoOverflow() : $date->addMonthNoOverflow();
        } elseif ($this->periodType === 'ultimos_30') {
            $date = $direction < 0 ? $date->subDays(30) : $date->addDays(30);
        } else {
            $date = $direction < 0 ? $date->subWeek() : $date->addWeek();
        }

        $this->referenceDate = $date->toDateString();
        $this->flushComputed();
    }

    public function updatedPeriodType(): void
    {
        $this->flushComputed();
    }

    public function updatedReferenceDate(): void
    {
        $this->flushComputed();
    }

    public function updatedBranchFilter(): void
    {
        $this->flushComputed();
    }

    protected function flushComputed(): void
    {
        unset(
            $this->period,
            $this->overview,
            $this->trendChartData,
            $this->topProductsChartData,
            $this->distributionChartData,
            $this->topProducts,
            $this->leastSellingProducts,
            $this->topLaboratories,
            $this->cashierPerformance,
            $this->branchGoals,
            $this->abcData,
            $this->reorderList,
            $this->stagnantList,
            $this->exportSalesUrl,
            $this->exportReorderUrl,
        );
    }

    protected function resolvedBranchId(): ?int
    {
        return ($this->branchFilter !== 'all' && is_numeric($this->branchFilter))
            ? (int) $this->branchFilter
            : null;
    }

    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']);
    }

    /**
     * @return array{start: Carbon, end: Carbon, prev_start: Carbon, prev_end: Carbon, label: string, prev_label: string}
     */
    #[Computed]
    public function period(): array
    {
        return app(SalesAnalyticsService::class)->resolvePeriod($this->periodType, $this->referenceDate ?: null);
    }

    /**
     * @return array<string, int|float|bool>
     */
    #[Computed]
    public function overview(): array
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->buildOverview(
            $p['start'],
            $p['end'],
            $p['prev_start'],
            $p['prev_end'],
            $this->resolvedBranchId()
        );
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function trendChartData(): array
    {
        $p = $this->period;
        $series = app(SalesAnalyticsService::class)->dailySalesSeries($p['start'], $p['end'], $this->resolvedBranchId());

        return [
            'labels' => $series['labels'],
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function topProductsChartData(): array
    {
        $top = $this->topProducts->take(8);

        return [
            'labels' => $top->map(fn (array $row): string => mb_strimwidth($row['name'], 0, 26, '…'))->all(),
            'datasets' => [
                [
                    'label' => 'Ingresos (Q)',
                    'data' => $top->pluck('revenue')->all(),
                    'backgroundColor' => [
                        'rgba(56, 109, 195, 0.85)',
                        'rgba(52, 154, 200, 0.85)',
                        'rgba(3, 197, 204, 0.85)',
                        'rgba(16, 185, 129, 0.82)',
                        'rgba(98, 88, 196, 0.82)',
                        'rgba(59, 130, 246, 0.78)',
                        'rgba(14, 165, 233, 0.78)',
                        'rgba(20, 184, 166, 0.78)',
                    ],
                    'borderRadius' => 6,
                ],
            ],
        ];
    }

    /**
     * Dona de comparación: si está en "Todas las sucursales" muestra Sucursales; si filtró una sede muestra Métodos de Pago.
     *
     * @return array{title: string, data: array<string, mixed>}
     */
    #[Computed]
    public function distributionChartData(): array
    {
        $p = $this->period;
        $service = app(SalesAnalyticsService::class);
        $branchId = $this->resolvedBranchId();

        if ($branchId === null) {
            $byBranch = $service->salesByBranch($p['start'], $p['end']);

            return [
                'title' => 'Distribución por Sucursal (Q)',
                'data' => [
                    'labels' => $byBranch['labels'],
                    'datasets' => [
                        [
                            'label' => 'Ventas (Q)',
                            'data' => $byBranch['totals'],
                            'backgroundColor' => ['#386DC3', '#03C5CC', '#6258C4', '#10B981'],
                            'borderWidth' => 1,
                        ],
                    ],
                ],
            ];
        }

        $byPayment = $service->salesByPaymentMethod($p['start'], $p['end'], $branchId);

        return [
            'title' => 'Métodos de Pago en esta Sede (Q)',
            'data' => [
                'labels' => $byPayment['labels'],
                'datasets' => [
                    [
                        'label' => 'Total (Q)',
                        'data' => $byPayment['totals'],
                        'backgroundColor' => ['#10B981', '#386DC3', '#03C5CC'],
                        'borderWidth' => 1,
                    ],
                ],
            ],
        ];
    }

    #[Computed]
    public function topProducts(): Collection
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->topSellingProducts($p['start'], $p['end'], $this->resolvedBranchId(), 10);
    }

    #[Computed]
    public function leastSellingProducts(): Collection
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->leastSellingProducts($p['start'], $p['end'], $this->resolvedBranchId(), 10);
    }

    #[Computed]
    public function topLaboratories(): Collection
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->topLaboratories($p['start'], $p['end'], $this->resolvedBranchId(), 8);
    }

    #[Computed]
    public function cashierPerformance(): Collection
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->salesByCashier($p['start'], $p['end'], $this->resolvedBranchId());
    }

    #[Computed]
    public function reorderCoverageDays(): int
    {
        return max(1, app(SystemSettingsService::class)->getInt('reorder_coverage_days', 14));
    }

    #[Computed]
    public function stagnantStockDays(): int
    {
        return max(7, app(SystemSettingsService::class)->getInt('stagnant_stock_days', 60));
    }

    #[Computed]
    public function branchGoals(): Collection
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->branchGoalProgress(
            $this->periodType,
            $p['start'],
            $p['end'],
            $this->resolvedBranchId()
        );
    }

    /**
     * @return array{total_revenue: float, total_skus: int, map: array<int, string>, summary: array<string, array{count: int, revenue: float, pct: float}>}
     */
    #[Computed]
    public function abcData(): array
    {
        $p = $this->period;

        return app(SalesAnalyticsService::class)->abcClassification(
            $p['start'],
            $p['end'],
            $this->resolvedBranchId()
        );
    }

    #[Computed]
    public function reorderList(): Collection
    {
        return app(SalesAnalyticsService::class)->reorderSuggestions(
            $this->resolvedBranchId(),
            $this->reorderCoverageDays,
            30,
            15
        );
    }

    #[Computed]
    public function stagnantList(): Collection
    {
        return app(SalesAnalyticsService::class)->stagnantStockAlerts(
            $this->resolvedBranchId(),
            $this->stagnantStockDays,
            15
        );
    }

    #[Computed]
    public function exportSalesUrl(): string
    {
        $p = $this->period;
        $params = [
            'scope' => 'vendido',
            'date_from' => $p['start']->toDateString(),
            'date_to' => $p['end']->toDateString(),
        ];

        $branchId = $this->resolvedBranchId();
        if ($branchId !== null) {
            $params['branch_id'] = $branchId;
        }

        return route('inventory.export.excel', $params);
    }

    #[Computed]
    public function exportReorderUrl(): string
    {
        $params = ['scope' => 'reorden'];
        $branchId = $this->resolvedBranchId();
        if ($branchId !== null) {
            $params['branch_id'] = $branchId;
        }

        return route('inventory.export.excel', $params);
    }

    #[Computed]
    public function chartKey(): string
    {
        return md5($this->periodType . '|' . $this->referenceDate . '|' . $this->branchFilter);
    }
}
