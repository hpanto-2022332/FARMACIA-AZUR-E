<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string | UnitEnum | null $navigationGroup = 'Catálogo Farmacéutico';

    protected static ?string $navigationLabel = 'Medicamentos y Productos';

    protected static ?string $modelLabel = 'Producto';

    protected static ?string $pluralModelLabel = 'Productos';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return auth()->user()?->canManageCatalog() ?? false;
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return static::canCreate() ? Response::allow() : Response::deny();
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->canManageCatalog() ?? false;
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::canEdit($record) ? Response::allow() : Response::deny();
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->canManageCatalog() ?? false;
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $branchId = ($user && ! $user->isSuperAdmin()) ? $user->branch_id : null;
        $today = now()->toDateString();

        return parent::getEloquentQuery()
            ->with(['category', 'laboratory', 'presentations'])
            ->withSum(['inventoryBatches as available_stock_sum' => fn (Builder $q) => $q
                ->where('expiration_date', '>=', $today)
                ->when($branchId !== null, fn (Builder $sub) => $sub->where('branch_id', $branchId)),
            ], 'quantity');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('sku')
                    ->label('SKU')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(64),
                TextInput::make('base_unit_name')
                    ->label('Unidad mínima (base)')
                    ->placeholder('Pastilla, Cápsula, Sobre, Frasco...')
                    ->default('Unidad')
                    ->required()
                    ->maxLength(50),
                TextInput::make('name')
                    ->label('Nombre comercial')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug((string) $state))),
                TextInput::make('slug')
                    ->label('Slug (URL)')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                Select::make('category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('laboratory_id')
                    ->label('Laboratorio')
                    ->relationship('laboratory', 'name')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                TextInput::make('active_ingredient')
                    ->label('Principio activo')
                    ->maxLength(255),
                TextInput::make('min_stock_alert')
                    ->label('Alerta mínimo (en unidades base)')
                    ->numeric()
                    ->minValue(0)
                    ->default(10)
                    ->required(),
                Toggle::make('requires_prescription')
                    ->label('Requiere receta médica')
                    ->default(false),
                Toggle::make('is_active')
                    ->label('Activo')
                    ->default(true),
                Textarea::make('description')
                    ->label('Descripción')
                    ->rows(2)
                    ->columnSpanFull(),
                Repeater::make('presentations')
                    ->relationship()
                    ->label('Presentaciones de Venta (Unidad / Blíster / Caja)')
                    ->minItems(1)
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre presentación')
                            ->placeholder('Ej. Unidad, Blíster x10, Caja x100')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('units_per_pack')
                            ->label('Unidades base por paquete')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->required(),
                        TextInput::make('price')
                            ->label('Precio venta')
                            ->numeric()
                            ->prefix('Q')
                            ->minValue(0)
                            ->required(),
                        TextInput::make('barcode')
                            ->label('Código de barras')
                            ->unique(ignoreRecord: true)
                            ->maxLength(64),
                        Toggle::make('is_default_pos')
                            ->label('Predeterminado POS')
                            ->default(false),
                        Toggle::make('sell_online')
                            ->label('Visible Tienda Online')
                            ->default(true),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')
                    ->label('SKU')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Medicamento')
                    ->description(fn (Product $record): ?string => $record->active_ingredient)
                    ->searchable(['name', 'active_ingredient'])
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->sortable(),
                TextColumn::make('presentations_count')
                    ->label('Presentaciones')
                    ->counts('presentations')
                    ->badge()
                    ->color('info'),
                TextColumn::make('available_stock')
                    ->label('Stock disponible')
                    ->state(fn (Product $record): int => (int) ($record->available_stock_sum ?? 0))
                    ->formatStateUsing(fn (Product $record, int $state): string => $record->formatBaseUnits($state))
                    ->badge()
                    ->color(fn (Product $record, int $state): string => $state <= $record->min_stock_alert ? 'danger' : 'success'),
                IconColumn::make('requires_prescription')
                    ->label('Receta')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name'),
                SelectFilter::make('laboratory_id')
                    ->label('Laboratorio')
                    ->relationship('laboratory', 'name'),
                TernaryFilter::make('requires_prescription')
                    ->label('Requiere receta'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProducts::route('/'),
        ];
    }
}
