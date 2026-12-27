<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\MonthlyClosing;
use App\Models\Order;
use App\Services\AccountingClosingService;
use App\Services\SalesAnalyticsService;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Throwable;
use UnitEnum;

class MonthlyAccountingPage extends Page
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string | UnitEnum | null $navigationGroup = 'Contabilidad y Cierres';

    protected static ?string $navigationLabel = 'Cierre Mensual por Sede';

    protected static ?string $title = 'Cierre Mensual Contable por Sede y Reportes Excel';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.monthly-accounting-page';

    public int $year;

    public int $month;

    /** @var array<int, string> Notas de cierre indexadas por branch_id */
    public array $closingNotesByBranch = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canViewAccounting() ?? false;
    }

    public function mount(): void
    {
        $this->year = (int) now()->year;
        $this->month = (int) now()->month;
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function availableYears(): array
    {
        $current = (int) now()->year;

        return range($current, max(2024, $current - 4));
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function monthOptions(): array
    {
        return AccountingClosingService::monthNames();
    }

    #[Computed]
    public function branches(): Collection
    {
        $scopedBranchId = BranchContext::activeBranchId();

        return Branch::query()
            ->where('is_active', true)
            ->when($scopedBranchId !== null, fn ($q) => $q->whereKey($scopedBranchId))
            ->orderBy('id')
            ->get();
    }

    /**
     * Resumen contable, Top 5 más vendidos y tabla de ventas separados por cada sede.
     *
     * @return array<int, array{branch: Branch, summary: array<string, mixed>, sales: Collection<int, Order>, top_products: Collection<int, array<string, int|float|string|null>>}>
     */
    #[Computed]
    public function summariesByBranch(): array
    {
        $service = app(AccountingClosingService::class);
        $analytics = app(SalesAnalyticsService::class);
        $blocks = [];

        foreach ($this->branches as $branch) {
            $summary = $service->buildMonthlySummary($this->year, $this->month, (int) $branch->id);

            $sales = Order::query()
                ->with(['cashier', 'items.product', 'items.presentation'])
                ->where('branch_id', $branch->id)
                ->whereBetween('created_at', [$summary['period_start'], $summary['period_end']])
                ->latest('created_at')
                ->limit(100)
                ->get();

            $topProducts = $analytics->topSellingProducts(
                $summary['period_start'],
                $summary['period_end'],
                (int) $branch->id,
                5
            );

            $blocks[] = [
                'branch' => $branch,
                'summary' => $summary,
                'sales' => $sales,
                'top_products' => $topProducts,
            ];
        }

        return $blocks;
    }

    /**
     * Consolidado global (solo lectura, para referencia del Super Admin).
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function consolidatedSummary(): ?array
    {
        if (! $this->isSuperAdmin || BranchContext::activeBranchId() !== null) {
            return null;
        }

        return app(AccountingClosingService::class)->buildMonthlySummary($this->year, $this->month, null);
    }

    #[Computed]
    public function closingHistory(): Collection
    {
        $scopedBranchId = BranchContext::activeBranchId();

        return MonthlyClosing::query()
            ->with(['branch', 'closedBy'])
            ->when($scopedBranchId !== null, fn ($q) => $q->where('branch_id', $scopedBranchId))
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('closed_at')
            ->limit(36)
            ->get();
    }

    public function updatedYear(): void
    {
        unset($this->summariesByBranch, $this->consolidatedSummary);
    }

    public function updatedMonth(): void
    {
        unset($this->summariesByBranch, $this->consolidatedSummary);
    }

    public function closeBranchMonth(int $branchId): void
    {
        $user = auth()->user();
        if (! $user || ! $user->canViewAccounting()) {
            Notification::make()->title('No autorizado')->danger()->send();

            return;
        }

        if (! $user->isSuperAdmin() && (int) $user->branch_id !== $branchId) {
            Notification::make()->title('No puedes cerrar otra sucursal')->danger()->send();

            return;
        }

        $branchName = Branch::query()->whereKey($branchId)->value('name') ?? "Sucursal #{$branchId}";
        $notes = trim((string) ($this->closingNotesByBranch[$branchId] ?? ''));

        try {
            app(AccountingClosingService::class)->closeMonth(
                year: $this->year,
                month: $this->month,
                branchId: $branchId,
                userId: (int) $user->id,
                notes: $notes !== '' ? $notes : null,
            );

            $this->closingNotesByBranch[$branchId] = '';
            unset($this->summariesByBranch, $this->consolidatedSummary, $this->closingHistory);

            Notification::make()
                ->title("Cierre mensual registrado — {$branchName}")
                ->body('Los saldos y ventas de esta sede quedaron archivados por separado.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title("No se pudo cerrar {$branchName}")
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
