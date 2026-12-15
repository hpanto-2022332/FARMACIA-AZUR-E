<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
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
        $branchId = ($user && ! $user->hasGlobalBranchAccess()) ? $user->branch_id : null;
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
                Select::make('pharmaceutical_form')
                    ->label('Forma farmacéutica')
                    ->options(Product::pharmaceuticalForms())
                    ->placeholder('Seleccionar (Tabletas, Cápsulas, Polvo/Sobres...)')
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set, Get $get, string $operation): void {
                        if (! $state) {
                            return;
                        }

                        $set('base_unit_name', Product::defaultBaseUnitForForm($state));

                        if ($operation === 'create') {
                            $set('presentations', Product::defaultPresentationsForForm($state));
                        }
                    })
                    ->helperText('Tabletas/Cápsulas precargan: Unidad, Medio Blíster, Blíster y Caja. Polvo/Sobres precargan: Sobre (Unidad) y Caja.'),
                TextInput::make('base_unit_name')
                    ->label('Unidad mínima (base)')
                    ->placeholder('Tableta, Cápsula, Sobre, Frasco...')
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
                    ->label('Casa Farmacéutica')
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
                Textarea::make('therapeutic_use')
                    ->label('Uso terapéutico (¿Para qué sirve?)')
                    ->placeholder('Ej. Alivio de dolor leve a moderado, fiebre y malestar general...')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('dosage_instructions')
                    ->label('Dosis recomendada / Posología')
                    ->placeholder('Ej. Adultos: 1 tableta cada 8 horas después de los alimentos (máx. 4 g/día).')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->label('Notas / Descripción adicional')
                    ->rows(2)
                    ->columnSpanFull(),
                Repeater::make('presentations')
                    ->relationship()
                    ->label('Presentaciones de Venta (Unidad / Medio Blíster / Blíster / Caja / Sobre)')
                    ->minItems(1)
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre presentación')
                            ->placeholder('Ej. Unidad, Medio Blíster, Blíster x10, Caja x100, Sobre')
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
                            ->visible(fn (): bool => (bool) config('pharmacy.online_store_enabled', false))
                            ->default(true),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ]),
                KeyValue::make('extra_attributes')
                    ->label('Parámetros adicionales (importados de Excel)')
                    ->keyLabel('Parámetro')
                    ->valueLabel('Valor')
                    ->columnSpanFull(),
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
                    ->searchable(['name', 'active_ingredient', 'therapeutic_use'])
                    ->sortable(),
                TextColumn::make('pharmaceutical_form')
                    ->label('Forma')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Product::pharmaceuticalForms()[$state] ?? '-')
                    ->color('primary')
                    ->toggleable(),
                TextColumn::make('therapeutic_use')
                    ->label('Uso / Indicación')
                    ->limit(40)
                    ->tooltip(fn (Product $record): ?string => $record->therapeutic_use)
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('dosage_instructions')
                    ->label('Dosis')
                    ->limit(35)
                    ->tooltip(fn (Product $record): ?string => $record->dosage_instructions)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->sortable(),
                TextColumn::make('laboratory.name')
                    ->label('Casa Farmacéutica')
                    ->placeholder('-')
                    ->toggleable(),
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
                    ->label('Casa Farmacéutica')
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
