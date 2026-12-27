<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DiscountResource\Pages\ManageDiscounts;
use App\Models\Discount;
use App\Models\InventoryBatch;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class DiscountResource extends Resource
{
    protected static ?string $model = Discount::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTag;

    protected static string | UnitEnum | null $navigationGroup = 'Ventas y Caja (POS)';

    protected static ?string $navigationLabel = 'Descuentos y Ofertas';

    protected static ?string $modelLabel = 'Descuento / Oferta';

    protected static ?string $pluralModelLabel = 'Descuentos y Ofertas';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isSuperAdmin() || $user->hasRole('supervisora'));
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return static::canCreate() ? Response::allow() : Response::deny();
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::canEdit($record) ? Response::allow() : Response::deny();
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function getEloquentQuery(): Builder
    {
        $scopedBranchId = BranchContext::activeBranchId();

        return parent::getEloquentQuery()
            ->when($scopedBranchId !== null, fn (Builder $q) => $q->where(
                fn (Builder $sub) => $sub->whereNull('branch_id')->orWhere('branch_id', $scopedBranchId)
            ));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre del descuento u oferta')
                    ->placeholder('Ej. 3 blísters x Q10, 2 Sueros x Q25, Adulto Mayor 10%')
                    ->required()
                    ->maxLength(255),
                Select::make('type')
                    ->label('Tipo de promoción')
                    ->options([
                        'percent' => 'Porcentaje (%)',
                        'fixed' => 'Monto fijo de rebaja (Q)',
                        'bundle_price' => 'Oferta / Combo por cantidad y precio fijo (ej. 3 blísters x Q10)',
                    ])
                    ->default('percent')
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                        if ($state === 'bundle_price' && $get('scope') === 'venta') {
                            $set('scope', 'producto');
                        }
                        if ($state !== 'bundle_price') {
                            $set('bundle_quantity', null);
                        }
                    }),
                TextInput::make('bundle_quantity')
                    ->label('Cantidad del combo')
                    ->placeholder('Ej. 3 (para 3 x Q10)')
                    ->numeric()
                    ->minValue(1)
                    ->visible(fn (Get $get): bool => $get('type') === 'bundle_price')
                    ->required(fn (Get $get): bool => $get('type') === 'bundle_price'),
                TextInput::make('value')
                    ->label(fn (Get $get): string => match ($get('type')) {
                        'bundle_price' => 'Precio total del combo (Q)',
                        'fixed' => 'Monto a descontar (Q)',
                        default => 'Porcentaje (%)',
                    })
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get): int => in_array($get('type'), ['fixed', 'bundle_price'], true) ? 99999 : 100)
                    ->prefix(fn (Get $get): ?string => in_array($get('type'), ['fixed', 'bundle_price'], true) ? 'Q' : null)
                    ->suffix(fn (Get $get): ?string => $get('type') === 'percent' ? '%' : null)
                    ->required(),
                Textarea::make('description')
                    ->label('Condición / instrucción para el personal')
                    ->placeholder('Ej. Elegir 3 blísters participantes por Q10.00 o combinar sabores de suero del lote indicado.')
                    ->helperText('Este texto aparecerá en Caja para que las empleadas sepan exactamente cómo aplicar la oferta o descuento.')
                    ->required()
                    ->rows(2)
                    ->columnSpanFull(),
                Select::make('branch_id')
                    ->label('Sucursal (opcional)')
                    ->relationship('branch', 'name')
                    ->default(fn (): ?int => BranchContext::activeBranchId())
                    ->placeholder('Todas las sucursales')
                    ->live()
                    ->nullable(),
                Select::make('scope')
                    ->label('Aplica a')
                    ->options(fn (Get $get): array => $get('type') === 'bundle_price'
                        ? [
                            'producto' => 'Productos / sabores específicos (elegibles en Caja)',
                            'lote' => 'Lotes específicos del inventario',
                        ]
                        : [
                            'venta' => 'Toda la venta',
                            'producto' => 'Productos / sabores específicos (elegibles en Caja)',
                            'lote' => 'Lotes específicos del inventario',
                        ])
                    ->default('venta')
                    ->required()
                    ->live(),
                Select::make('pack_type')
                    ->label('Presentación que participa (opcional)')
                    ->options(Discount::packTypeLabels())
                    ->placeholder('Cualquier presentación')
                    ->nullable()
                    ->visible(fn (Get $get): bool => $get('scope') !== 'venta')
                    ->helperText('Ejemplo: elige "Blíster" para ofertas tipo 3 blísters x Q10.'),
                Select::make('products')
                    ->label('Productos / sabores que participan')
                    ->relationship('products', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->helperText('Puedes seleccionar varios productos o sabores (ej. Suero Fresa, Suero Coco, Suero Uva) para elegirlos en Caja.')
                    ->visible(fn (Get $get): bool => $get('scope') === 'producto')
                    ->required(fn (Get $get): bool => $get('scope') === 'producto')
                    ->columnSpanFull(),
                Select::make('inventoryBatches')
                    ->label('Lotes específicos que participan')
                    ->relationship(
                        name: 'inventoryBatches',
                        titleAttribute: 'batch_number',
                        modifyQueryUsing: fn (Builder $query, Get $get) => $query
                            ->with(['product:id,name', 'branch:id,name'])
                            ->where('quantity', '>', 0)
                            ->whereDate('expiration_date', '>=', now()->toDateString())
                            ->when(filled($get('branch_id')), fn (Builder $q) => $q->where('branch_id', (int) $get('branch_id')))
                            ->orderBy('expiration_date')
                    )
                    ->getOptionLabelFromRecordUsing(fn (InventoryBatch $record): string => sprintf(
                        '%s · Lote %s · %s · Vence %s (Stock: %d u.)',
                        $record->product?->name ?? 'Producto',
                        $record->batch_number,
                        $record->branch?->name ?? 'Sucursal',
                        $record->expiration_date?->format('d/m/Y') ?? '-',
                        (int) $record->quantity
                    ))
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->helperText('Solo se listan lotes vigentes con existencias. En Caja se descontará exactamente del lote seleccionado.')
                    ->visible(fn (Get $get): bool => $get('scope') === 'lote')
                    ->required(fn (Get $get): bool => $get('scope') === 'lote')
                    ->columnSpanFull(),
                TextInput::make('min_purchase')
                    ->label('Compra mínima (opcional)')
                    ->numeric()
                    ->prefix('Q')
                    ->minValue(0)
                    ->placeholder('0.00'),
                DatePicker::make('starts_at')
                    ->label('Vigente desde (opcional)'),
                DatePicker::make('ends_at')
                    ->label('Vigente hasta (opcional)'),
                Toggle::make('is_active')
                    ->label('Activo')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Descuento')
                    ->description(fn (Discount $record): string => $record->description)
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('value')
                    ->label('Valor')
                    ->formatStateUsing(fn (Discount $record): string => $record->formatValueLabel())
                    ->badge()
                    ->color('primary'),
                TextColumn::make('scope')
                    ->label('Aplica a')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'lote' => 'Lotes específicos',
                        'producto' => 'Productos / sabores',
                        default => 'Toda la venta',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'lote' => 'warning',
                        'producto' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('min_purchase')
                    ->label('Compra mín.')
                    ->money('GTQ')
                    ->placeholder('Sin mínimo'),
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->placeholder('Todas')
                    ->badge(),
                TextColumn::make('ends_at')
                    ->label('Vence')
                    ->date('d/m/Y')
                    ->placeholder('Sin fecha'),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name'),
            ])
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDiscounts::route('/'),
        ];
    }
}
