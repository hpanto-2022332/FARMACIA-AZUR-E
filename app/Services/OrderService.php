<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\MonthlyClosing;
use App\Models\Customer;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderService
{
    public function __construct(
        protected CashSessionService $cashSessionService,
        protected FelService $felService,
    ) {}

    public function openCashSession(
        int $branchId,
        int $userId,
        float $openingAmount,
        ?string $notes = null
    ): CashSession {
        return $this->cashSessionService->openSession($branchId, $userId, $openingAmount, $notes);
    }

    public function closeCashSession(
        CashSession $session,
        float $countedCash,
        ?string $notes = null
    ): CashSession {
        return $this->cashSessionService->closeSessionBlind($session, $countedCash, $notes);
    }

    /**
     * Procesa una venta rápida en mostrador (POS):
     * 1. Dentro de DB::transaction() descuenta stock por FEFO (lockForUpdate), registra orden, pagos y Kardex.
     * 2. Fuera de la transacción de stock solicita la certificación FEL (para no trabar la caja si falla internet/SAT).
     */
    public function processPosSale(array $payload, int $cashierId): Order
    {
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $items = $payload['items'] ?? [];

        if ($branchId <= 0) {
            throw new InvalidArgumentException('Debe seleccionar una sucursal válida para vender.');
        }

        $cashier = User::findOrFail($cashierId);
        if (! $cashier->hasGlobalBranchAccess() && (int) $cashier->branch_id !== $branchId) {
            throw new InvalidArgumentException('No tienes permiso para vender en otra sucursal.');
        }

        if (empty($items)) {
            throw new InvalidArgumentException('El carrito de venta está vacío.');
        }

        $rawPayments = $payload['payments'] ?? [];
        if (empty($rawPayments)) {
            $singleMethod = $payload['payment_method'] ?? 'efectivo';
            $rawPayments = [[
                'payment_method' => $singleMethod === 'tarjeta' ? 'tarjeta_pos' : $singleMethod,
                'amount' => $payload['amount_received'] ?? null,
                'reference_number' => $payload['reference_number'] ?? null,
            ]];
        }

        $allowedMethods = ['efectivo', 'tarjeta_pos', 'transferencia'];
        $rawNit = strtoupper(trim((string) ($payload['nit'] ?? 'CF')));
        $customerName = trim((string) ($payload['customer_name'] ?? ''));
        $customerAddress = trim((string) ($payload['customer_address'] ?? 'Ciudad'));

        $order = DB::transaction(function () use (
            $payload,
            $branchId,
            $items,
            $rawPayments,
            $allowedMethods,
            $rawNit,
            $customerName,
            $cashierId
        ): Order {
            $customerId = null;

            if ($rawNit !== '' && $rawNit !== 'CF' && $rawNit !== 'C/F') {
                $customer = Customer::updateOrCreate(
                    ['nit' => $rawNit],
                    ['name' => $customerName !== '' ? $customerName : "Cliente NIT {$rawNit}"]
                );
                $customerId = $customer->id;
            }

            $openSession = CashSession::query()
                ->where('branch_id', $branchId)
                ->where('user_id', $cashierId)
                ->where('status', 'abierta')
                ->lockForUpdate()
                ->first();

            if (! $openSession) {
                throw new InvalidArgumentException(
                    'Debe abrir un turno de caja en esta sucursal antes de registrar una venta POS.'
                );
            }

            $preparedLines = [];
            $neededByProduct = [];
            $neededByBatch = [];

            foreach ($items as $cartItem) {
                $productId = (int) ($cartItem['product_id'] ?? 0);
                $presentationId = (int) ($cartItem['product_presentation_id'] ?? 0);
                $packQuantity = (int) ($cartItem['quantity'] ?? 0);
                $requestedBatchId = ! empty($cartItem['inventory_batch_id']) ? (int) $cartItem['inventory_batch_id'] : null;

                if ($productId <= 0 || $packQuantity <= 0) {
                    throw new InvalidArgumentException('Cantidad o producto inválido en el carrito.');
                }

                $product = Product::findOrFail($productId);

                $presentation = $presentationId > 0
                    ? ProductPresentation::where('product_id', $product->id)->findOrFail($presentationId)
                    : $product->presentations()->where('is_active', true)->orderBy('units_per_pack')->firstOrFail();

                $unitsNeeded = $packQuantity * max(1, (int) $presentation->units_per_pack);
                $neededByProduct[$product->id] = ($neededByProduct[$product->id] ?? 0) + $unitsNeeded;

                if ($requestedBatchId !== null) {
                    $neededByBatch[$requestedBatchId] = ($neededByBatch[$requestedBatchId] ?? 0) + $unitsNeeded;
                }

                $preparedLines[] = [
                    'product' => $product,
                    'presentation' => $presentation,
                    'inventory_batch_id' => $requestedBatchId,
                    'pack_quantity' => $packQuantity,
                    'units_needed' => $unitsNeeded,
                    'unit_price' => (float) $presentation->price,
                    'line_subtotal' => round($packQuantity * (float) $presentation->price, 2),
                ];
            }

            // Orden determinístico global por product_id para evitar deadlocks InnoDB.
            ksort($neededByProduct);

            $lockedBatchesByProduct = [];
            $lockedBatchesById = [];
            $today = now()->toDateString();
            foreach ($neededByProduct as $productId => $totalNeeded) {
                $batches = InventoryBatch::query()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $productId)
                    ->where('quantity', '>', 0)
                    ->where('expiration_date', '>=', $today)
                    ->fefo()
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();

                $available = (int) $batches->sum('quantity');
                if ($available < $totalNeeded) {
                    $productName = Product::find($productId)?->name ?? "ID {$productId}";
                    throw new InvalidArgumentException(
                        "Stock insuficiente para {$productName} en esta sucursal. Requerido: {$totalNeeded} u., disponible: {$available} u."
                    );
                }

                $lockedBatchesByProduct[$productId] = $batches;
                foreach ($batches as $batch) {
                    $lockedBatchesById[$batch->id] = $batch;
                }
            }

            // Validación estricta de lotes específicos solicitados (misma sucursal, producto, vigente y stock).
            foreach ($preparedLines as $line) {
                $batchId = $line['inventory_batch_id'];
                if ($batchId === null) {
                    continue;
                }

                $batch = $lockedBatchesById[$batchId] ?? null;
                if (! $batch || (int) $batch->product_id !== (int) $line['product']->id) {
                    throw new InvalidArgumentException(
                        "El lote seleccionado para {$line['product']->name} no está vigente o no pertenece a esta sucursal."
                    );
                }

                $batchRequested = $neededByBatch[$batchId] ?? 0;
                if ((int) $batch->quantity < $batchRequested) {
                    throw new InvalidArgumentException(
                        "Stock insuficiente en el lote {$batch->batch_number} de {$line['product']->name}. Requerido: {$batchRequested} u., disponible: {$batch->quantity} u."
                    );
                }
            }

            $orderNumber = sprintf(
                'POS-%02d-%s-%s',
                $branchId,
                now()->format('YmdHis'),
                strtoupper(Str::random(6))
            );

            $order = Order::create([
                'order_number' => $orderNumber,
                'channel' => 'pos',
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'cashier_id' => $cashierId,
                'cash_session_id' => $openSession?->id,
                'delivery_type' => 'in_store',
                'payment_method' => 'efectivo',
                'order_status' => 'completado',
                'subtotal' => 0,
                'delivery_fee' => 0,
                'total' => 0,
                'amount_received' => 0,
                'change_given' => 0,
                'notes' => $payload['notes'] ?? null,
            ]);

            $subtotal = 0.0;
            $discountCartLines = [];

            // Descontamos primero líneas con lote específico, y luego el resto por FEFO.
            usort(
                $preparedLines,
                fn (array $a, array $b): int => ($a['inventory_batch_id'] !== null ? 0 : 1) <=> ($b['inventory_batch_id'] !== null ? 0 : 1)
            );

            foreach ($preparedLines as $line) {
                $product = $line['product'];
                $presentation = $line['presentation'];
                $unitsNeeded = $line['units_needed'];
                $requestedBatchId = $line['inventory_batch_id'];
                $remainingUnits = $unitsNeeded;
                $remainingSubtotal = $line['line_subtotal'];
                $remainingPacks = $line['pack_quantity'];
                $subtotal += $line['line_subtotal'];
                $discountCartLines[] = [
                    'product_id' => $product->id,
                    'product_presentation_id' => $presentation->id,
                    'pack_type' => $presentation->pack_type,
                    'inventory_batch_id' => $requestedBatchId,
                    'quantity' => $line['pack_quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_subtotal' => $line['line_subtotal'],
                ];

                if ($requestedBatchId !== null) {
                    $batch = $lockedBatchesById[$requestedBatchId];
                    $batch->quantity -= $unitsNeeded;
                    $batch->save();

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'product_presentation_id' => $presentation->id,
                        'inventory_batch_id' => $batch->id,
                        'quantity' => $line['pack_quantity'],
                        'units_deducted' => $unitsNeeded,
                        'unit_price' => $line['unit_price'],
                        'subtotal' => $line['line_subtotal'],
                    ]);

                    InventoryMovement::create([
                        'branch_id' => $branchId,
                        'inventory_batch_id' => $batch->id,
                        'user_id' => $cashierId,
                        'type' => 'venta_pos',
                        'quantity' => $unitsNeeded,
                        'notes' => "Venta POS {$order->order_number} ({$presentation->name} — Lote {$batch->batch_number})",
                        'reference_type' => Order::class,
                        'reference_id' => $order->id,
                    ]);

                    continue;
                }

                foreach ($lockedBatchesByProduct[$product->id] as $batch) {
                    if ($remainingUnits <= 0) {
                        break;
                    }
                    if ($batch->quantity <= 0) {
                        continue;
                    }

                    $takeUnits = min($batch->quantity, $remainingUnits);
                    $batch->quantity -= $takeUnits;
                    $batch->save();

                    $isLastSlice = ($remainingUnits - $takeUnits) === 0;
                    $sliceSubtotal = $isLastSlice
                        ? round($remainingSubtotal, 2)
                        : round($line['line_subtotal'] * ($takeUnits / $unitsNeeded), 2);
                    $remainingSubtotal -= $sliceSubtotal;

                    $slicePacks = $isLastSlice
                        ? $remainingPacks
                        : min($remainingPacks, max(1, (int) round($line['pack_quantity'] * ($takeUnits / $unitsNeeded))));
                    $remainingPacks = max(0, $remainingPacks - $slicePacks);

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'product_presentation_id' => $presentation->id,
                        'inventory_batch_id' => $batch->id,
                        'quantity' => $slicePacks,
                        'units_deducted' => $takeUnits,
                        'unit_price' => $line['unit_price'],
                        'subtotal' => $sliceSubtotal,
                    ]);

                    InventoryMovement::create([
                        'branch_id' => $branchId,
                        'inventory_batch_id' => $batch->id,
                        'user_id' => $cashierId,
                        'type' => 'venta_pos',
                        'quantity' => $takeUnits,
                        'notes' => "Venta POS {$order->order_number} ({$presentation->name})",
                        'reference_type' => Order::class,
                        'reference_id' => $order->id,
                    ]);

                    $remainingUnits -= $takeUnits;
                }
            }

            $subtotal = round($subtotal, 2);
            $discountId = ! empty($payload['discount_id']) ? (int) $payload['discount_id'] : null;
            $appliedDiscount = null;
            $discountAmount = 0.0;

            if ($discountId) {
                $resolvedDiscount = app(DiscountService::class)->validateAndCalculate(
                    $discountId,
                    $discountCartLines,
                    $branchId,
                    $subtotal
                );
                $appliedDiscount = $resolvedDiscount['discount'];
                $discountAmount = $resolvedDiscount['amount'];
            }

            $total = round(max(0.0, $subtotal - $discountAmount), 2);

            $totalPaid = 0.0;
            $validPayments = [];

            foreach ($rawPayments as $paymentRow) {
                $method = (string) ($paymentRow['payment_method'] ?? 'efectivo');
                if ($method === 'tarjeta') {
                    $method = 'tarjeta_pos';
                }

                if (! in_array($method, $allowedMethods, true)) {
                    throw new InvalidArgumentException("Método de pago inválido: {$method}.");
                }

                $amount = $paymentRow['amount'] !== null && $paymentRow['amount'] !== ''
                    ? round((float) $paymentRow['amount'], 2)
                    : $total;

                if ($amount <= 0) {
                    continue;
                }

                $validPayments[] = [
                    'payment_method' => $method,
                    'amount' => $amount,
                    'reference_number' => $paymentRow['reference_number'] ?? null,
                ];
                $totalPaid += $amount;
            }

            if (empty($validPayments)) {
                throw new InvalidArgumentException('Debe registrar al menos un monto de pago válido.');
            }

            if (round($totalPaid, 2) < $total) {
                throw new InvalidArgumentException(
                    'El monto pagado (Q' . number_format($totalPaid, 2) . ') es menor al total (Q' . number_format($total, 2) . ').'
                );
            }

            foreach ($validPayments as $paymentData) {
                OrderPayment::create([
                    'order_id' => $order->id,
                    'payment_method' => $paymentData['payment_method'],
                    'amount' => $paymentData['amount'],
                    'reference_number' => $paymentData['reference_number'],
                ]);
            }

            $summaryMethod = count($validPayments) > 1
                ? 'mixto'
                : $validPayments[0]['payment_method'];

            $changeGiven = round(max(0, $totalPaid - $total), 2);

            $order->update([
                'payment_method' => $summaryMethod,
                'subtotal' => $subtotal,
                'discount_id' => $appliedDiscount?->id,
                'discount_name' => $appliedDiscount?->name,
                'discount_amount' => $discountAmount,
                'total' => $total,
                'amount_received' => round($totalPaid, 2),
                'change_given' => $changeGiven,
            ]);

            return $order;
        }, 3);

        // Certificación FEL resiliente (solo activa cuando FEL_ENABLED=true o se solicita explícitamente).
        $emitFel = (bool) ($payload['emit_fel'] ?? config('fel.enabled', false));
        if ($emitFel) {
            $this->felService->certifyOrder(
                order: $order,
                receiverNit: $rawNit,
                receiverName: $customerName,
                receiverAddress: $customerAddress !== '' ? $customerAddress : 'Ciudad',
            );
        }

        return $order->fresh(['items.product', 'items.presentation', 'items.inventoryBatch', 'payments', 'invoice', 'branch', 'cashier', 'customer']);
    }

    /**
     * Anula una venta POS completada:
     * - Restringido a Administrador o Encargado de Sucursal.
     * - Devuelve las units_deducted al lote original, registra 'devolucion' en Kardex y anula DTE FEL si existía.
     */
    public function voidPosSale(Order $order, User $actor, string $reason): Order
    {
        if (! $actor->canVoidSales()) {
            throw new InvalidArgumentException(
                'Solo un Administrador o Encargado de Sucursal puede anular ventas.'
            );
        }

        if (! $actor->isSuperAdmin() && (int) $actor->branch_id !== (int) $order->branch_id) {
            throw new InvalidArgumentException(
                'No puedes anular ventas pertenecientes a otra sucursal.'
            );
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Debe indicar el motivo de la anulación.');
        }

        $voidedOrder = DB::transaction(function () use ($order, $actor, $cleanReason): Order {
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->with('items')
                ->firstOrFail();

            if ($lockedOrder->order_status !== 'completado') {
                throw new InvalidArgumentException('Solo se pueden anular ventas en estado completado.');
            }

            $orderDate = $lockedOrder->created_at ?? now();
            $periodClosed = MonthlyClosing::query()
                ->where('year', (int) $orderDate->year)
                ->where('month', (int) $orderDate->month)
                ->where(function ($q) use ($lockedOrder): void {
                    $q->where('branch_id', $lockedOrder->branch_id)
                        ->orWhereNull('branch_id');
                })
                ->exists();

            if ($periodClosed) {
                throw new InvalidArgumentException(
                    'No se puede anular una venta perteneciente a un mes contable ya cerrado.'
                );
            }

            foreach ($lockedOrder->items as $item) {
                if (! $item->inventory_batch_id) {
                    continue;
                }

                $unitsToRestore = (int) ($item->units_deducted ?: $item->quantity);

                $batch = InventoryBatch::whereKey($item->inventory_batch_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $batch->quantity += $unitsToRestore;
                $batch->save();

                InventoryMovement::create([
                    'branch_id' => $lockedOrder->branch_id,
                    'inventory_batch_id' => $batch->id,
                    'user_id' => $actor->id,
                    'type' => 'devolucion',
                    'quantity' => $unitsToRestore,
                    'notes' => "Anulación de venta {$lockedOrder->order_number}: {$cleanReason}",
                    'reference_type' => Order::class,
                    'reference_id' => $lockedOrder->id,
                ]);
            }

            $existingNotes = $lockedOrder->notes ? $lockedOrder->notes . "\n" : '';
            $lockedOrder->update([
                'order_status' => 'anulado',
                'notes' => $existingNotes . "ANULADA por {$actor->name}: {$cleanReason}",
            ]);

            return $lockedOrder;
        });

        // Si la venta tenía una factura FEL certificada, la anulamos ante el certificador.
        $certifiedInvoice = $voidedOrder->invoice;
        if ($certifiedInvoice && $certifiedInvoice->fel_status === 'certified') {
            $this->felService->cancelInvoice($certifiedInvoice, $cleanReason);
        }

        return $voidedOrder->fresh(['items.product', 'items.presentation', 'items.inventoryBatch', 'payments', 'invoice', 'branch', 'cashier', 'customer']);
    }
}
