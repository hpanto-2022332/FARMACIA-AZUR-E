<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderResource\Pages\ManageOrders;
use App\Models\Order;
use App\Services\FelService;
use App\Services\OrderService;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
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
            ->with(['branch', 'customer', 'cashier', 'items.product', 'items.presentation', 'invoice'])
            ->latest('created_at')
            ->latest('id');

        $scopedBranchId = BranchContext::activeBranchId();

        if ($scopedBranchId !== null) {
            $query->where('branch_id', $scopedBranchId);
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
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('sale_time')
                    ->label('Hora')
                    ->state(fn (Order $record): ?string => $record->created_at?->format('H:i'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('branch.name')
                    ->label('Sucursal')
                    ->badge(),
                TextColumn::make('products_summary')
                    ->label('Productos vendidos')
                    ->state(function (Order $record): string {
                        $grouped = [];
                        foreach ($record->items as $item) {
                            $pName = $item->product?->name ?? 'Producto';
                            $presName = $item->presentation?->name ?? 'Unidad';
                            $key = "{$pName} ({$presName})";
                            $grouped[$key] = ($grouped[$key] ?? 0) + (int) $item->quantity;
                        }

                        if (empty($grouped)) {
                            return '-';
                        }

                        return collect($grouped)
                            ->map(fn (int $qty, string $label): string => "{$qty}× {$label}")
                            ->implode(', ');
                    })
                    ->wrap()
                    ->limit(70)
                    ->tooltip(function (Order $record): string {
                        return $record->items
                            ->map(fn ($i): string => "{$i->quantity}× " . ($i->product?->name ?? 'Producto') . ' (' . ($i->presentation?->name ?? 'Unidad') . ')')
                            ->implode(' | ');
                    }),
                TextColumn::make('customer.name')
                    ->label('Cliente')
                    ->placeholder('Consumidor Final (C/F)')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cashier.name')
                    ->label('Empleado / Cajero')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('discount_amount')
                    ->label('Descuento')
                    ->money('GTQ')
                    ->description(fn (Order $record): ?string => $record->discount_name)
                    ->color(fn ($state): string => (float) $state > 0 ? 'primary' : 'gray')
                    ->toggleable(),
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
                    ->visible(fn (): bool => (bool) config('fel.enabled', false))
                    ->description(fn (Order $record): ?string => $record->invoice?->fel_serie
                        ? "{$record->invoice->fel_serie}-{$record->invoice->fel_numero}"
                        : null),
            ])
            ->filters([
                SelectFilter::make('branch_id')
                    ->label('Sucursal')
                    ->relationship('branch', 'name')
                    ->visible(fn (): bool => (auth()->user()?->isSuperAdmin() ?? false) && BranchContext::activeBranchId() === null),
                SelectFilter::make('cashier_id')
                    ->label('Empleado / Cajero')
                    ->relationship('cashier', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('order_status')
                    ->label('Estado')
                    ->options([
                        'completado' => 'Completado',
                        'anulado' => 'Anulado',
                        'pendiente' => 'Pendiente',
                    ]),
                Filter::make('fecha')
                    ->label('Rango de fechas')
                    ->schema([
                        DatePicker::make('desde')->label('Desde'),
                        DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['desde'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['hasta'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                Action::make('historial_empleado')
                    ->label('Historial empleado')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->modalWidth('5xl')
                    ->visible(fn (Order $record): bool => $record->cashier !== null)
                    ->modalHeading(fn (Order $record): string => "Historial de ventas — {$record->cashier?->name}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(function (Order $record) {
                        $cashier = $record->cashier->loadMissing('branch');

                        $orders = Order::query()
                            ->with(['branch', 'items.product', 'items.presentation'])
                            ->where('cashier_id', $cashier->id)
                            ->orderByDesc('created_at')
                            ->limit(100)
                            ->get();

                        $completed = $orders->where('order_status', 'completado');

                        return view('filament.users.sales-history-modal', [
                            'employee' => $cashier,
                            'orders' => $orders,
                            'completedCount' => $completed->count(),
                            'completedTotal' => (float) $completed->sum('total'),
                        ]);
                    }),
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
                    ->visible(fn (Order $record): bool => (bool) config('fel.enabled', false)
                        && $record->order_status === 'completado'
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

