<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InventoryMovementResource\Pages\ManageInventoryMovements;
use App\Models\InventoryMovement;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class InventoryMovementResource extends Resource
{
    protected static ?string $model = InventoryMovement::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string | UnitEnum | null $navigationGroup = 'Inventario y Kardex';

    protected static ?string $navigationLabel = 'Kardex (Movimientos)';

    protected static ?string $modelLabel = 'Movimiento de Kardex';

    protected static ?string $pluralModelLabel = 'Kardex de Inventario';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageInventory() ?? false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    /**
     * El Kardex es un libro de auditoría inmutable: no se crea, edita ni elimina manualmente.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    /**
     * Filtra el Kardex por sucursal para usuarios operativos.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['branch', 'inventoryBatch.product', 'user'])
            ->latest('created_at')
            ->latest('id');

        $scopedBranchId = BranchContext::activeBranchId();

        if ($scopedBranchId !== null) {
            $query->where('branch_id', $scopedBranchId);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Fecha y hora')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->badge(),
                TextColumn::make('inventoryBatch.product.name')
                    ->label('Medicamento')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('inventoryBatch.batch_number')
                    ->label('Lote')
                    ->badge()
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'entrada', 'traslado_entrada', 'devolucion' => 'success',
                        'salida', 'venta', 'venta_pos', 'venta_online', 'traslado_salida' => 'warning',
                        'vencido' => 'danger',
                        default => 'info',
                    }),
                TextColumn::make('quantity')
                    ->label('Cantidad')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Usuario')
                    ->searchable(),
                TextColumn::make('notes')
                    ->label('Observaciones')
                    ->wrap()
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name')
                    ->visible(fn (): bool => (auth()->user()?->hasGlobalBranchAccess() ?? false) && BranchContext::activeBranchId() === null),
                SelectFilter::make('type')
                    ->label('Tipo de movimiento')
                    ->options([
                        'entrada' => 'Entrada',
                        'salida' => 'Salida',
                        'venta' => 'Venta',
                        'venta_pos' => 'Venta POS',
                        'venta_online' => 'Venta Online',
                        'devolucion' => 'Devolución / Anulación',
                        'traslado_salida' => 'Traslado salida',
                        'traslado_entrada' => 'Traslado entrada',
                        'ajuste' => 'Ajuste',
                        'vencido' => 'Vencido',
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInventoryMovements::route('/'),
        ];
    }
}

