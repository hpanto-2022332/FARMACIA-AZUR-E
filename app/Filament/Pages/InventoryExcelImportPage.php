<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\InventoryBackup;
use App\Services\InventoryBackupService;
use App\Services\InventoryExcelImportService;
use App\Services\InventoryPurgeService;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;
use UnitEnum;

class InventoryExcelImportPage extends Page
{
    use WithFileUploads;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string | UnitEnum | null $navigationGroup = 'Inventario y Kardex';

    protected static ?string $navigationLabel = 'Respaldos y Limpieza de Inventario';

    protected static ?string $title = 'Respaldos y Limpieza de Inventario';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.inventory-excel-import-page';

    /** @var TemporaryUploadedFile|null */
    public $spreadsheetFile = null;

    public ?int $defaultBranchId = null;

    public string $googleSheetUrl = '';

    public string $stockMode = 'replace';

    public bool $strictBranchScope = true;

    public bool $createAutoBackup = true;

    public ?string $loadedTempPath = null;

    public ?string $loadedSourceName = null;

    /** @var array<int, string> */
    public array $headers = [];

    /** @var array<int, string> */
    public array $columnMapping = [];

    /** @var array<int, array<int, string>> */
    public array $previewRows = [];

    public int $totalRows = 0;

    /** @var array<string, mixed>|null */
    public ?array $importResult = null;

    public string $backupNotes = '';

    /** 'all' = ambas sucursales, o el ID de una sucursal. */
    public string $purgeBranch = 'all';

    public bool $purgeIncludeSales = false;

    public string $purgeConfirmation = '';

