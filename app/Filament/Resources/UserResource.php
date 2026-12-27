<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\User;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string | UnitEnum | null $navigationGroup = 'Administración y Personal';

    protected static ?string $navigationLabel = 'Usuarios y Roles';

    protected static ?string $modelLabel = 'Empleado';

    protected static ?string $pluralModelLabel = 'Empleados';

    protected static ?int $navigationSort = 2;

    /**
     * Regla de negocio: únicamente el Super Admin puede gestionar usuarios internos.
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

    public static function getEloquentQuery(): Builder
    {
        $scopedBranchId = BranchContext::activeBranchId();

        return parent::getEloquentQuery()
            ->when($scopedBranchId !== null, fn (Builder $q) => $q->where('branch_id', $scopedBranchId));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre completo')
                    ->required()
                    ->maxLength(255),
                TextInput::make('username')
                    ->label('Usuario de acceso')
                    ->placeholder('Ej. empleada1, maria.lopez')
                    ->helperText('Permite iniciar sesión sin escribir el correo completo. Si lo dejas vacío, se genera del correo.')
                    ->regex('/^[a-zA-Z0-9._-]+$/')
                    ->unique(ignoreRecord: true)
                    ->maxLength(60),
                TextInput::make('email')
                    ->label('Correo electrónico')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                Select::make('roles')
                    ->label('Rol')
                    ->relationship('roles', 'name')
                    ->preload()
                    ->live()
                    ->required(),
                Select::make('branch_id')
                    ->label('Sucursal asignada')
                    ->relationship('branch', 'name')
                    ->placeholder('Ambas sucursales (solo Super Admin / Supervisora)')
                    ->required(function (Get $get): bool {
                        $roleIds = array_filter((array) $get('roles'));
                        if (empty($roleIds)) {
                            return false;
                        }

                        return ! Role::query()
                            ->whereIn('id', $roleIds)
                            ->whereIn('name', ['super_admin', 'supervisora'])
                            ->exists();
                    })
                    ->helperText('Obligatoria para empleadas y roles de sucursal; déjala vacía solo para Super Admin o Supervisora.')
                    ->nullable(),
                TextInput::make('password')
                    ->label('Contraseña')
                    ->password()
                    ->revealable()
                    ->dehydrated(fn ($state): bool => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->minLength(8),
                Toggle::make('is_active')
                    ->label('Usuario activo')
                    ->default(true),
                Toggle::make('has_email_authentication')
                    ->label('Código 2FA por correo')
                    ->default(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('username')
                    ->label('Usuario')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable(),
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->placeholder('Global / Todas')
                    ->badge(),
                TextColumn::make('roles.name')
                    ->label('Rol')
                    ->badge()
                    ->color('info'),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
                IconColumn::make('has_email_authentication')
                    ->label('2FA Correo')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name'),
            ])
            ->recordActions([
                Action::make('reset_password')
                    ->label('Cambiar contraseña')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                    ->modalHeading(fn (User $record): string => "Restablecer contraseña — {$record->name}")
                    ->modalDescription('Úsalo si el empleado olvidó su contraseña. Al guardarla, deberá iniciar sesión con la nueva clave.')
                    ->schema([
                        TextInput::make('password')
                            ->label('Nueva contraseña')
                            ->password()
                            ->revealable()
                            ->required()
                            ->minLength(8)
                            ->confirmed(),
                        TextInput::make('password_confirmation')
                            ->label('Confirmar nueva contraseña')
                            ->password()
                            ->revealable()
                            ->required(),
                    ])
                    ->action(function (User $record, array $data): void {
                        $record->update([
                            'password' => $data['password'],
                        ]);

                        if ((int) $record->id !== (int) auth()->id()) {
                            DB::table('sessions')->where('user_id', $record->id)->delete();
                        }

                        Notification::make()
                            ->title("Contraseña restablecida para {$record->name}")
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}

