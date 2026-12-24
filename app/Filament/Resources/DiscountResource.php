<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DiscountResource\Pages\ManageDiscounts;
use App\Models\Discount;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class DiscountResource extends Resource
{
    protected static ?string $model = Discount::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTag;

    protected static string | UnitEnum | null $navigationGroup = 'Ventas y Caja (POS)';

    protected static ?string $navigationLabel = 'Descuentos Autorizados';

    protected static ?string $modelLabel = 'Descuento';

    protected static ?string $pluralModelLabel = 'Descuentos';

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

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre del descuento')
                    ->placeholder('Ej. Adulto Mayor 10%, Promo Caja x100, Cliente frecuente')
                    ->required()
                    ->maxLength(255),
                Select::make('type')
                    ->label('Tipo de descuento')
                    ->options([
                        'percent' => 'Porcentaje (%)',
                        'fixed' => 'Monto fijo (Q)',
                    ])
                    ->default('percent')
                    ->required()
                    ->live(),
                TextInput::make('value')
                    ->label(fn (Get $get): string => $get('type') === 'fixed' ? 'Valor (Q)' : 'Valor (%)')
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get): int => $get('type') === 'fixed' ? 99999 : 100)
                    ->prefix(fn (Get $get): ?string => $get('type') === 'fixed' ? 'Q' : null)
                    ->suffix(fn (Get $get): ?string => $get('type') === 'percent' ? '%' : null)
                    ->required(),
                Textarea::make('description')
                    ->label('Condición / instrucción para el personal')
                    ->placeholder('Ej. Aplicar únicamente si el cliente presenta DPI de adulto mayor o compra 2 o más cajas.')
                    ->helperText('Este texto aparecerá en Caja para que las empleadas sepan exactamente cuándo pueden aplicarlo.')
                    ->required()
                    ->rows(2)
                    ->columnSpanFull(),
                Select::make('scope')
                    ->label('Aplica a')
                    ->options([
                        'venta' => 'Toda la venta',
                        'producto' => 'Productos específicos',
                    ])
                    ->default('venta')
                    ->required()
                    ->live(),
                Select::make('products')
                    ->label('Productos que participan')
                    ->relationship('products', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->visible(fn (Get $get): bool => $get('scope') === 'producto')
                    ->columnSpanFull(),
                TextInput::make('min_purchase')
                    ->label('Compra mínima (opcional)')
                    ->numeric()
                    ->prefix('Q')
                    ->minValue(0)
                    ->placeholder('0.00'),
                Select::make('branch_id')
                    ->label('Sucursal (opcional)')
                    ->relationship('branch', 'name')
                    ->placeholder('Todas las sucursales')
                    ->nullable(),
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
                    ->formatStateUsing(fn (string $state): string => $state === 'producto' ? 'Productos específicos' : 'Toda la venta')
                    ->badge()
                    ->color('info'),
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
