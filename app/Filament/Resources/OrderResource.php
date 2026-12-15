<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderResource\Pages\ManageOrders;
use App\Models\Order;
use App\Services\FelService;
use App\Services\OrderService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string | UnitEnum | null $navigationGroup = 'Ventas y Caja (POS)';

    protected static ?string $navigationLabel = 'Registro Interno de Ventas';

    protected static ?string $modelLabel = 'Venta / Orden';

    protected static ?string $pluralModelLabel = 'Registro Interno de Ventas';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->canViewInternalSales() ?? false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return static::canViewAny() ? Response::allow() : Response::deny();
    }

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

    /**
     * Filtra las ventas por sucursal para roles operativos.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['branch', 'customer', 'cashier', 'items', 'invoice'])
            ->latest('created_at')
            ->latest('id');

        $user = auth()->user();

        if ($user && ! $user->isSuperAdmin()) {
            $query->where('branch_id', $user->branch_id);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')
                    ->label('Comprobante')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->badge(),
                TextColumn::make('customer.name')
                    ->label('Cliente')
                    ->placeholder('Consumidor Final (C/F)')
                    ->searchable(),
                TextColumn::make('cashier.name')
                    ->label('Cajero')
                    ->placeholder('-'),
                TextColumn::make('payment_method')
                    ->label('Pago')
                    ->badge()
                    ->color('info'),
                TextColumn::make('total')
                    ->label('Total')
                    ->money('GTQ')
                    ->sortable(),
                TextColumn::make('order_status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'completado', 'entregado' => 'success',
                        'anulado', 'cancelado' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('invoice.fel_status')
                    ->label('FEL SAT')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'certified' => 'Certificada',
                        'failed' => 'Fallida',
                        'cancelled' => 'Anulada FEL',
                        'pending' => 'Pendiente',
                        default => 'Sin DTE',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'certified' => 'success',
                        'failed', 'cancelled' => 'danger',
                        'pending' => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (Order $record): ?string => $record->invoice?->fel_serie
                        ? "{$record->invoice->fel_serie}-{$record->invoice->fel_numero}"
                        : null),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name')
                    ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false),
                SelectFilter::make('order_status')
                    ->label('Estado')
                    ->options([
                        'completado' => 'Completado',
                        'anulado' => 'Anulado',
                        'pendiente' => 'Pendiente',
                    ]),
            ])
            ->recordActions([
                Action::make('imprimir_ticket')
                    ->label('Ticket 80mm')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Order $record): string => route('pos.orders.receipt', $record))
                    ->openUrlInNewTab(),
                Action::make('reintentar_fel')
                    ->label('Reintentar FEL')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (Order $record): bool => $record->order_status === 'completado'
                        && ($record->invoice?->fel_status !== 'certified'))
                    ->action(function (Order $record): void {
                        try {
                            $fel = app(FelService::class);
                            $invoice = $record->invoice
                                ? $fel->retryCertification($record->invoice)
                                : $fel->certifyOrder($record);

                            if ($invoice->fel_status === 'certified') {
                                Notification::make()
                                    ->title("Factura FEL certificada ({$invoice->fel_serie}-{$invoice->fel_numero})")
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('No se pudo certificar en FEL')
                                    ->body($invoice->fel_error_message ?? 'Error al contactar certificador.')
                                    ->danger()
                                    ->send();
                            }
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Error en certificación FEL')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('anular_venta')
                    ->label('Anular Venta')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(function (Order $record): bool {
                        $user = auth()->user();

                        return $record->order_status === 'completado'
                            && $user !== null
                            && $user->canVoidSales();
                    })
                    ->schema([
                        Textarea::make('reason')
                            ->label('Motivo de la anulación')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (Order $record, array $data): void {
                        try {
                            app(OrderService::class)->voidPosSale(
                                order: $record,
                                actor: auth()->user(),
                                reason: $data['reason'],
                            );

                            Notification::make()
                                ->title("Venta {$record->order_number} anulada y stock devuelto al lote")
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Error al anular venta')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOrders::route('/'),
        ];
    }
}

