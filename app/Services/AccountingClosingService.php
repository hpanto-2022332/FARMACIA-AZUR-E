<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Invoice;
use App\Models\MonthlyClosing;
use App\Models\Order;
use App\Models\OrderPayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccountingClosingService
{
    public function __construct(
        protected CashSessionService $cashSessionService,
    ) {}

    /**
     * Nombres de meses en español para reportes y encabezados.
     *
     * @return array<int, string>
     */
    public static function monthNames(): array
    {
        return [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];
    }

    /**
     * Calcula en tiempo real los totales contables, fiscales (FEL), métodos de pago
     * y arqueos de caja para un mes/año y sucursal (o consolidado global).
     *
     * @return array<string, mixed>
     */
    public function buildMonthlySummary(int $year, int $month, ?int $branchId = null): array
    {
        [$periodStart, $periodEnd] = $this->resolvePeriodBounds($year, $month);

        $completedOrdersQuery = Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->where('order_status', 'completado');

        $voidedOrdersQuery = Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->where('order_status', 'anulado');

        $ordersCount = (clone $completedOrdersQuery)->count();
        $voidedOrdersCount = (clone $voidedOrdersQuery)->count();

        $netSales = round((float) (clone $completedOrdersQuery)->sum('total'), 2);
        $discountsTotal = round((float) (clone $completedOrdersQuery)->sum('discount_amount'), 2);
        $voidedSales = round((float) (clone $voidedOrdersQuery)->sum('total'), 2);
        $grossSales = round($netSales + $voidedSales, 2);

        // Desglose fiscal FEL sobre facturas certificadas asociadas a ventas completadas del período.
        $certifiedTotals = Invoice::query()
            ->selectRaw('COALESCE(SUM(subtotal), 0) as base_sum, COALESCE(SUM(iva_amount), 0) as iva_sum, COALESCE(SUM(total), 0) as total_sum')
            ->where('fel_status', 'certified')
            ->whereHas('order', function ($q) use ($branchId, $periodStart, $periodEnd): void {
                $q->when($branchId !== null, fn ($sub) => $sub->where('branch_id', $branchId))
                    ->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->where('order_status', 'completado');
            })
            ->first();

        $certifiedBase = round((float) ($certifiedTotals->base_sum ?? 0), 2);
        $certifiedIva = round((float) ($certifiedTotals->iva_sum ?? 0), 2);
        $certifiedTotal = round((float) ($certifiedTotals->total_sum ?? 0), 2);

        $uncoveredNet = round(max(0, $netSales - $certifiedTotal), 2);
        $extraBase = $uncoveredNet > 0 ? round($uncoveredNet / 1.12, 2) : 0.0;
        $extraIva = $uncoveredNet > 0 ? round($uncoveredNet - $extraBase, 2) : 0.0;

        $taxableBase = round($certifiedBase + $extraBase, 2);
        $ivaAmount = round($certifiedIva + $extraIva, 2);

        // Conteo de documentos FEL en el período.
        $felCounts = Invoice::query()
            ->selectRaw('fel_status, COUNT(*) as qty')
            ->whereHas('order', function ($q) use ($branchId, $periodStart, $periodEnd): void {
                $q->when($branchId !== null, fn ($sub) => $sub->where('branch_id', $branchId))
                    ->whereBetween('created_at', [$periodStart, $periodEnd]);
            })
            ->groupBy('fel_status')
            ->pluck('qty', 'fel_status');

        $felCertifiedCount = (int) ($felCounts['certified'] ?? 0);
        $felCancelledCount = (int) ($felCounts['cancelled'] ?? 0);
        $ordersWithoutInvoice = Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->where('order_status', 'completado')
            ->whereDoesntHave('invoice')
            ->count();
        $felPendingCount = (int) ($felCounts['pending'] ?? 0)
            + (int) ($felCounts['failed'] ?? 0)
            + $ordersWithoutInvoice;

        // Conciliación neta por método de pago en ventas completadas.
        $paymentTotals = OrderPayment::query()
            ->selectRaw('payment_method, SUM(amount) as total_amount')
            ->whereHas('order', function ($q) use ($branchId, $periodStart, $periodEnd): void {
                $q->when($branchId !== null, fn ($sub) => $sub->where('branch_id', $branchId))
                    ->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->where('order_status', 'completado');
            })
            ->groupBy('payment_method')
            ->pluck('total_amount', 'payment_method');

        $cashReceived = round((float) ($paymentTotals['efectivo'] ?? 0), 2);
        $changeGiven = round((float) (clone $completedOrdersQuery)->sum('change_given'), 2);
        $cashSales = round($cashReceived - $changeGiven, 2);
        $cardSales = round((float) ($paymentTotals['tarjeta_pos'] ?? 0), 2);
        $transferSales = round((float) ($paymentTotals['transferencia'] ?? 0), 2);

        // Turnos y movimientos de caja del período.
        $sessionsBase = CashSession::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('opened_at', [$periodStart, $periodEnd]);

        $openSessionsCount = (clone $sessionsBase)->where('status', 'abierta')->count();
        $closedSessionsCount = (clone $sessionsBase)->where('status', 'cerrada')->count();
        $cashDifferenceTotal = round((float) (clone $sessionsBase)->where('status', 'cerrada')->sum('difference'), 2);

        $movementTotals = CashMovement::query()
            ->selectRaw('type, SUM(amount) as total_amount')
            ->whereHas('cashSession', function ($q) use ($branchId, $periodStart, $periodEnd): void {
                $q->when($branchId !== null, fn ($sub) => $sub->where('branch_id', $branchId))
                    ->whereBetween('opened_at', [$periodStart, $periodEnd]);
            })
            ->groupBy('type')
            ->pluck('total_amount', 'type');

        $cashIngresos = round((float) ($movementTotals['ingreso'] ?? 0), 2);
        $cashRetiros = round((float) ($movementTotals['retiro'] ?? 0), 2);

        $existingClosing = MonthlyClosing::query()
            ->with(['branch', 'closedBy'])
            ->where('year', $year)
            ->where('month', $month)
            ->when(
                $branchId !== null,
                fn ($q) => $q->where('branch_id', $branchId),
                fn ($q) => $q->whereNull('branch_id'),
            )
            ->first();

        return [
            'year' => $year,
            'month' => $month,
            'month_name' => self::monthNames()[$month] ?? (string) $month,
            'branch_id' => $branchId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'orders_count' => $ordersCount,
            'voided_orders_count' => $voidedOrdersCount,
            'fel_certified_count' => $felCertifiedCount,
            'fel_cancelled_count' => $felCancelledCount,
            'fel_pending_count' => $felPendingCount,
            'open_sessions_count' => $openSessionsCount,
            'cash_sessions_count' => $closedSessionsCount,
            'gross_sales' => $grossSales,
            'discounts_total' => $discountsTotal,
            'voided_sales' => $voidedSales,
            'net_sales' => $netSales,
            'taxable_base' => $taxableBase,
            'iva_amount' => $ivaAmount,
            'cash_sales' => $cashSales,
            'card_sales' => $cardSales,
            'transfer_sales' => $transferSales,
            'cash_ingresos' => $cashIngresos,
            'cash_retiros' => $cashRetiros,
            'cash_difference_total' => $cashDifferenceTotal,
            'existing_closing' => $existingClosing,
        ];
    }

    /**
     * Congela y registra oficialmente el cierre contable mensual si no hay turnos abiertos ni cierre previo.
     */
    public function closeMonth(
        int $year,
        int $month,
        ?int $branchId,
        int $userId,
        ?string $notes = null
    ): MonthlyClosing {
        return DB::transaction(function () use ($year, $month, $branchId, $userId, $notes): MonthlyClosing {
            $existing = MonthlyClosing::query()
                ->where('year', $year)
                ->where('month', $month)
                ->when(
                    $branchId !== null,
                    fn ($q) => $q->where('branch_id', $branchId),
                    fn ($q) => $q->whereNull('branch_id'),
                )
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw new InvalidArgumentException('Este mes y sucursal ya cuentan con un cierre contable registrado.');
            }

            $summary = $this->buildMonthlySummary($year, $month, $branchId);

            if ($summary['open_sessions_count'] > 0) {
                throw new InvalidArgumentException(
                    "No se puede cerrar el mes porque hay {$summary['open_sessions_count']} turno(s) de caja aún abierto(s) en este período."
                );
            }

            return MonthlyClosing::create([
                'branch_id' => $branchId,
                'year' => $year,
                'month' => $month,
                'closed_by' => $userId,
                'closed_at' => now(),
                'orders_count' => $summary['orders_count'],
                'voided_orders_count' => $summary['voided_orders_count'],
                'fel_certified_count' => $summary['fel_certified_count'],
                'fel_cancelled_count' => $summary['fel_cancelled_count'],
                'fel_pending_count' => $summary['fel_pending_count'],
                'cash_sessions_count' => $summary['cash_sessions_count'],
                'gross_sales' => $summary['gross_sales'],
                'voided_sales' => $summary['voided_sales'],
                'net_sales' => $summary['net_sales'],
                'taxable_base' => $summary['taxable_base'],
                'iva_amount' => $summary['iva_amount'],
                'cash_sales' => $summary['cash_sales'],
                'card_sales' => $summary['card_sales'],
                'transfer_sales' => $summary['transfer_sales'],
                'cash_ingresos' => $summary['cash_ingresos'],
                'cash_retiros' => $summary['cash_retiros'],
                'cash_difference_total' => $summary['cash_difference_total'],
                'notes' => $notes ? trim($notes) : null,
            ]);
        });
    }

    /**
     * Devuelve el detalle cronológico de ventas del mes para el Libro de Ventas FEL.
     *
     * @return Collection<int, Order>
     */
    public function getMonthlySalesRows(int $year, int $month, ?int $branchId = null): Collection
    {
        [$periodStart, $periodEnd] = $this->resolvePeriodBounds($year, $month);

        return Order::query()
            ->with(['branch', 'cashier', 'customer', 'invoice', 'payments'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Devuelve los turnos de caja del mes enriquecidos con su resumen de Corte Z.
     *
     * @return Collection<int, array{session: CashSession, summary: array<string, mixed>}>
     */
    public function getMonthlyCashSessionsRows(int $year, int $month, ?int $branchId = null): Collection
    {
        [$periodStart, $periodEnd] = $this->resolvePeriodBounds($year, $month);

        return CashSession::query()
            ->with(['branch', 'user', 'movements'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('opened_at', [$periodStart, $periodEnd])
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get()
            ->map(fn (CashSession $session): array => [
                'session' => $session,
                'summary' => $this->cashSessionService->buildSessionSummary($session),
            ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolvePeriodBounds(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1, 0, 0, 0)->startOfDay();
        $end = $start->copy()->endOfMonth()->endOfDay();

        return [$start, $end];
    }
}