    /** @var array<string, int>|null */
    public ?array $purgeResult = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->canImportInventoryExcel() ?? false;
    }

    public function mount(): void
    {
        $scopedBranchId = BranchContext::activeBranchId();

        if ($scopedBranchId !== null) {
            $this->defaultBranchId = $scopedBranchId;
            $this->purgeBranch = (string) $scopedBranchId;
        } else {
            $this->defaultBranchId = Branch::query()->where('is_active', true)->orderBy('id')->value('id');
            $this->purgeBranch = 'all';
        }

        $this->syncBranchUrlFromSelected();
    }

    public function updatedDefaultBranchId(): void
    {
        $this->syncBranchUrlFromSelected();
        $this->resetPreview();
        $this->importResult = null;
        unset($this->selectedBranch, $this->backups);
    }

    #[Computed]
    public function hasGlobalBranchAccess(): bool
    {
        return auth()->user()?->hasGlobalBranchAccess() ?? false;
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    #[Computed]
    public function importEnabled(): bool
    {
        return (bool) config('pharmacy.inventory_import_enabled', false);
    }

    #[Computed]
    public function purgeTargetLabel(): string
    {
        if ($this->purgeBranch === 'all') {
            return 'Ambas sucursales';
        }

        $branch = $this->branches->firstWhere('id', (int) $this->purgeBranch);

        return $branch ? "{$branch->name} ({$branch->code})" : 'Sucursal seleccionada';
    }

    public function purgeInventory(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            Notification::make()->title('Solo el Super Admin puede limpiar el inventario')->danger()->send();

            return;
        }

        if (trim($this->purgeConfirmation) !== 'ELIMINAR') {
            Notification::make()
                ->title('Confirmación incorrecta')
                ->body('Escribe exactamente la palabra ELIMINAR (en mayúsculas) para continuar.')
                ->warning()
                ->send();

            return;
        }

        $branchId = $this->purgeBranch === 'all' ? null : (int) $this->purgeBranch;

        try {
            $result = app(InventoryPurgeService::class)->purge($branchId, (int) $user->id, $this->purgeIncludeSales);

            $this->purgeResult = $result;
            $this->purgeConfirmation = '';
            $this->purgeIncludeSales = false;
            unset($this->backups);

            Notification::make()
                ->title('Limpieza de inventario completada')
                ->body(
                    "Eliminados: {$result['products_deleted']} prod., {$result['batches_deleted']} lotes | "
                    . "En 0: {$result['batches_zeroed']} lotes | "
                    . "Desactivados: {$result['products_deactivated']} prod. | "
                    . "Ventas borradas: {$result['orders_deleted']} | "
                    . "Respaldo #{$result['backup_id']}."
                )
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('No se pudo limpiar el inventario')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('id')->get();
    }

    #[Computed]
    public function selectedBranch(): ?Branch
    {
        return $this->defaultBranchId ? Branch::query()->find($this->defaultBranchId) : null;
    }

    #[Computed]
    public function backups(): Collection
    {
        $scopedBranchId = BranchContext::activeBranchId();

        return InventoryBackup::query()
            ->with(['branch', 'creator'])
            ->when($scopedBranchId !== null, fn ($q) => $q->where('branch_id', $scopedBranchId))
            ->latest('id')
            ->limit(25)
            ->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function standardFieldOptions(): array
    {
        return InventoryExcelImportService::standardFields();
    }

    public function updatedSpreadsheetFile(): void
    {
        $this->importResult = null;

        if (! $this->spreadsheetFile) {
            $this->resetPreview();

            return;
        }

        $this->validate([
            'spreadsheetFile' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:15360'],
        ]);

        try {
            $path = $this->spreadsheetFile->getRealPath();
            $originalName = $this->spreadsheetFile->getClientOriginalName();

            $this->loadInspectedSource($path, $originalName);

            Notification::make()
                ->title("Archivo leído: {$this->totalRows} fila(s) detectadas")
                ->body('Revisa la parametrización de cada columna antes de aplicar a la sucursal.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            $this->resetPreview();
            Notification::make()
                ->title('No se pudo leer el archivo Excel/CSV')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function saveGoogleSheetUrl(): void
    {
        $branch = $this->resolveTargetBranch();
        if (! $branch) {
            Notification::make()->title('Selecciona una sucursal válida')->warning()->send();

            return;
        }

        $cleanUrl = trim($this->googleSheetUrl);
        $branch->update(['google_sheet_url' => $cleanUrl !== '' ? $cleanUrl : null]);
        unset($this->selectedBranch);

        Notification::make()
            ->title("Enlace guardado para {$branch->name}")
            ->success()
            ->send();
    }

    public function loadFromGoogleSheet(): void
    {
        $this->importResult = null;

        $branch = $this->resolveTargetBranch();
        if (! $branch) {
            Notification::make()->title('Selecciona una sucursal válida')->warning()->send();

            return;
        }

        $cleanUrl = trim($this->googleSheetUrl);
        if ($cleanUrl === '') {
            Notification::make()->title('Pega la URL de Google Sheets de esta sucursal')->warning()->send();

            return;
        }

        try {
            $branch->update(['google_sheet_url' => $cleanUrl]);
            unset($this->selectedBranch);

            $downloaded = app(InventoryExcelImportService::class)->downloadGoogleSheetToTempFile($cleanUrl);
            $this->spreadsheetFile = null;
            $this->loadInspectedSource($downloaded['path'], $downloaded['name']);

            Notification::make()
                ->title("Google Sheet de {$branch->name} leído: {$this->totalRows} fila(s)")
                ->body('Verifica los parámetros y presiona "Importar" para actualizar el inventario de esta sucursal.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            $this->resetPreview();
            Notification::make()
                ->title('No se pudo leer el Google Sheets')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function executeImport(): void
    {
        if (! $this->loadedTempPath || ! is_file($this->loadedTempPath) || empty($this->headers)) {
            Notification::make()
                ->title('Carga primero un Google Sheet o archivo .xlsx/.csv válido')
                ->warning()
                ->send();

            return;
        }

        $branch = $this->resolveTargetBranch();
        if (! $branch) {
            Notification::make()->title('Selecciona una sucursal de destino')->warning()->send();

            return;
        }

        try {
            $result = app(InventoryExcelImportService::class)->importMappedRows(
                path: $this->loadedTempPath,
                originalName: $this->loadedSourceName,
                mapping: $this->columnMapping,
                defaultBranchId: (int) $branch->id,
                userId: (int) auth()->id(),
                strictBranchScope: $this->strictBranchScope,
                stockMode: $this->stockMode,
                createAutoBackup: $this->createAutoBackup,
            );

            $this->importResult = $result;
            unset($this->selectedBranch, $this->backups);

            Notification::make()
                ->title("Inventario de {$branch->name} actualizado")
                ->body(
                    "Creados: {$result['created_products']} | Actualizados: {$result['updated_products']} | Lotes: {$result['batches_imported']}"
                    . ($result['backup_id'] ? " | Backup #{$result['backup_id']} creado" : '')
                )
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Error durante la importación')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function createManualBackup(bool $global = false): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $branchId = ($global && $user->hasGlobalBranchAccess())
            ? null
            : ($this->resolveTargetBranch()?->id);

        try {
            $backup = app(InventoryBackupService::class)->createBackup(
                branchId: $branchId,
                userId: (int) $user->id,
                type: 'manual',
                notes: $this->backupNotes !== '' ? $this->backupNotes : null,
            );

            $this->backupNotes = '';
            unset($this->backups);

            Notification::make()
                ->title("Respaldo #{$backup->id} creado correctamente")
                ->body("{$backup->products_count} productos y {$backup->batches_count} lotes guardados.")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('No se pudo crear el respaldo')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function restoreBackup(int $backupId): void
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            Notification::make()->title('Solo el Super Admin puede restaurar respaldos')->danger()->send();

            return;
        }

        $backup = InventoryBackup::query()->find($backupId);
        if (! $backup) {
            Notification::make()->title('Respaldo no encontrado')->warning()->send();

            return;
        }

        try {
            $res = app(InventoryBackupService::class)->restoreBackup($backup, (int) $user->id);
            unset($this->backups);

            Notification::make()
                ->title("Respaldo #{$backup->id} restaurado")
                ->body(
                    "Productos: {$res['products_restored']} | Lotes: {$res['batches_restored']} (Backup previo de seguridad #{$res['safety_backup_id']})"
                )
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Error al restaurar respaldo')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    protected function loadInspectedSource(string $path, ?string $originalName): void
    {
        $inspected = app(InventoryExcelImportService::class)->inspectFile($path, $originalName);

        $this->loadedTempPath = $path;
        $this->loadedSourceName = $originalName;
        $this->headers = $inspected['headers'];
        $this->totalRows = $inspected['total_rows'];
        $this->previewRows = $inspected['preview_rows'];
        $this->columnMapping = $inspected['mapping'];
    }

    protected function syncBranchUrlFromSelected(): void
    {
        $branch = $this->resolveTargetBranch();
        $this->googleSheetUrl = (string) ($branch?->google_sheet_url ?? '');
    }

    protected function resolveTargetBranch(): ?Branch
    {
        $user = auth()->user();
        $branchId = ($user && ! $user->hasGlobalBranchAccess())
            ? (int) $user->branch_id
            : (int) $this->defaultBranchId;

        return $branchId > 0 ? Branch::query()->find($branchId) : null;
    }

    protected function resetPreview(): void
    {
        $this->loadedTempPath = null;
        $this->loadedSourceName = null;
        $this->headers = [];
        $this->columnMapping = [];
        $this->previewRows = [];
        $this->totalRows = 0;
    }
}
