<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockTransferResource\Pages\ManageStockTransfers;
use App\Models\InventoryBatch;
use App\Models\StockTransfer;
use App\Services\InventoryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class StockTransferResource extends Resource
{
    protected static ?string $model = StockTransfer::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string | UnitEnum | null $navigationGroup = 'Inventario y Kardex';

    protected static ?string $navigationLabel = 'Traslados entre Sucursales';

    protected static ?string $modelLabel = 'Traslado';

    protected static ?string $pluralModelLabel = 'Traslados entre Sucursales';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return (bool) config('pharmacy.transfers_enabled', false)
            && (auth()->user()?->canManageInventory() ?? false);
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * Los usuarios de sucursal solo ven traslados donde su sucursal es origen o destino.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['fromBranch', 'toBranch', 'requester', 'approver'])
            ->latest('created_at')
            ->latest('id');

        $user = auth()->user();

        if ($user && ! $user->hasGlobalBranchAccess()) {
            $branchId = $user->branch_id;
            $query->where(function (Builder $subQuery) use ($branchId): void {
                $subQuery->where('from_branch_id', $branchId)
                    ->orWhere('to_branch_id', $branchId);
            });
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $user = auth()->user();
        $hasGlobalAccess = $user?->hasGlobalBranchAccess() ?? false;

        return $schema
            ->components([
                Select::make('from_branch_id')
                    ->label('Sucursal origen')
                    ->relationship('fromBranch', 'name')
                    ->default($hasGlobalAccess ? null : $user?->branch_id)
                    ->disabled(! $hasGlobalAccess)
                    ->dehydrated()
                    ->live()
                    ->required(),
                Select::make('to_branch_id')
                    ->label('Sucursal destino')
                    ->relationship('toBranch', 'name')
                    ->different('from_branch_id')
                    ->required(),
                Textarea::make('notes')
                    ->label('Notas del traslado')
                    ->rows(2)
                    ->columnSpanFull(),
                Repeater::make('items')
                    ->relationship()
                    ->label('Productos y lotes a trasladar')
                    ->minItems(1)
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        Select::make('product_id')
                            ->label('Medicamento')
                            ->relationship('product', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('inventory_batch_id', null))
                            ->required(),
                        Select::make('inventory_batch_id')
                            ->label('Lote origen (FEFO)')
                            ->options(function (Get $get): array {
                                $branchId = $get('../../from_branch_id');
                                $productId = $get('product_id');

                                if (! $branchId || ! $productId) {
                                    return [];
                                }

                                return InventoryBatch::query()
                                    ->where('branch_id', $branchId)
                                    ->where('product_id', $productId)
                                    ->where('quantity', '>', 0)
                                    ->fefo()
                                    ->get()
                                    ->mapWithKeys(fn (InventoryBatch $batch): array => [
                                        $batch->id => "Lote {$batch->batch_number} (Vence: {$batch->expiration_date->format('d/m/Y')} - Disp: {$batch->quantity})",
                                    ])
                                    ->all();
                            })
                            ->required(),
                        TextInput::make('quantity')
                            ->label('Cantidad')
                            ->numeric()
                            ->minValue(1)
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('fromBranch.name')
                    ->label('Origen')
                    ->badge(),
                TextColumn::make('toBranch.name')
                    ->label('Destino')
                    ->badge()
                    ->color('info'),
                TextColumn::make('requester.name')
                    ->label('Solicitado por'),
                TextColumn::make('approver.name')
                    ->label('Despachado por')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pendiente' => 'warning',
                        'en_transito' => 'info',
                        'recibido' => 'success',
                        default => 'danger',
                    }),
                TextColumn::make('items_count')
                    ->label('Ítems')
                    ->counts('items')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'pendiente' => 'Pendiente',
                        'en_transito' => 'En tránsito',
                        'recibido' => 'Recibido',
                        'cancelado' => 'Cancelado',
                    ]),
            ])
            ->recordActions([
                Action::make('despachar')
                    ->label('Despachar (Salida)')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('info')
                    ->requiresConfirmation()
                    ->visible(function (StockTransfer $record): bool {
                        $user = auth()->user();

                        return $record->status === 'pendiente'
                            && $user !== null
                            && ($user->hasGlobalBranchAccess() || (int) $user->branch_id === (int) $record->from_branch_id);
                    })
                    ->action(function (StockTransfer $record): void {
                        try {
                            app(InventoryService::class)->sendTransfer($record, (int) auth()->id());

                            Notification::make()
                                ->title('Traslado despachado y descontado de origen')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Error al despachar traslado')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('recibir')
                    ->label('Recibir (Entrada)')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(function (StockTransfer $record): bool {
                        $user = auth()->user();

                        return $record->status === 'en_transito'
                            && $user !== null
                            && ($user->hasGlobalBranchAccess() || (int) $user->branch_id === (int) $record->to_branch_id);
                    })
                    ->action(function (StockTransfer $record): void {
                        try {
                            app(InventoryService::class)->receiveTransfer($record, (int) auth()->id());

                            Notification::make()
                                ->title('Traslado recibido e ingresado al inventario de destino')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Error al recibir traslado')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('cancelar')
                    ->label('Cancelar')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (StockTransfer $record): bool => $record->status === 'pendiente')
                    ->action(function (StockTransfer $record): void {
                        $record->update(['status' => 'cancelado']);

                        Notification::make()
                            ->title('Traslado cancelado')
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStockTransfers::route('/'),
        ];
    }
}

