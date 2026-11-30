<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\OrderPayment;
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
     * Cierra la caja mediante arqueo ciego:
     * El cajero ingresa únicamente el efectivo físico contado (sin ver el esperado),
     * y el sistema calcula automáticamente expected_cash y difference (sobrante/faltante).
     */
    public function closeSessionBlind(
        CashSession $session,
        float $countedCash,
        ?string $notes = null
    ): CashSession {
        if ($countedCash < 0) {
            throw new InvalidArgumentException('El efectivo contado no puede ser negativo.');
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
}

