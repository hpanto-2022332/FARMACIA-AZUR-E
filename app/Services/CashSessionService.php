<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CashSessionService
{
    /**
     * Abre un nuevo turno de caja para el cajero en su sucursal.
     */
    public function openSession(
        int $branchId,
        int $userId,
        float $openingAmount,
        ?string $notes = null
    ): CashSession {
        if ($openingAmount < 0) {
            throw new InvalidArgumentException('El monto inicial de caja no puede ser negativo.');
        }

        $user = User::findOrFail($userId);
        if (! $user->hasGlobalBranchAccess() && (int) $user->branch_id !== $branchId) {
            throw new InvalidArgumentException('No tienes permiso para abrir caja en otra sucursal.');
        }

        return DB::transaction(function () use ($branchId, $userId, $openingAmount, $notes): CashSession {
            $existing = CashSession::query()
                ->where('branch_id', $branchId)
                ->where('user_id', $userId)
                ->where('status', 'abierta')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw new InvalidArgumentException('Ya tienes una sesión de caja abierta en esta sucursal.');
            }

            return CashSession::create([
                'branch_id' => $branchId,
                'user_id' => $userId,
                'opened_at' => now(),
                'opening_amount' => $openingAmount,
                'status' => 'abierta',
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Registra un ingreso o retiro menor de efectivo durante el turno abierto.
     */
    public function recordMovement(
        CashSession $session,
        int $userId,
        string $type,
        float $amount,
        string $reason
    ): CashMovement {
        if (! in_array($type, ['ingreso', 'retiro'], true)) {
            throw new InvalidArgumentException("Tipo de movimiento de caja inválido: {$type}.");
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('El monto debe ser mayor que cero.');
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Debe especificar el motivo del movimiento de caja.');
        }

        return DB::transaction(function () use ($session, $userId, $type, $amount, $cleanReason): CashMovement {
            $lockedSession = CashSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            $actor = User::findOrFail($userId);
            $canOperate = $actor->hasGlobalBranchAccess()
                || ($actor->hasRole('encargado_sucursal') && (int) $actor->branch_id === (int) $lockedSession->branch_id)
                || ((int) $lockedSession->user_id === $userId && $actor->canAccessBranch((int) $lockedSession->branch_id));

            if (! $canOperate) {
                throw new InvalidArgumentException('No tienes permiso para registrar movimientos en el turno de otra empleada.');
            }

            if ($lockedSession->status !== 'abierta') {
                throw new InvalidArgumentException('Solo se pueden registrar movimientos en un turno abierto.');
            }

            return CashMovement::create([
                'cash_session_id' => $lockedSession->id,
                'user_id' => $userId,
                'type' => $type,
                'amount' => round($amount, 2),
                'reason' => $cleanReason,
            ]);
        });
    }

    /**
     * Calcula el efectivo esperado en gaveta para el turno:
     * Fondo inicial + pagos en efectivo recibidos - vueltos entregados + ingresos - retiros.
     */
    public function calculateExpectedCash(CashSession $session): float
    {
        $opening = (float) $session->opening_amount;

        $cashPayments = (float) OrderPayment::query()
            ->where('payment_method', 'efectivo')
            ->whereHas('order', function ($query) use ($session): void {
                $query->where('cash_session_id', $session->id)
                    ->where('order_status', 'completado');
            })
            ->sum('amount');

        $changeGiven = (float) $session->orders()
            ->where('order_status', 'completado')
            ->sum('change_given');

        $ingresos = (float) $session->movements()
            ->where('type', 'ingreso')
            ->sum('amount');

        $retiros = (float) $session->movements()
            ->where('type', 'retiro')
            ->sum('amount');

        return round($opening + $cashPayments - $changeGiven + $ingresos - $retiros, 2);
    }

    /**
     * Cierra el turno de caja:
     * El cajero ingresa únicamente el efectivo físico contado (sin ver el esperado),
     * y el sistema calcula automáticamente expected_cash y difference (sobrante/faltante).
     */
    public function closeSessionBlind(
        CashSession $session,
        float $countedCash,
        ?string $notes = null
    ): CashSession {
        if ($countedCash <= 0) {
            throw new InvalidArgumentException('Debes ingresar el efectivo contado en caja (mayor a Q0.00) para cerrar el turno.');
        }

        return DB::transaction(function () use ($session, $countedCash, $notes): CashSession {
            $lockedSession = CashSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($lockedSession->status !== 'abierta') {
                throw new InvalidArgumentException('Esta sesión de caja ya se encuentra cerrada.');
            }

            $expectedCash = $this->calculateExpectedCash($lockedSession);
            $counted = round($countedCash, 2);
            $difference = round($counted - $expectedCash, 2);

            $lockedSession->update([
                'closed_at' => now(),
                'expected_cash' => $expectedCash,
                'counted_cash' => $counted,
                'difference' => $difference,
                'status' => 'cerrada',
                'notes' => $notes ?? $lockedSession->notes,
            ]);

            return $lockedSession->fresh(['branch', 'user', 'movements']);
        });
    }

    /**
     * Genera el resumen completo de ventas, métodos de pago, FEL y movimientos
     * para imprimir el Corte Z de un turno o exportarlo a Excel.
     *
     * @return array<string, mixed>
     */
    public function buildSessionSummary(CashSession $session): array
    {
        $session->loadMissing(['branch', 'user', 'movements']);

        $completedOrders = Order::query()
            ->where('cash_session_id', $session->id)
            ->where('order_status', 'completado');

        $voidedOrders = Order::query()
            ->where('cash_session_id', $session->id)
            ->where('order_status', 'anulado');

        $ordersCount = (clone $completedOrders)->count();
        $voidedOrdersCount = (clone $voidedOrders)->count();
        $grossSales = round((float) (clone $completedOrders)->sum('total'), 2);
        $discountsTotal = round((float) (clone $completedOrders)->sum('discount_amount'), 2);
        $voidedSales = round((float) (clone $voidedOrders)->sum('total'), 2);
        $netSales = $grossSales;

        $paymentTotals = OrderPayment::query()
            ->selectRaw('payment_method, SUM(amount) as total_amount')
            ->whereHas('order', function ($query) use ($session): void {
                $query->where('cash_session_id', $session->id)
                    ->where('order_status', 'completado');
            })
            ->groupBy('payment_method')
            ->pluck('total_amount', 'payment_method');

        $cashReceived = round((float) ($paymentTotals['efectivo'] ?? 0), 2);
        $changeGiven = round((float) (clone $completedOrders)->sum('change_given'), 2);
        $cashNet = round($cashReceived - $changeGiven, 2);
        $cardSales = round((float) ($paymentTotals['tarjeta_pos'] ?? 0), 2);
        $transferSales = round((float) ($paymentTotals['transferencia'] ?? 0), 2);

        $movements = $session->movements()
            ->with('user')
            ->orderBy('created_at')
            ->get();

        $ingresosTotal = round((float) $movements->where('type', 'ingreso')->sum('amount'), 2);
        $retirosTotal = round((float) $movements->where('type', 'retiro')->sum('amount'), 2);

        $openingAmount = round((float) $session->opening_amount, 2);
        $expectedCash = $session->status === 'cerrada' && $session->expected_cash !== null
            ? round((float) $session->expected_cash, 2)
            : $this->calculateExpectedCash($session);

        $felCounts = Invoice::query()
            ->selectRaw('fel_status, COUNT(*) as qty')
            ->whereHas('order', fn ($q) => $q->where('cash_session_id', $session->id))
            ->groupBy('fel_status')
            ->pluck('qty', 'fel_status');

        return [
            'orders_count' => $ordersCount,
            'voided_orders_count' => $voidedOrdersCount,
            'gross_sales' => $grossSales,
            'discounts_total' => $discountsTotal,
            'voided_sales' => $voidedSales,
            'net_sales' => $netSales,
            'cash_received' => $cashReceived,
            'change_given' => $changeGiven,
            'cash_net' => $cashNet,
            'card_sales' => $cardSales,
            'transfer_sales' => $transferSales,
            'ingresos_total' => $ingresosTotal,
            'retiros_total' => $retirosTotal,
            'movements' => $movements,
            'opening_amount' => $openingAmount,
            'expected_cash' => $expectedCash,
            'counted_cash' => $session->counted_cash !== null ? round((float) $session->counted_cash, 2) : null,
            'difference' => $session->difference !== null ? round((float) $session->difference, 2) : null,
            'fel_certified_count' => (int) ($felCounts['certified'] ?? 0),
            'fel_cancelled_count' => (int) ($felCounts['cancelled'] ?? 0),
        ];
    }
}

