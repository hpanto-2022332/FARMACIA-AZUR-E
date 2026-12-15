<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\MonthlyClosing;
use App\Services\AccountingClosingService;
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

    protected static ?string $navigationLabel = 'Cierre Mensual y Reportes';

    protected static ?string $title = 'Cierre Mensual Contable y Reportes Excel';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.monthly-accounting-page';

    public int $year;

    public int $month;

    public ?int $branchId = null;

    public string $closingNotes = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->canViewAccounting() ?? false;
    }

    public function mount(): void
    {
        $this->year = (int) now()->year;
        $this->month = (int) now()->month;

        $user = auth()->user();
        if ($user && ! $user->isSuperAdmin()) {
            $this->branchId = $user->branch_id;
        }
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
        return Branch::query()->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        $effectiveBranchId = $this->isSuperAdmin ? $this->branchId : auth()->user()?->branch_id;

        return app(AccountingClosingService::class)->buildMonthlySummary(
            year: $this->year,
            month: $this->month,
            branchId: $effectiveBranchId ?: null,
        );
    }

    #[Computed]
    public function closingHistory(): Collection
    {
        $user = auth()->user();

        return MonthlyClosing::query()
            ->with(['branch', 'closedBy'])
            ->when($user && ! $user->isSuperAdmin(), fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('closed_at')
            ->limit(24)
            ->get();
    }

    public function updatedYear(): void
    {
        unset($this->summary);
    }

    public function updatedMonth(): void
    {
        unset($this->summary);
    }

    public function updatedBranchId(): void
    {
        unset($this->summary);
    }

    public function closeSelectedMonth(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->canViewAccounting()) {
            Notification::make()->title('No autorizado')->danger()->send();

            return;
        }

        $effectiveBranchId = $user->isSuperAdmin()
            ? ($this->branchId ?: null)
            : $user->branch_id;

        try {
            app(AccountingClosingService::class)->closeMonth(
                year: $this->year,
                month: $this->month,
                branchId: $effectiveBranchId,
                userId: (int) $user->id,
                notes: $this->closingNotes !== '' ? $this->closingNotes : null,
            );

            $this->closingNotes = '';
            unset($this->summary, $this->closingHistory);

            Notification::make()
                ->title('Cierre mensual registrado correctamente')
                ->body('Los saldos fiscales y de caja del período quedaron archivados.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('No se pudo cerrar el mes')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
