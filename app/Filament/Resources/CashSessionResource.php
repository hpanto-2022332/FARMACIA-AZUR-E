<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CashSessionResource\Pages\ManageCashSessions;
use App\Models\CashSession;
use App\Services\CashSessionService;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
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

class CashSessionResource extends Resource
{
    protected static ?string $model = CashSession::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string | UnitEnum | null $navigationGroup = 'Ventas y Caja (POS)';

    protected static ?string $navigationLabel = 'Turnos / Arqueo de Caja';

    protected static ?string $modelLabel = 'Turno de Caja';

    protected static ?string $pluralModelLabel = 'Turnos y Arqueos de Caja';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasGlobalBranchAccess() || $user->branch_id !== null);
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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['branch', 'user', 'movements.user.roles'])
            ->latest('opened_at');

        $user = auth()->user();
        $scopedBranchId = BranchContext::activeBranchId($user);

        if ($scopedBranchId !== null) {
            $query->where('branch_id', $scopedBranchId);
        }

        // Las empleadas solo ven SUS propios turnos (nunca los de sus compañeras).
        if ($user && ! $user->hasGlobalBranchAccess() && ! $user->hasRole('encargado_sucursal')) {
            $query->where('user_id', $user->id);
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
                Select::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name')
                    ->default($scopedBranchId)
                    ->placeholder('Elige la sucursal')
                    ->disabled(! $hasGlobalAccess)
                    ->dehydrated()
                    ->required(),
                TextInput::make('opening_amount')
                    ->label('Fondo inicial en caja')
                    ->numeric()
                    ->prefix('Q')
                    ->default(fn (): float => app(\App\Services\SystemSettingsService::class)->getFloat('default_opening_cash', 500.0))
                    ->minValue(0)
                    ->required(),
                Textarea::make('notes')
                    ->label('Notas de apertura')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('#Turno')
                    ->sortable(),
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->badge(),
                TextColumn::make('user.name')
                    ->label('Cajero'),
                TextColumn::make('movements_summary')
                    ->label('Retiros / Ingresos')
                    ->state(function (CashSession $record): string {
                        $retiros = $record->movements->where('type', 'retiro');
                        $ingresos = $record->movements->where('type', 'ingreso');
                        $parts = [];

                        if ($retiros->isNotEmpty()) {
                            $parts[] = 'Retiros: Q' . number_format((float) $retiros->sum('amount'), 2) . " ({$retiros->count()})";
                        }
                        if ($ingresos->isNotEmpty()) {
                            $parts[] = 'Ingresos: Q' . number_format((float) $ingresos->sum('amount'), 2) . " ({$ingresos->count()})";
                        }

                        return ! empty($parts) ? implode(' · ', $parts) : 'Sin movimientos';
                    })
                    ->description(function (CashSession $record): ?string {
                        if ($record->movements->isEmpty()) {
                            return null;
                        }

                        $authors = $record->movements
                            ->map(fn ($m): ?string => $m->user?->name)
                            ->filter()
                            ->unique()
                            ->values()
                            ->all();

                        return ! empty($authors) ? 'Por: ' . implode(', ', $authors) : null;
                    })
                    ->badge()
                    ->color(fn (CashSession $record): string => $record->movements->where('type', 'retiro')->isNotEmpty()
                        ? 'warning'
                        : ($record->movements->isNotEmpty() ? 'info' : 'gray'))
                    ->action(
                        Action::make('ver_movimientos_badge')
                            ->modalWidth('4xl')
                            ->modalHeading(fn (CashSession $record): string => "Retiros e Ingresos — Turno #{$record->id}")
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Cerrar')
                            ->modalContent(fn (CashSession $record) => static::renderMovementsModal($record))
                    ),
                TextColumn::make('opened_at')
                    ->label('Apertura')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('closed_at')
                    ->label('Cierre')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('En curso'),
                TextColumn::make('opening_amount')
                    ->label('Fondo inicial')
                    ->money('GTQ'),
                TextColumn::make('expected_cash')
                    ->label('Efectivo esperado')
                    ->money('GTQ')
                    ->placeholder('Pendiente de cierre'),
                TextColumn::make('counted_cash')
                    ->label('Efectivo contado')
                    ->money('GTQ')
                    ->placeholder('-'),
                TextColumn::make('difference')
                    ->label('Diferencia')
                    ->money('GTQ')
                    ->badge()
                    ->color(function (?string $state): string {
                        if ($state === null) {
                            return 'gray';
                        }
                        $diff = (float) $state;

                        return abs($diff) < 0.01 ? 'success' : ($diff > 0 ? 'info' : 'danger');
                    })
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'abierta' ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->label('Empleado / Cajero')
                    ->visible(function (): bool {
                        $user = auth()->user();

                        return $user !== null && ($user->hasGlobalBranchAccess() || $user->hasRole('encargado_sucursal'));
                    })
                    ->relationship(
                        name: 'user',
                        titleAttribute: 'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            $scopedBranchId = BranchContext::activeBranchId();

                            return $scopedBranchId !== null
                                ? $query->where('branch_id', $scopedBranchId)
                                : $query;
                        }
                    )
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'abierta' => 'Abierta',
                        'cerrada' => 'Cerrada',
                    ]),
            ])
            ->recordActions([
                Action::make('ver_movimientos')
                    ->label('Retiros / Movimientos')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color(fn (CashSession $record): string => $record->movements->where('type', 'retiro')->isNotEmpty() ? 'warning' : 'gray')
                    ->modalWidth('4xl')
                    ->modalHeading(fn (CashSession $record): string => "Retiros e Ingresos — Turno #{$record->id}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->visible(function (CashSession $record): bool {
                        $user = auth()->user();

                        return $user !== null && (
                            $user->hasGlobalBranchAccess()
                            || ($user->hasRole('encargado_sucursal') && (int) $user->branch_id === (int) $record->branch_id)
                            || (int) $user->id === (int) $record->user_id
                        );
                    })
                    ->modalContent(fn (CashSession $record) => static::renderMovementsModal($record)),
                Action::make('ver_ventas_turno')
                    ->label('Ver ventas del turno')
                    ->icon(Heroicon::OutlinedListBullet)
                    ->color('info')
                    ->modalWidth('5xl')
                    ->modalHeading(fn (CashSession $record): string => "Ventas del turno #{$record->id} — {$record->user?->name}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->visible(function (CashSession $record): bool {
                        $user = auth()->user();

                        return $user !== null && ($user->isSuperAdmin() || (int) $user->id === (int) $record->user_id);
                    })
                    ->modalContent(function (CashSession $record) {
                        $orders = \App\Models\Order::query()
                            ->with(['items.product', 'items.presentation'])
                            ->where('cash_session_id', $record->id)
                            ->orderByDesc('created_at')
                            ->get();

                        $completed = $orders->where('order_status', 'completado');

                        return view('filament.cash-sessions.sales-modal', [
                            'session' => $record->loadMissing(['user', 'branch']),
                            'orders' => $orders,
                            'completedCount' => $completed->count(),
                            'completedTotal' => (float) $completed->sum('total'),
                        ]);
                    }),
                Action::make('movimiento_caja')
                    ->label('Ingreso / Retiro')
                    ->icon(Heroicon::OutlinedArrowsUpDown)
                    ->color('info')
                    ->visible(function (CashSession $record): bool {
                        $user = auth()->user();

                        return $record->status === 'abierta'
                            && $user !== null
                            && ($user->hasGlobalBranchAccess() || (int) $user->id === (int) $record->user_id);
                    })
                    ->schema([
                        Select::make('type')
                            ->label('Tipo')
                            ->options([
                                'retiro' => 'Retiro / Egreso menor (-)',
                                'ingreso' => 'Ingreso adicional (+)',
                            ])
                            ->required(),
                        TextInput::make('amount')
                            ->label('Monto')
                            ->numeric()
                            ->prefix('Q')
                            ->minValue(0.01)
                            ->required(),
                        TextInput::make('reason')
                            ->label('Motivo')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (CashSession $record, array $data): void {
                        try {
                            app(CashSessionService::class)->recordMovement(
                                session: $record,
                                userId: (int) auth()->id(),
                                type: $data['type'],
                                amount: (float) $data['amount'],
                                reason: $data['reason'],
                            );

                            Notification::make()
                                ->title('Movimiento de caja registrado')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Error al registrar movimiento')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('cerrar_caja')
                    ->label('Cerrar turno')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Ingresa el efectivo físico contado en caja (debe ser mayor a Q0.00). El sistema calculará la diferencia automáticamente.')
                    ->visible(function (CashSession $record): bool {
                        $user = auth()->user();

                        return $record->status === 'abierta'
                            && $user !== null
                            && ($user->hasGlobalBranchAccess() || (int) $user->id === (int) $record->user_id);
                    })
                    ->schema([
                        TextInput::make('counted_cash')
                            ->label('Efectivo físico contado')
                            ->numeric()
                            ->prefix('Q')
                            ->minValue(0.01)
                            ->required(),
                        Textarea::make('notes')
                            ->label('Observaciones de cierre')
                            ->rows(2),
                    ])
                    ->action(function (CashSession $record, array $data): void {
                        try {
                            $closed = app(CashSessionService::class)->closeSessionBlind(
                                session: $record,
                                countedCash: (float) $data['counted_cash'],
                                notes: $data['notes'] ?? null,
                            );

                            Notification::make()
                                ->title('Turno cerrado correctamente (Diferencia: Q' . number_format((float) $closed->difference, 2) . ')')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Error al cerrar caja')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('corte_z')
                    ->label('Corte Z')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('primary')
                    ->url(fn (CashSession $record): string => route('pos.cash-sessions.corte-z', $record), shouldOpenInNewTab: true)
                    ->visible(function (CashSession $record): bool {
                        $user = auth()->user();

                        return $record->status === 'cerrada'
                            && $user !== null
                            && (
                                $user->hasGlobalBranchAccess()
                                || ($user->hasRole('encargado_sucursal') && (int) $user->branch_id === (int) $record->branch_id)
                                || ((int) $user->id === (int) $record->user_id && (int) $user->branch_id === (int) $record->branch_id)
                            );
                    }),
                Action::make('exportar_excel')
                    ->label('Excel')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('success')
                    ->url(fn (CashSession $record): string => route('pos.cash-sessions.excel', $record), shouldOpenInNewTab: true)
                    ->visible(function (CashSession $record): bool {
                        $user = auth()->user();

                        return $record->status === 'cerrada'
                            && $user !== null
                            && (
                                $user->hasGlobalBranchAccess()
                                || ($user->hasRole('encargado_sucursal') && (int) $user->branch_id === (int) $record->branch_id)
                                || ((int) $user->id === (int) $record->user_id && (int) $user->branch_id === (int) $record->branch_id)
                            );
                    }),
            ]);
    }

    protected static function renderMovementsModal(CashSession $record)
    {
        $record->loadMissing(['branch', 'user']);
        $movements = $record->movements()
            ->with(['user.roles'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('filament.cash-sessions.movements-modal', [
            'session' => $record,
            'movements' => $movements,
            'ingresosTotal' => round((float) $movements->where('type', 'ingreso')->sum('amount'), 2),
            'retirosTotal' => round((float) $movements->where('type', 'retiro')->sum('amount'), 2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCashSessions::route('/'),
        ];
    }
}
