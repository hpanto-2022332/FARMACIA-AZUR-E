<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Services\SystemSettingsService;
use App\Support\PageGuides;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use UnitEnum;

class SystemSettingsPage extends Page
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string | UnitEnum | null $navigationGroup = 'Administración y Personal';

    protected static ?string $navigationLabel = 'Parametrización y Guías';

    protected static ?string $title = 'Parametrización del Sistema e Instrucciones';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.system-settings-page';

    // Valores generales de Caja y Empaque
    public int $defaultUnitsPerBlister = 10;

    public int $defaultBlistersPerBox = 10;

    public int $defaultSobresPerBox = 12;

    public int $defaultAlertQuantity = 10;

    public string $defaultAlertUnit = 'unidad';

    public string $defaultOpeningCash = '500.00';

    public int $expiryDaysCritical = 30;

    public int $expiryDaysWarning = 60;

    public int $expiryDaysNotice = 90;

    public int $reorderCoverageDays = 14;

    public int $stagnantStockDays = 60;

    /** @var array<int, string> */
    public array $weeklyGoals = [];

    /** @var array<int, string> */
    public array $monthlyGoals = [];

    public string $posCashierNotice = '';

    public string $receiptFooterMessage = '';

    // Editor de guías / instrucciones por pantalla
    public string $selectedScreen = 'filament.admin.pages.pos-cashier-page';

    public string $guideTitle = '';

    public string $guideSummary = '';

    public string $guideTipsText = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public function mount(): void
    {
        $settings = app(SystemSettingsService::class);

        $this->defaultUnitsPerBlister = max(1, $settings->getInt('default_units_per_blister', 10));
        $this->defaultBlistersPerBox = max(1, $settings->getInt('default_blisters_per_box', 10));
        $this->defaultSobresPerBox = max(1, $settings->getInt('default_sobres_per_box', 12));
        $this->defaultAlertQuantity = max(0, $settings->getInt('default_alert_quantity', 10));
        $this->defaultAlertUnit = (string) $settings->get('default_alert_unit', 'unidad');
        $this->defaultOpeningCash = number_format($settings->getFloat('default_opening_cash', 500.0), 2, '.', '');
        $this->expiryDaysCritical = max(1, $settings->getInt('expiry_days_critical', 30));
        $this->expiryDaysWarning = max($this->expiryDaysCritical + 1, $settings->getInt('expiry_days_warning', 60));
        $this->expiryDaysNotice = max($this->expiryDaysWarning + 1, $settings->getInt('expiry_days_notice', 90));
        $this->reorderCoverageDays = max(1, $settings->getInt('reorder_coverage_days', 14));
        $this->stagnantStockDays = max(7, $settings->getInt('stagnant_stock_days', 60));

        foreach ($this->activeBranches as $branch) {
            $this->weeklyGoals[$branch->id] = number_format($settings->getFloat("goal_weekly_branch_{$branch->id}", 0.0), 2, '.', '');
            $this->monthlyGoals[$branch->id] = number_format($settings->getFloat("goal_monthly_branch_{$branch->id}", 0.0), 2, '.', '');
        }

        $this->posCashierNotice = (string) $settings->get('pos_cashier_notice', '');
        $this->receiptFooterMessage = (string) $settings->get('receipt_footer_message', '¡Gracias por su preferencia! Tu salud, nuestra prioridad.');

        $this->loadSelectedGuide();
    }

    #[Computed]
    public function activeBranches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function screenOptions(): array
    {
        return PageGuides::availableScreens();
    }

    #[Computed]
    public function hasCustomGuide(): bool
    {
        return app(SystemSettingsService::class)->getGuideOverride($this->selectedScreen) !== null;
    }

    public function updatedSelectedScreen(): void
    {
        $this->loadSelectedGuide();
        unset($this->hasCustomGuide);
    }

    public function saveParameters(): void
    {
        if (! (auth()->user()?->isSuperAdmin() ?? false)) {
            Notification::make()->title('Solo el Super Admin puede modificar la parametrización')->danger()->send();

            return;
        }

        $critical = max(1, (int) $this->expiryDaysCritical);
        $warning = max($critical + 1, (int) $this->expiryDaysWarning);
        $notice = max($warning + 1, (int) $this->expiryDaysNotice);

        $values = [
            'default_units_per_blister' => max(1, (int) $this->defaultUnitsPerBlister),
            'default_blisters_per_box' => max(1, (int) $this->defaultBlistersPerBox),
            'default_sobres_per_box' => max(1, (int) $this->defaultSobresPerBox),
            'default_alert_quantity' => max(0, (int) $this->defaultAlertQuantity),
            'default_alert_unit' => in_array($this->defaultAlertUnit, ['unidad', 'blister', 'caja'], true) ? $this->defaultAlertUnit : 'unidad',
            'default_opening_cash' => round(max(0, (float) $this->defaultOpeningCash), 2),
            'expiry_days_critical' => $critical,
            'expiry_days_warning' => $warning,
            'expiry_days_notice' => $notice,
            'reorder_coverage_days' => max(1, (int) $this->reorderCoverageDays),
            'stagnant_stock_days' => max(7, (int) $this->stagnantStockDays),
            'pos_cashier_notice' => trim($this->posCashierNotice),
            'receipt_footer_message' => trim($this->receiptFooterMessage),
        ];

        foreach ($this->activeBranches as $branch) {
            $values["goal_weekly_branch_{$branch->id}"] = round(max(0, (float) ($this->weeklyGoals[$branch->id] ?? 0)), 2);
            $values["goal_monthly_branch_{$branch->id}"] = round(max(0, (float) ($this->monthlyGoals[$branch->id] ?? 0)), 2);
        }

        app(SystemSettingsService::class)->setMany($values, 'general');

        $this->expiryDaysCritical = $critical;
        $this->expiryDaysWarning = $warning;
        $this->expiryDaysNotice = $notice;

        Notification::make()
            ->title('Parámetros guardados correctamente')
            ->body('Los nuevos valores ya están activos en Caja, Productos y Alertas.')
            ->success()
            ->send();
    }

    public function saveGuide(): void
    {
        if (! (auth()->user()?->isSuperAdmin() ?? false)) {
            Notification::make()->title('No autorizado')->danger()->send();

            return;
        }

        if (trim($this->guideTitle) === '') {
            Notification::make()->title('Escribe un título para la guía')->warning()->send();

            return;
        }

        $tips = preg_split('/\r\n|\r|\n/', $this->guideTipsText) ?: [];

        app(SystemSettingsService::class)->saveGuideOverride(
            $this->selectedScreen,
            $this->guideTitle,
            $this->guideSummary,
            $tips,
        );

        unset($this->hasCustomGuide);

        Notification::make()
            ->title('Instrucciones actualizadas')
            ->body('Al abrir esa pantalla y pulsar "Ver guía" ya se verá el nuevo texto.')
            ->success()
            ->send();
    }

    public function resetGuide(): void
    {
        if (! (auth()->user()?->isSuperAdmin() ?? false)) {
            return;
        }

        app(SystemSettingsService::class)->resetGuideOverride($this->selectedScreen);
        $this->loadSelectedGuide();
        unset($this->hasCustomGuide);

        Notification::make()
            ->title('Guía restablecida al texto original')
            ->success()
            ->send();
    }

    protected function loadSelectedGuide(): void
    {
        $guide = PageGuides::forRoute($this->selectedScreen) ?? ['title' => '', 'summary' => '', 'tips' => []];

        $this->guideTitle = (string) ($guide['title'] ?? '');
        $this->guideSummary = (string) ($guide['summary'] ?? '');
        $this->guideTipsText = implode("\n", $guide['tips'] ?? []);
    }
}
