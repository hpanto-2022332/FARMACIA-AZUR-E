<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InventoryBatchResource\Pages\ManageInventoryBatches;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Services\InventoryService;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnitEnum;

class InventoryBatchResource extends Resource
{
    protected static ?string $model = InventoryBatch::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClock;

    protected static string | UnitEnum | null $navigationGroup = 'Inventario y Kardex';

    protected static ?string $navigationLabel = 'Lotes y Vencimientos (FEFO)';

    protected static ?string $modelLabel = 'Lote';

    protected static ?string $pluralModelLabel = 'Lotes de Inventario';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageInventory() ?? false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $user !== null
            && static::canViewAny()
            && $record instanceof InventoryBatch
            && $user->canAccessBranch((int) $record->branch_id);
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }

    /**
     * Aplica ordenamiento FEFO por defecto y restringe la vista por sucursal para empleados operativos.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['branch', 'product.presentations', 'product.branchProducts.branch'])
            ->fefo();

        $scopedBranchId = BranchContext::activeBranchId();

        if ($scopedBranchId !== null) {
            $query->where('branch_id', $scopedBranchId);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $user = auth()->user();
        $hasGlobalAccess = $user?->hasGlobalBranchAccess() ?? false;
        $scopedBranchId = BranchContext::activeBranchId($user);

        return $schema
            ->components([
                TextInput::make('barcode_scan')
                    ->label('Escanear código de barras o SKU (opcional)')
                    ->placeholder('Pistolea el código de la caja, blíster o unidad...')
                    ->hiddenOn('edit')
                    ->dehydrated(false)
                    ->live(onBlur: true)
                    ->extraInputAttributes([
                        'onkeydown' => "if(event.key==='Enter'){event.preventDefault(); event.target.blur();}",
                    ])
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $code = trim((string) $state);
                        if ($code === '') {
                            return;
                        }

                        $user = auth()->user();
                        $isGlobal = $user?->hasGlobalBranchAccess() ?? false;

                        $presentation = ProductPresentation::query()
                            ->where('is_active', true)
                            ->where('barcode', $code)
                            ->when(! $isGlobal && $user?->branch_id, fn (Builder $q) => $q->whereHas(
                                'product',
                                fn (Builder $pq) => $pq->forBranch((int) $user->branch_id)
                            ))
                            ->first();

                        if ($presentation) {
                            $set('product_id', $presentation->product_id);
                            $set('product_presentation_id', $presentation->id);
                            $set('barcode_scan', '');

                            Notification::make()
                                ->title("Detectado: {$presentation->product?->name} ({$presentation->name})")
                                ->success()
                                ->send();

                            return;
                        }

                        $product = Product::query()
                            ->where(function (Builder $q) use ($code): void {
                                $q->where('barcode', $code)->orWhere('sku', $code);
                            })
                            ->when(! $isGlobal && $user?->branch_id, fn (Builder $q) => $q->forBranch((int) $user->branch_id))
                            ->first();

                        if ($product) {
                            $set('product_id', $product->id);
                            $set('product_presentation_id', null);
                            $set('barcode_scan', '');

                            Notification::make()
                                ->title("Producto detectado: {$product->name}")
                                ->success()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title("Código no encontrado ({$code})")
                            ->warning()
                            ->send();
                    })
                    ->columnSpanFull(),
                Select::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name')
                    ->default($scopedBranchId)
                    ->placeholder('Elige la sucursal')
                    ->disabled(! $hasGlobalAccess)
                    ->dehydrated()
                    ->required(),
                Select::make('product_id')
                    ->label('Medicamento / Producto')
                    ->relationship(
                        name: 'product',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $scopedBranchId !== null
                            ? $query->forBranch($scopedBranchId)
                            : $query
                    )
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required(),
                Select::make('product_presentation_id')
                    ->label('Presentación de ingreso (conversión automática)')
                    ->options(function (Get $get): array {
                        $productId = $get('product_id');
                        if (! $productId) {
                            return [];
                        }

                        return ProductPresentation::query()
                            ->where('product_id', $productId)
                            ->where('is_active', true)
                            ->orderBy('units_per_pack')
                            ->get()
                            ->mapWithKeys(fn (ProductPresentation $pres): array => [
                                $pres->id => "{$pres->name} ({$pres->units_per_pack} u. base)",
                            ])
                            ->all();
                    })
                    ->placeholder('Unidad base (1x)')
                    ->hiddenOn('edit')
                    ->helperText('Ej: si elige "Caja x100" e ingresa 5, el sistema sumará 500 unidades base.'),
                TextInput::make('batch_number')
                    ->label('Número de lote')
                    ->required()
                    ->maxLength(100),
                DatePicker::make('expiration_date')
                    ->label('Fecha de vencimiento')
                    ->required(),
                TextInput::make('quantity')
                    ->label(fn (string $operation): string => $operation === 'edit' ? 'Existencia actual (unidades base)' : 'Cantidad a ingresar')
                    ->numeric()
                    ->minValue(fn (string $operation): int => $operation === 'edit' ? 0 : 1)
                    ->required()
                    ->helperText('Si cambias la existencia al editar, el sistema registrará automáticamente la diferencia en el Kardex como ajuste.'),
                TextInput::make('adjustment_reason')
                    ->label('Motivo de corrección (si cambias la cantidad)')
                    ->placeholder('Ej. Error de conteo: vinieron 6 en vez de 7')
                    ->visibleOn('edit')
                    ->dehydrated(true)
                    ->maxLength(255),
                TextInput::make('cost_price')
                    ->label('Costo (del paquete elegido o unidad base)')
                    ->numeric()
                    ->prefix('Q')
                    ->minValue(0)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->badge()
                    ->sortable(),
                TextColumn::make('product.name')
                    ->label('Medicamento')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('shelf_location')
                    ->label('Ubicación')
                    ->state(fn (InventoryBatch $record): ?string => $record->product?->shelfLocationForBranch($record->branch_id))
                    ->badge()
                    ->color('info')
                    ->placeholder('-'),
                TextColumn::make('batch_number')
                    ->label('Lote')
                    ->badge()
                    ->searchable(),
                TextColumn::make('expiration_date')
                    ->label('Vencimiento')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('expiration_status')
                    ->label('Alerta vencimiento')
                    ->state(function (InventoryBatch $record): string {
                        $settings = app(\App\Services\SystemSettingsService::class);
                        $dCrit = max(1, $settings->getInt('expiry_days_critical', 30));
                        $dWarn = max($dCrit + 1, $settings->getInt('expiry_days_warning', 60));
                        $dNotice = max($dWarn + 1, $settings->getInt('expiry_days_notice', 90));

                        $days = (int) now()->startOfDay()->diffInDays($record->expiration_date->startOfDay(), false);

                        if ($days < 0) {
                            return 'Vencido';
                        }
                        if ($days <= $dCrit) {
                            return "Crítico (≤ {$dCrit} días)";
                        }
                        if ($days <= $dWarn) {
                            return "Alerta (≤ {$dWarn} días)";
                        }
                        if ($days <= $dNotice) {
                            return "Próximo (≤ {$dNotice} días)";
                        }

                        return 'Vigente';
                    })
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        $state === 'Vencido', str_starts_with($state, 'Crítico') => 'danger',
                        str_starts_with($state, 'Alerta') => 'warning',
                        str_starts_with($state, 'Próximo') => 'info',
                        default => 'success',
                    }),
                TextColumn::make('quantity')
                    ->label('Stock lote (desglose)')
                    ->formatStateUsing(fn (InventoryBatch $record, int $state): string => $record->product?->formatBaseUnits($state) ?? (string) $state)
                    ->badge()
                    ->color(function (InventoryBatch $record): string {
                        $minAlert = $record->product?->min_stock_alert ?? 10;

                        return $record->quantity <= $minAlert ? 'danger' : 'success';
                    })
                    ->sortable(),
                TextColumn::make('cost_price')
                    ->label('Costo unit. base')
                    ->formatStateUsing(fn ($state): string => 'Q' . number_format((float) $state, 4))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name')
                    ->visible(fn (): bool => (auth()->user()?->hasGlobalBranchAccess() ?? false) && BranchContext::activeBranchId() === null),
                SelectFilter::make('expiration_window')
                    ->label('Alerta de vencimiento')
                    ->options([
                        'vencido' => 'Vencidos',
                        '30' => 'Próximos 30 días',
                        '60' => 'Próximos 60 días',
                        '90' => 'Próximos 90 días',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        $today = now()->toDateString();

                        if ($value === 'vencido') {
                            return $query->whereDate('expiration_date', '<', $today);
                        }

                        return $query
                            ->whereDate('expiration_date', '>=', $today)
                            ->whereDate('expiration_date', '<=', now()->addDays((int) $value)->toDateString());
                    }),
                Filter::make('low_stock')
                    ->label('Stock bajo')
                    ->query(function (Builder $query): Builder {
                        return $query->whereColumn(
                            'quantity',
                            '<=',
                            DB::raw('(select min_stock_alert from products where products.id = inventory_batches.product_id)')
                        );
                    }),
            ])
            ->recordActions([
                Action::make('registrar_movimiento')
                    ->label('Movimiento / Ajuste')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->color('primary')
                    ->schema([
                        Select::make('type')
                            ->label('Tipo de movimiento')
                            ->options([
                                'entrada' => 'Entrada (+)',
                                'salida' => 'Salida (-)',
                                'venta_pos' => 'Venta POS (-)',
                                'ajuste' => 'Ajuste (+/-)',
                                'vencido' => 'Baja por vencimiento (-)',
                            ])
                            ->required(),
                        TextInput::make('quantity')
                            ->label('Cantidad (unidades base)')
                            ->numeric()
                            ->required()
                            ->helperText('Para ajuste negativo ingrese un número negativo (ej. -2). Para salida/venta/vencido ingrese cantidad positiva.'),
                        Textarea::make('notes')
                            ->label('Motivo u observación')
                            ->required()
                            ->rows(2),
                    ])
                    ->visible(fn (InventoryBatch $record): bool => auth()->user()?->canAccessBranch((int) $record->branch_id) ?? false)
                    ->action(function (InventoryBatch $record, array $data): void {
                        try {
                            app(InventoryService::class)->adjustBatchStock(
                                batchId: $record->id,
                                deltaQuantity: (int) $data['quantity'],
                                type: $data['type'],
                                userId: (int) auth()->id(),
                                notes: $data['notes'],
                            );

                            Notification::make()
                                ->title('Movimiento registrado en Kardex')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('No se pudo registrar el movimiento')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make()
                    ->label('Editar')
                    ->using(function (InventoryBatch $record, array $data): InventoryBatch {
                        $user = auth()->user();
                        if (! $user || ! $user->canAccessBranch((int) $record->branch_id)) {
                            abort(403, 'No tienes permiso para editar lotes de otra sucursal.');
                        }

                        if (! $user->hasGlobalBranchAccess()) {
                            $data['branch_id'] = (int) $record->branch_id;
                        }

                        $newQty = (int) ($data['quantity'] ?? $record->quantity);
                        $reason = trim((string) ($data['adjustment_reason'] ?? '')) ?: 'Corrección manual desde Lotes y Vencimientos';
                        unset($data['quantity'], $data['adjustment_reason']);

                        $record->update($data);

                        if ($newQty !== (int) $record->quantity) {
                            app(InventoryService::class)->setBatchExactStock(
                                batchId: (int) $record->id,
                                boxes: 0,
                                blisters: 0,
                                units: $newQty,
                                userId: (int) auth()->id(),
                                reason: $reason,
                            );
                        }

                        return $record->fresh();
                    }),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar lote de inventario')
                    ->modalDescription('Solo se puede eliminar un lote si no tiene ventas, devoluciones ni traslados registrados en Kardex.')
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->action(function (InventoryBatch $record): void {
                        try {
                            app(InventoryService::class)->deleteInventoryBatchAsAdmin($record);

                            Notification::make()
                                ->title('Lote eliminado correctamente')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('No se pudo eliminar el lote')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Eliminar seleccionados')
                        ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                        ->requiresConfirmation()
                        ->modalHeading('Eliminar lotes seleccionados')
                        ->modalDescription('Los lotes con ventas, devoluciones o traslados registrados se omitirán automáticamente para proteger la auditoría.')
                        ->modalSubmitActionLabel('Sí, eliminar')
                        ->action(function (Collection $records): void {
                            $deleted = 0;
                            $skipped = 0;
                            $service = app(InventoryService::class);

                            foreach ($records as $record) {
                                try {
                                    $service->deleteInventoryBatchAsAdmin($record);
                                    $deleted++;
                                } catch (Throwable) {
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->title("Lotes eliminados: {$deleted} | Omitidos por historial: {$skipped}")
                                ->color($skipped > 0 ? 'warning' : 'success')
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInventoryBatches::route('/'),
        ];
    }
}
