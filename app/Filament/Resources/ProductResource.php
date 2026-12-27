<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\Laboratory;
use App\Models\Product;
use App\Services\InventoryService;
use App\Services\SystemSettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;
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

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageCatalog() ?? false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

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
        $user = auth()->user();
        if (! $user || ! $user->canManageCatalog()) {
            return false;
        }

        if ($user->hasGlobalBranchAccess()) {
            return true;
        }

        return $user->branch_id !== null
            && $record instanceof Product
            && $record->belongsToBranch((int) $user->branch_id);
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

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $isGlobal = $user?->hasGlobalBranchAccess() ?? false;
        $branchId = ($user && ! $isGlobal) ? $user->branch_id : null;
        $today = now()->toDateString();

        $query = parent::getEloquentQuery()
            ->with(['category', 'laboratory', 'presentations', 'branchProducts.branch']);

        if (! $isGlobal && $branchId !== null) {
            $query
                ->where(function (Builder $q) use ($branchId): void {
                    $q->whereHas('branchProducts', fn (Builder $bp) => $bp->where('branch_id', $branchId))
                        ->orWhereHas('inventoryBatches', fn (Builder $ib) => $ib->where('branch_id', $branchId));
                })
                ->withSum(['inventoryBatches as available_stock_sum' => fn (Builder $q) => $q
                    ->where('expiration_date', '>=', $today)
                    ->where('branch_id', $branchId),
                ], 'quantity');
        } else {
            $branches = Branch::query()->where('is_active', true)->orderBy('id')->get();
            foreach ($branches as $branch) {
                $alias = 'stock_branch_' . $branch->id;
                $query->withSum(['inventoryBatches as ' . $alias => fn (Builder $q) => $q
                    ->where('expiration_date', '>=', $today)
                    ->where('branch_id', $branch->id),
                ], 'quantity');
            }

            $query->withSum(['inventoryBatches as available_stock_sum' => fn (Builder $q) => $q
                ->where('expiration_date', '>=', $today),
            ], 'quantity');
        }

        return $query;
    }

    /**
     * Opciones de sucursal visibles para el usuario actual.
     *
     * @return array<int, string>
     */
    public static function branchOptionsForUser(): array
    {
        $user = auth()->user();

        return Branch::query()
            ->where('is_active', true)
            ->when($user && ! $user->hasGlobalBranchAccess(), fn (Builder $q) => $q->whereKey($user->branch_id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Recalcula unidades por caja y sincroniza las presentaciones con el empaque capturado.
     */
    protected static function applyPackaging(Set $set, Get $get, string $operation): void
    {
        $form = (string) $get('pharmaceutical_form');
        $usesBlisters = Product::usesBlisters($form);
        $perBlister = $usesBlisters ? (int) $get('units_per_blister') : 0;
        $perBox = (int) $get('units_per_box');

        if ($usesBlisters && $perBlister > 0 && (int) $get('blisters_per_box') > 0) {
            $perBox = $perBlister * (int) $get('blisters_per_box');
            $set('units_per_box', $perBox);
        }

        if (! $usesBlisters && $get('alert_unit') === 'blister') {
            $set('alert_unit', 'unidad');
        }

        $items = $get('presentations') ?? [];

        if ($operation === 'create') {
            $set('presentations', Product::presentationsFromPackaging($form, $perBlister, $perBox, $items));

            return;
        }

        foreach ($items as $key => $item) {
            $units = match ($item['pack_type'] ?? 'otro') {
                'blister' => $perBlister,
                'medio_blister' => intdiv($perBlister, 2),
                'caja' => $perBox,
                default => 0,
            };

            if ($units > 0) {
                $set("presentations.{$key}.units_per_pack", $units);
            }
        }
    }

    public static function form(Schema $schema): Schema
    {
        $settings = app(SystemSettingsService::class);
        $defPerBlister = max(1, $settings->getInt('default_units_per_blister', 10));
        $defBlistersBox = max(1, $settings->getInt('default_blisters_per_box', 10));
        $defSobresBox = max(1, $settings->getInt('default_sobres_per_box', 12));
        $defAlertQty = max(0, $settings->getInt('default_alert_quantity', 10));
        $defAlertUnit = (string) $settings->get('default_alert_unit', 'unidad');

        return $schema
            ->components([
                FileUpload::make('image_path')
                    ->label('Foto del medicamento (opcional)')
                    ->image()
                    ->disk('public')
                    ->directory('products')
                    ->visibility('public')
                    ->imageResizeMode('contain')
                    ->imageResizeTargetWidth(600)
                    ->imageResizeTargetHeight(600)
                    ->maxSize(3072)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->helperText('Opcional. Se mostrará en la lista y al buscar el producto en Caja.')
                    ->columnSpanFull(),
                TextInput::make('name')
                    ->label('Nombre del medicamento')
                    ->placeholder('Ej. Acetaminofén 500mg, Suero Oral Electrolit...')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug((string) $state))),
                Select::make('pharmaceutical_form')
                    ->label('¿Qué tipo de producto es? (Paso importante)')
                    ->options(Product::pharmaceuticalForms())
                    ->placeholder('Elige primero: Tabletas, Suero, Jarabe, Sobres...')
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set, Get $get, string $operation) use ($defPerBlister, $defBlistersBox, $defSobresBox): void {
                        if (! $state) {
                            return;
                        }

                        $set('base_unit_name', Product::defaultBaseUnitForForm($state));

                        if ($operation === 'create') {
                            if (Product::usesBlisters($state)) {
                                $set('units_per_blister', $defPerBlister);
                                $set('blisters_per_box', $defBlistersBox);
                                $set('units_per_box', $defPerBlister * $defBlistersBox);
                                $set('has_box_pack', true);
                            } elseif ($state === 'polvo_sobre') {
                                $set('units_per_blister', null);
                                $set('blisters_per_box', null);
                                $set('units_per_box', $defSobresBox);
                                $set('has_box_pack', true);
                                if ($get('alert_unit') === 'blister') {
                                    $set('alert_unit', 'unidad');
                                }
                            } else {
                                // Suero, jarabe, crema, gotas, inyectable, otro -> sin blísters ni caja obligatoria
                                $set('units_per_blister', null);
                                $set('blisters_per_box', null);
                                $set('units_per_box', null);
                                $set('has_box_pack', false);
                                $set('initial_blisters', 0);
                                $set('initial_boxes', 0);
                                $set('alert_unit', 'unidad');
                            }

                            static::applyPackaging($set, $get, $operation);
                        }
                    })
                    ->helperText('El formulario solo te mostrará las opciones que aplican (por ejemplo, si eliges Suero o Jarabe no aparecerán blísters).'),
                Select::make('category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Nombre de la categoría')
                            ->placeholder('Ej. Analgésicos, Sueros, Vitaminas...')
                            ->required()
                            ->maxLength(255),
                        Select::make('parent_id')
                            ->label('Categoría padre (opcional)')
                            ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ])
                    ->createOptionAction(fn (Action $action): Action => $action
                        ->label('Nueva Categoría')
                        ->tooltip('Crear una nueva categoría sin salir de aquí')
                        ->modalHeading('Nueva Categoría')
                        ->modalSubmitActionLabel('Guardar categoría'))
                    ->editOptionForm([
                        TextInput::make('name')
                            ->label('Nombre de la categoría')
                            ->required()
                            ->maxLength(255),
                        Select::make('parent_id')
                            ->label('Categoría padre (opcional)')
                            ->options(fn (?Model $record): array => Category::query()
                                ->when($record, fn (Builder $q) => $q->whereKeyNot($record->id))
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ])
                    ->editOptionAction(fn (Action $action): Action => $action
                        ->label('Editar Categoría')
                        ->tooltip('Editar la categoría seleccionada')
                        ->modalHeading('Editar Categoría')
                        ->modalSubmitActionLabel('Actualizar categoría')),
                Select::make('laboratory_id')
                    ->label('Casa Farmacéutica')
                    ->relationship('laboratory', 'name')
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Nombre de la casa farmacéutica')
                            ->placeholder('Ej. Bayer, MK, Cofasa...')
                            ->required()
                            ->unique(table: 'laboratories', column: 'name')
                            ->maxLength(255),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ])
                    ->createOptionAction(fn (Action $action): Action => $action
                        ->label('Nueva Casa Farmacéutica')
                        ->tooltip('Crear una nueva casa farmacéutica sin salir de aquí')
                        ->modalHeading('Nueva Casa Farmacéutica')
                        ->modalSubmitActionLabel('Guardar casa farmacéutica'))
                    ->editOptionForm([
                        TextInput::make('name')
                            ->label('Nombre de la casa farmacéutica')
                            ->required()
                            ->unique(table: 'laboratories', column: 'name', ignoreRecord: true)
                            ->maxLength(255),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ])
                    ->editOptionAction(fn (Action $action): Action => $action
                        ->label('Editar Casa Farmacéutica')
                        ->tooltip('Editar la casa farmacéutica seleccionada')
                        ->modalHeading('Editar Casa Farmacéutica')
                        ->modalSubmitActionLabel('Actualizar casa farmacéutica')),
                TextInput::make('active_ingredient')
                    ->label('Principio activo (opcional)')
                    ->placeholder('Ej. Acetaminofén, Ibuprofeno...')
                    ->maxLength(255),
                TextInput::make('shelf_location')
                    ->label('Ubicación / Estantería')
                    ->placeholder('Ej. I1, A8, D1, L2')
                    ->maxLength(100)
                    ->helperText('Estante o lugar donde se guarda (se ve en Productos y en Caja).'),
                TextInput::make('base_unit_name')
                    ->label('¿Cómo se cuenta por unidad?')
                    ->placeholder('Tableta, Cápsula, Sobre, Frasco...')
                    ->default('Unidad')
                    ->required()
                    ->maxLength(50),
                TextInput::make('sku')
                    ->label('Código interno (opcional)')
                    ->placeholder('Déjalo vacío para generarlo solo')
                    ->unique(ignoreRecord: true)
                    ->maxLength(64),
                Toggle::make('requires_prescription')
                    ->label('Requiere receta médica')
                    ->default(false),
                Toggle::make('is_active')
                    ->label('Activo (visible para vender)')
                    ->default(true),
                Section::make('Empaque y conversiones (solo lo que aplica a este producto)')
                    ->description(fn (Get $get): string => match (true) {
                        Product::usesBlisters($get('pharmaceutical_form')) => 'Indica cuántas pastillas/cápsulas trae 1 blíster y cuántos blísters trae 1 caja. El sistema convierte solo al vender y al contar.',
                        $get('pharmaceutical_form') === 'polvo_sobre' => 'Indica cuántos sobres trae 1 caja (si no vendes por caja, puedes dejarlo vacío).',
                        default => 'Este tipo de producto se vende por unidad (frasco, tubo, ampolla o bolsa). Solo activa el interruptor si también manejas cajas cerradas.',
                    })
                    ->visible(fn (Get $get): bool => filled($get('pharmaceutical_form')))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('units_per_blister')
                            ->label('Unidades por blíster')
                            ->placeholder('Ej. 10 o 20')
                            ->numeric()
                            ->minValue(1)
                            ->visible(fn (Get $get): bool => Product::usesBlisters($get('pharmaceutical_form')))
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get, string $operation) => static::applyPackaging($set, $get, $operation)),
                        TextInput::make('blisters_per_box')
                            ->label('Blísters por caja')
                            ->placeholder('Ej. 4 o 10')
                            ->numeric()
                            ->minValue(1)
                            ->visible(fn (Get $get): bool => Product::usesBlisters($get('pharmaceutical_form')))
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get, string $operation) => static::applyPackaging($set, $get, $operation)),
                        Toggle::make('has_box_pack')
                            ->label('¿También se maneja por caja cerrada?')
                            ->default(fn (?Product $record): bool => (int) ($record?->units_per_box ?? 0) > 1)
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(function (bool $state, Set $set, Get $get, string $operation): void {
                                if (! $state) {
                                    $set('units_per_box', null);
                                    $set('initial_boxes', 0);
                                    if ($get('alert_unit') === 'caja') {
                                        $set('alert_unit', 'unidad');
                                    }
                                }
                                static::applyPackaging($set, $get, $operation);
                            })
                            ->visible(fn (Get $get): bool => filled($get('pharmaceutical_form')) && ! Product::usesBoxByDefault($get('pharmaceutical_form'))),
                        TextInput::make('units_per_box')
                            ->label(fn (Get $get): string => $get('pharmaceutical_form') === 'polvo_sobre' ? 'Sobres por caja' : 'Unidades por caja')
                            ->placeholder('Ej. 12 o 100')
                            ->numeric()
                            ->minValue(1)
                            ->visible(fn (Get $get): bool => Product::usesBoxByDefault($get('pharmaceutical_form')) || (bool) $get('has_box_pack'))
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get, string $operation) => static::applyPackaging($set, $get, $operation))
                            ->helperText(function (Get $get): string {
                                $perBlister = (int) $get('units_per_blister');
                                $perBox = (int) $get('units_per_box');

                                if ($perBox <= 0) {
                                    return 'Se calcula solo si llenas unidades por blíster y blísters por caja.';
                                }

                                return (Product::usesBlisters($get('pharmaceutical_form')) && $perBlister > 0)
                                    ? '1 Caja = ' . intdiv($perBox, max(1, $perBlister)) . " blísters = {$perBox} unidades"
                                    : "1 Caja = {$perBox} unidades";
                            }),
                    ]),
                Section::make('Alerta de stock bajo (¿cuándo quieres que te avise?)')
                    ->description('Define desde qué cantidad mínima el sistema mostrará una alerta en Inicio.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('alert_quantity')
                            ->label('Avisar cuando queden igual o menos de')
                            ->numeric()
                            ->minValue(0)
                            ->default($defAlertQty)
                            ->required()
                            ->live(onBlur: true),
                        Select::make('alert_unit')
                            ->label('Contado en')
                            ->options(fn (Get $get): array => Product::alertUnitsForForm($get('pharmaceutical_form'), (int) $get('units_per_box')))
                            ->default($defAlertUnit)
                            ->required()
                            ->live()
                            ->helperText(function (Get $get): string {
                                $unit = (string) $get('alert_unit');
                                $perUnit = match ($unit) {
                                    'blister' => max(1, (int) $get('units_per_blister')),
                                    'caja' => max(1, (int) $get('units_per_box')),
                                    default => 1,
                                };

                                return 'Equivale a ' . ((int) $get('alert_quantity') * $perUnit) . ' ' . mb_strtolower((string) ($get('base_unit_name') ?: 'unidades')) . '(s).';
                            }),
                    ]),
                Section::make('Existencias iniciales (cantidad que tienes hoy)')
                    ->description('Ingresa cuánto stock hay al guardar este medicamento. Más adelante podrás sumar más con el botón "Ingresar existencias".')
                    ->columnSpanFull()
                    ->columns(3)
                    ->visibleOn('create')
                    ->schema([
                        Select::make('initial_branch_id')
                            ->label('Sucursal donde ingresa')
                            ->options(fn (): array => static::branchOptionsForUser())
                            ->default(fn (): ?int => auth()->user()?->hasGlobalBranchAccess()
                                ? null
                                : auth()->user()?->branch_id)
                            ->disabled(fn (): bool => ! (auth()->user()?->hasGlobalBranchAccess() ?? false))
                            ->dehydrated()
                            ->required()
                            ->placeholder('Elige la sucursal (Sumpango o Guatemala)'),
                        TextInput::make('initial_boxes')
                            ->label('Cajas')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (Get $get): bool => Product::usesBoxByDefault($get('pharmaceutical_form')) || (bool) $get('has_box_pack') || (int) $get('units_per_box') > 1)
                            ->live(onBlur: true),
                        TextInput::make('initial_blisters')
                            ->label('Blísters sueltos')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (Get $get): bool => Product::usesBlisters($get('pharmaceutical_form')))
                            ->live(onBlur: true),
                        TextInput::make('initial_units')
                            ->label(fn (Get $get): string => match (true) {
                                Product::usesBlisters($get('pharmaceutical_form')) => 'Pastillas / cápsulas sueltas',
                                $get('pharmaceutical_form') === 'polvo_sobre' => 'Sobres sueltos',
                                default => 'Cantidad (' . ($get('base_unit_name') ?: 'Unidades') . ')',
                            })
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->live(onBlur: true)
                            ->helperText(function (Get $get): string {
                                $boxes = (Product::usesBoxByDefault($get('pharmaceutical_form')) || (bool) $get('has_box_pack') || (int) $get('units_per_box') > 1)
                                    ? max(0, (int) $get('initial_boxes'))
                                    : 0;
                                $blisters = Product::usesBlisters($get('pharmaceutical_form'))
                                    ? max(0, (int) $get('initial_blisters'))
                                    : 0;
                                $units = max(0, (int) $get('initial_units'));
                                $perBox = max(1, (int) $get('units_per_box'));
                                $perBlister = max(1, (int) $get('units_per_blister'));
                                $total = ($boxes * $perBox) + ($blisters * $perBlister) + $units;

                                return "Total a ingresar: {$total} " . mb_strtolower((string) ($get('base_unit_name') ?: 'unidades')) . '(s).';
                            }),
                        TextInput::make('initial_batch_number')
                            ->label('Número de lote (opcional)')
                            ->placeholder('Ej. LOTE-2027A')
                            ->maxLength(100),
                        DatePicker::make('initial_expiration_date')
                            ->label('Fecha de vencimiento')
                            ->default(fn () => now()->addYear()->toDateString()),
                        TextInput::make('initial_cost_price')
                            ->label('Costo por unidad (opcional)')
                            ->numeric()
                            ->prefix('Q')
                            ->minValue(0)
                            ->default(0),
                    ]),
                Textarea::make('therapeutic_use')
                    ->label('¿Para qué sirve? (uso terapéutico)')
                    ->placeholder('Ej. Alivio de dolor leve a moderado, fiebre y malestar general...')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('dosage_instructions')
                    ->label('Dosis recomendada / cómo se toma')
                    ->placeholder('Ej. Adultos: 1 tableta cada 8 horas después de los alimentos.')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->label('Notas adicionales (opcional)')
                    ->rows(2)
                    ->columnSpanFull(),
                Repeater::make('presentations')
                    ->relationship()
                    ->label('Presentaciones y Precios de Venta')
                    ->helperText('Guía: Aquí pones el precio de venta de cada forma en que entregas el producto en Caja.')
                    ->addActionLabel('Agregar presentación')
                    ->addAction(fn (Action $action): Action => $action->color('primary')->outlined(false)->icon(Heroicon::OutlinedPlusCircle))
                    ->minItems(1)
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre de venta')
                            ->placeholder('Ej. Frasco, Unidad, Blíster, Caja, Sobre')
                            ->required()
                            ->maxLength(100),
                        Select::make('pack_type')
                            ->label('Tipo de empaque')
                            ->options(fn (Get $get): array => Product::packTypesForForm($get('../../pharmaceutical_form')))
                            ->default('unidad')
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                                $perBlister = (int) $get('../../units_per_blister');
                                $perBox = (int) $get('../../units_per_box');

                                $units = match ($state) {
                                    'unidad' => 1,
                                    'blister' => $perBlister,
                                    'medio_blister' => intdiv($perBlister, 2),
                                    'caja' => $perBox,
                                    default => 0,
                                };

                                if ($units > 0) {
                                    $set('units_per_pack', $units);
                                }
                            }),
                        TextInput::make('units_per_pack')
                            ->label('Cuántas unidades descuenta')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->readOnly(fn (Get $get): bool => match ($get('pack_type')) {
                                'blister', 'medio_blister' => (int) $get('../../units_per_blister') > 0,
                                'caja' => (int) $get('../../units_per_box') > 0,
                                default => false,
                            })
                            ->required(),
                        TextInput::make('price')
                            ->label('Precio de venta')
                            ->numeric()
                            ->prefix('Q')
                            ->minValue(0)
                            ->required(),
                        TextInput::make('barcode')
                            ->label('Código de barras (opcional)')
                            ->unique(ignoreRecord: true)
                            ->maxLength(64),
                        Toggle::make('is_default_pos')
                            ->label('Principal en Caja')
                            ->default(false),
                        Toggle::make('sell_online')
                            ->label('Visible Tienda Online')
                            ->visible(fn (): bool => (bool) config('pharmacy.online_store_enabled', false))
                            ->default(true),
                        Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ]),
                Section::make('Parámetros adicionales (avanzado — opcional)')
                    ->collapsed()
                    ->columnSpanFull()
                    ->schema([
                        KeyValue::make('extra_attributes')
                            ->label('Datos extra')
                            ->keyLabel('Parámetro')
                            ->valueLabel('Valor'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $isGlobal = auth()->user()?->hasGlobalBranchAccess() ?? false;
        $activeBranches = $isGlobal
            ? Branch::query()->where('is_active', true)->orderBy('id')->get()
            : collect();

        $stockColumns = [];
        if ($isGlobal && $activeBranches->isNotEmpty()) {
            foreach ($activeBranches as $branch) {
                $alias = 'stock_branch_' . $branch->id;
                $shortName = str_replace('Sucursal ', '', $branch->name);
                $stockColumns[] = TextColumn::make($alias)
                    ->label("Stock {$shortName}")
                    ->state(fn (Product $record): int => (int) ($record->{$alias} ?? 0))
                    ->formatStateUsing(fn (Product $record, int $state): string => $record->formatBaseUnits($state))
                    ->badge()
                    ->color(fn (Product $record, int $state): string => $state <= 0 ? 'gray' : ($state <= $record->min_stock_alert ? 'danger' : 'success'));
            }
        } else {
            $stockColumns[] = TextColumn::make('available_stock')
                ->label('Stock disponible')
                ->state(fn (Product $record): int => (int) ($record->available_stock_sum ?? 0))
                ->formatStateUsing(fn (Product $record, int $state): string => $record->formatBaseUnits($state))
                ->badge()
                ->color(fn (Product $record, int $state): string => $state <= $record->min_stock_alert ? 'danger' : 'success');
        }

        return $table
            ->columns([
                ImageColumn::make('image_path')
                    ->label('Foto')
                    ->disk('public')
                    ->circular()
                    ->defaultImageUrl('/favicon.svg')
                    ->toggleable(),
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
                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('laboratory.name')
                    ->label('Casa Farmacéutica')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('shelf_location_display')
                    ->label('Ubicación / Estantería')
                    ->state(function (Product $record): ?string {
                        $user = auth()->user();
                        $branchId = ($user && ! $user->hasGlobalBranchAccess()) ? $user->branch_id : null;

                        return $record->shelfLocationForBranch($branchId);
                    })
                    ->badge()
                    ->color('info')
                    ->placeholder('-')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $sub) use ($search): void {
                        $sub->where('shelf_location', 'like', "%{$search}%")
                            ->orWhereHas(
                                'branchProducts',
                                fn (Builder $bq) => $bq->where('shelf_location', 'like', "%{$search}%")
                            );
                    }))
                    ->toggleable(),
                TextColumn::make('prices_summary')
                    ->label('Precios')
                    ->state(function (Product $record): string {
                        $parts = $record->presentations
                            ->where('is_active', true)
                            ->sortBy('units_per_pack')
                            ->map(fn ($p) => "{$p->name} Q" . number_format((float) $p->price, 2))
                            ->all();

                        return ! empty($parts) ? implode(' · ', $parts) : 'Sin precio';
                    })
                    ->wrap()
                    ->limit(60)
                    ->tooltip(fn (Product $record): string => $record->presentations
                        ->where('is_active', true)
                        ->sortBy('units_per_pack')
                        ->map(fn ($p) => "{$p->name} ({$p->units_per_pack} u.): Q" . number_format((float) $p->price, 2))
                        ->implode(' | '))
                    ->toggleable(),
                ...$stockColumns,
                IconColumn::make('requires_prescription')
                    ->label('Receta')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_scope')
                    ->label('Sucursal con existencias / catálogo')
                    ->options(fn (): array => Branch::query()->where('is_active', true)->orderBy('id')->pluck('name', 'id')->all())
                    ->visible(fn (): bool => auth()->user()?->hasGlobalBranchAccess() ?? false)
                    ->query(function (Builder $query, array $data): Builder {
                        $branchId = $data['value'] ?? null;
                        if (! $branchId) {
                            return $query;
                        }

                        return $query->where(function (Builder $sub) use ($branchId): void {
                            $sub->whereHas('branchProducts', fn (Builder $bp) => $bp->where('branch_id', $branchId))
                                ->orWhereHas('inventoryBatches', fn (Builder $ib) => $ib->where('branch_id', $branchId));
                        });
                    }),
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
                Action::make('ingresar_existencias')
                    ->label('Ingresar existencias')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('success')
                    ->visible(fn (): bool => auth()->user()?->canManageInventory() ?? false)
                    ->modalHeading(fn (Product $record): string => "Ingresar existencias — {$record->name}")
                    ->modalDescription(function (Product $record): string {
                        $perBlister = (int) $record->units_per_blister;
                        $perBox = (int) $record->units_per_box;
                        $parts = [];
                        if ($perBlister > 0) {
                            $parts[] = "1 Blíster = {$perBlister} u.";
                        }
                        if ($perBox > 0) {
                            $parts[] = "1 Caja = {$perBox} u.";
                        }

                        return ! empty($parts)
                            ? 'Conversión configurada: ' . implode(' | ', $parts) . '. Puedes combinar cajas, blísters sueltos y unidades.'
                            : 'Ingresa la cantidad en unidades base (o define primero el empaque en "Editar" para ingresar cajas/blísters).';
                    })
                    ->schema([
                        Select::make('branch_id')
                            ->label('Sucursal')
                            ->options(fn (): array => static::branchOptionsForUser())
                            ->default(fn (): ?int => auth()->user()?->hasGlobalBranchAccess()
                                ? null
                                : auth()->user()?->branch_id)
                            ->placeholder('Elige la sucursal (Sumpango o Guatemala)')
                            ->disabled(fn (): bool => ! (auth()->user()?->hasGlobalBranchAccess() ?? false))
                            ->dehydrated()
                            ->required(),
                        TextInput::make('boxes')
                            ->label('Cajas')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (Product $record): bool => (int) $record->units_per_box > 1),
                        TextInput::make('blisters')
                            ->label('Blísters sueltos')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (Product $record): bool => Product::usesBlisters($record->pharmaceutical_form) && (int) $record->units_per_blister > 1),
                        TextInput::make('units')
                            ->label(fn (Product $record): string => Product::usesBlisters($record->pharmaceutical_form)
                                ? 'Pastillas / cápsulas sueltas'
                                : 'Cantidad (' . ($record->base_unit_name ?: 'Unidades') . ')')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),
                        TextInput::make('batch_number')
                            ->label('Número de lote')
                            ->default(fn () => 'LOTE-' . now()->format('Ymd'))
                            ->required()
                            ->maxLength(100),
                        DatePicker::make('expiration_date')
                            ->label('Fecha de vencimiento')
                            ->default(fn () => now()->addYear()->toDateString())
                            ->required(),
                        TextInput::make('cost_price')
                            ->label('Costo por unidad base (opcional)')
                            ->numeric()
                            ->prefix('Q')
                            ->minValue(0)
                            ->default(0),
                        Textarea::make('notes')
                            ->label('Observación (opcional)')
                            ->rows(2),
                    ])
                    ->action(function (Product $record, array $data): void {
                        try {
                            $user = auth()->user();
                            $targetBranchId = ($user && ! $user->hasGlobalBranchAccess())
                                ? (int) $user->branch_id
                                : (int) ($data['branch_id'] ?? 0);

                            $batch = app(InventoryService::class)->registerStockByPacks([
                                'product_id' => $record->id,
                                'branch_id' => $targetBranchId,
                                'boxes' => (int) ($data['boxes'] ?? 0),
                                'blisters' => (int) ($data['blisters'] ?? 0),
                                'units' => (int) ($data['units'] ?? 0),
                                'batch_number' => $data['batch_number'],
                                'expiration_date' => $data['expiration_date'],
                                'cost_price' => (float) ($data['cost_price'] ?? 0),
                                'notes' => $data['notes'] ?? null,
                            ], (int) auth()->id());

                            BranchProduct::firstOrCreate(
                                ['branch_id' => $batch->branch_id, 'product_id' => $record->id],
                                ['is_available' => true, 'shelf_location' => $record->shelf_location]
                            );

                            Notification::make()
                                ->title('Existencias ingresadas en Kardex')
                                ->body("Lote {$batch->batch_number}: stock actual del lote = {$record->formatBaseUnits($batch->quantity)}.")
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('No se pudieron ingresar las existencias')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('editar_existencias')
                    ->label('Editar existencias')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->visible(fn (): bool => auth()->user()?->canManageInventory() ?? false)
                    ->modalHeading(fn (Product $record): string => "Editar existencias — {$record->name}")
                    ->modalDescription('Corrige el conteo real de un lote (ej. si ingresaste 7 y en realidad llegaron 6). El cambio queda registrado automáticamente en el Kardex.')
                    ->fillForm(function (Product $record): array {
                        $user = auth()->user();
                        $batch = InventoryBatch::query()
                            ->where('product_id', $record->id)
                            ->when($user && ! $user->hasGlobalBranchAccess(), fn (Builder $q) => $q->where('branch_id', $user->branch_id))
                            ->orderByDesc('updated_at')
                            ->orderBy('expiration_date')
                            ->first();

                        $parts = $batch ? $record->decomposeBaseUnits((int) $batch->quantity) : ['boxes' => 0, 'blisters' => 0, 'units' => 0];

                        return [
                            'batch_id' => $batch?->id,
                            'boxes' => $parts['boxes'],
                            'blisters' => $parts['blisters'],
                            'units' => $parts['units'],
                            'notes' => 'Error de conteo al ingresar pedido',
                        ];
                    })
                    ->schema([
                        Select::make('batch_id')
                            ->label('Lote a corregir')
                            ->options(function (Product $record): array {
                                $user = auth()->user();

                                return InventoryBatch::query()
                                    ->with('branch:id,name')
                                    ->where('product_id', $record->id)
                                    ->when($user && ! $user->hasGlobalBranchAccess(), fn (Builder $q) => $q->where('branch_id', $user->branch_id))
                                    ->orderBy('expiration_date')
                                    ->get()
                                    ->mapWithKeys(fn (InventoryBatch $b): array => [
                                        $b->id => sprintf(
                                            '%s · Lote %s · Vence %s — Actual: %s',
                                            $b->branch?->name ?? 'Sucursal',
                                            $b->batch_number,
                                            $b->expiration_date?->format('d/m/Y') ?? '-',
                                            $record->formatBaseUnits((int) $b->quantity)
                                        ),
                                    ])
                                    ->all();
                            })
                            ->placeholder('No hay lotes registrados para este producto')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set, Product $record): void {
                                if (! $state) {
                                    $set('boxes', 0);
                                    $set('blisters', 0);
                                    $set('units', 0);

                                    return;
                                }

                                $batch = InventoryBatch::find((int) $state);
                                if (! $batch) {
                                    return;
                                }

                                $parts = $record->decomposeBaseUnits((int) $batch->quantity);
                                $set('boxes', $parts['boxes']);
                                $set('blisters', $parts['blisters']);
                                $set('units', $parts['units']);
                            }),
                        TextInput::make('boxes')
                            ->label('Cajas reales')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (Product $record): bool => (int) $record->units_per_box > 1)
                            ->live(onBlur: true),
                        TextInput::make('blisters')
                            ->label('Blísters sueltos reales')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->visible(fn (Product $record): bool => Product::usesBlisters($record->pharmaceutical_form) && (int) $record->units_per_blister > 1)
                            ->live(onBlur: true),
                        TextInput::make('units')
                            ->label(fn (Product $record): string => Product::usesBlisters($record->pharmaceutical_form)
                                ? 'Pastillas / cápsulas sueltas reales'
                                : 'Cantidad real (' . ($record->base_unit_name ?: 'Unidades') . ')')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->live(onBlur: true)
                            ->helperText(function (Get $get, Product $record): string {
                                $batchId = (int) $get('batch_id');
                                $user = auth()->user();
                                $previous = $batchId > 0
                                    ? (int) (InventoryBatch::whereKey($batchId)
                                        ->when($user && ! $user->hasGlobalBranchAccess(), fn (Builder $q) => $q->where('branch_id', $user->branch_id))
                                        ->value('quantity') ?? 0)
                                    : 0;
                                $perBox = (int) $record->units_per_box;
                                $perBlister = Product::usesBlisters($record->pharmaceutical_form) ? (int) $record->units_per_blister : 0;
                                $boxes = $perBox > 1 ? max(0, (int) $get('boxes')) : 0;
                                $blisters = $perBlister > 1 ? max(0, (int) $get('blisters')) : 0;
                                $units = max(0, (int) $get('units'));
                                $newTotal = ($boxes * max(1, $perBox)) + ($blisters * max(1, $perBlister)) + $units;
                                $delta = $newTotal - $previous;
                                $deltaLabel = $delta > 0 ? "+{$delta}" : (string) $delta;

                                return "Antes: {$record->formatBaseUnits($previous)} → Nuevo: {$record->formatBaseUnits($newTotal)} (Diferencia: {$deltaLabel} u. base)";
                            }),
                        Textarea::make('notes')
                            ->label('Motivo de la corrección')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (Product $record, array $data): void {
                        try {
                            $result = app(InventoryService::class)->setBatchExactStock(
                                batchId: (int) $data['batch_id'],
                                boxes: (int) ($data['boxes'] ?? 0),
                                blisters: (int) ($data['blisters'] ?? 0),
                                units: (int) ($data['units'] ?? 0),
                                userId: (int) auth()->id(),
                                reason: (string) $data['notes'],
                            );

                            if ($result['delta'] === 0) {
                                Notification::make()
                                    ->title('No hubo cambios en las existencias')
                                    ->body("El lote conserva {$record->formatBaseUnits($result['new'])}.")
                                    ->info()
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->title('Existencias corregidas y registradas en Kardex')
                                ->body("Antes: {$record->formatBaseUnits($result['previous'])} → Ahora: {$record->formatBaseUnits($result['new'])}.")
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('No se pudieron corregir las existencias')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('editar_precios')
                    ->label('Precios')
                    ->icon(Heroicon::OutlinedCurrencyDollar)
                    ->color('info')
                    ->visible(fn (): bool => auth()->user()?->canManageCatalog() ?? false)
                    ->modalHeading(fn (Product $record): string => "Precios de venta — {$record->name}")
                    ->modalDescription('Actualiza los precios de cada presentación (se aplican inmediatamente en Caja para ambas sucursales).')
                    ->fillForm(fn (Product $record): array => [
                        'prices' => $record->presentations()
                            ->orderBy('units_per_pack')
                            ->get()
                            ->map(fn ($p): array => [
                                'id' => $p->id,
                                'name' => $p->name,
                                'units_per_pack' => (int) $p->units_per_pack,
                                'price' => (float) $p->price,
                            ])
                            ->all(),
                    ])
                    ->schema([
                        Repeater::make('prices')
                            ->label('Presentaciones')
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->columns(3)
                            ->schema([
                                TextInput::make('name')->label('Presentación')->disabled()->dehydrated(false),
                                TextInput::make('units_per_pack')->label('Unidades base')->disabled()->dehydrated(false),
                                TextInput::make('price')->label('Precio venta')->numeric()->prefix('Q')->minValue(0)->required(),
                            ]),
                    ])
                    ->action(function (Product $record, array $data): void {
                        foreach ($data['prices'] ?? [] as $row) {
                            if (! empty($row['id'])) {
                                $record->presentations()
                                    ->whereKey((int) $row['id'])
                                    ->update(['price' => round(max(0, (float) ($row['price'] ?? 0)), 2)]);
                            }
                        }

                        Notification::make()
                            ->title("Precios actualizados para {$record->name}")
                            ->success()
                            ->send();
                    }),
                EditAction::make()->label('Editar'),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar medicamento del inventario')
                    ->modalDescription('Esta acción eliminará el producto, sus presentaciones y lotes sin ventas. Si ya tiene ventas o traslados registrados, se bloqueará para proteger la auditoría.')
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->action(function (Product $record): void {
                        try {
                            app(InventoryService::class)->deleteProductAsAdmin($record);

                            Notification::make()
                                ->title('Producto eliminado correctamente')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('No se pudo eliminar el producto')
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
                        ->modalHeading('Eliminar productos seleccionados')
                        ->modalDescription('Solo se eliminarán los productos sin ventas ni traslados registrados. Los productos con historial contable se omitirán automáticamente.')
                        ->modalSubmitActionLabel('Sí, eliminar')
                        ->action(function (Collection $records): void {
                            $deleted = 0;
                            $skipped = 0;
                            $service = app(InventoryService::class);

                            foreach ($records as $record) {
                                try {
                                    $service->deleteProductAsAdmin($record);
                                    $deleted++;
                                } catch (Throwable) {
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->title("Eliminados: {$deleted} | Omitidos por historial: {$skipped}")
                                ->color($skipped > 0 ? 'warning' : 'success')
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProducts::route('/'),
        ];
    }
}
