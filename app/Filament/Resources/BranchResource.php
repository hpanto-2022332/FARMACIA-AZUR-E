<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BranchResource\Pages\ManageBranches;
use App\Models\Branch;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string | UnitEnum | null $navigationGroup = 'Administración y Personal';

    protected static ?string $navigationLabel = 'Sucursales';

    protected static ?string $modelLabel = 'Sucursal';

    protected static ?string $pluralModelLabel = 'Sucursales';

    protected static ?int $navigationSort = 1;

    /**
     * Solo el Super Admin puede ver y administrar sucursales.
     */
    public static function canViewAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre de la sucursal')
                    ->required()
                    ->maxLength(255),
                TextInput::make('code')
                    ->label('Código único')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(50),
                TextInput::make('phone')
                    ->label('Teléfono')
                    ->tel()
                    ->maxLength(50),
                TextInput::make('address')
                    ->label('Dirección')
                    ->maxLength(255)
                    ->columnSpanFull(),
                TextInput::make('fel_establishment_code')
                    ->label('Código establecimiento SAT (FEL)')
                    ->placeholder('Ej. 1, 2')
                    ->maxLength(20),
                TextInput::make('fiscal_address')
                    ->label('Dirección fiscal SAT')
                    ->maxLength(255),
                TextInput::make('municipality')
                    ->label('Municipio')
                    ->maxLength(100),
                TextInput::make('department')
                    ->label('Departamento')
                    ->maxLength(100),
                TextInput::make('google_sheet_url')
                    ->label('Enlace Google Sheets de Inventario')
                    ->url()
                    ->placeholder('https://docs.google.com/spreadsheets/d/...')
                    ->helperText('Pega aquí la URL de la hoja de Google Sheets exclusiva de esta sucursal (compartida para lectura).')
                    ->maxLength(1000)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Sucursal activa')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Código')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Sucursal')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('fel_establishment_code')
                    ->label('Estab. SAT')
                    ->badge()
                    ->color('info')
                    ->placeholder('-'),
                TextColumn::make('phone')
                    ->label('Teléfono')
                    ->placeholder('-'),
                TextColumn::make('address')
                    ->label('Dirección')
                    ->wrap()
                    ->placeholder('-'),
                TextColumn::make('users_count')
                    ->label('Empleados')
                    ->counts('users')
                    ->badge(),
                TextColumn::make('last_sheet_synced_at')
                    ->label('Última sincronización')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Sin sincronizar')
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label('Activa')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBranches::route('/'),
        ];
    }
}

