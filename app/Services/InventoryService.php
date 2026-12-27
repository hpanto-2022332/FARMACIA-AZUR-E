<?php

namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class InventoryService
{
    /**
     * Elimina de forma segura un lote de inventario (uso exclusivo Super Admin).
     * Bloquea la eliminación si existen ventas, devoluciones o traslados asociados.
     */
    public function deleteInventoryBatchAsAdmin(InventoryBatch $batch): void
    {
        $hasSalesOrReturns = InventoryMovement::query()
            ->where('inventory_batch_id', $batch->id)
            ->whereIn('type', ['venta_pos', 'venta_online', 'devolucion'])
            ->exists();

        $hasTransfers = DB::table('stock_transfer_items')
            ->where('inventory_batch_id', $batch->id)
            ->exists();

        if ($hasSalesOrReturns || $hasTransfers) {
            throw new RuntimeException(
                'No se puede eliminar este lote porque tiene ventas o traslados registrados en Kardex. Usa "Movimiento / Ajuste" o baja por vencimiento.'
            );
        }

        DB::transaction(function () use ($batch): void {
            InventoryMovement::query()
                ->where('inventory_batch_id', $batch->id)
                ->delete();

            $batch->delete();
        });
    }

    /**
     * Elimina de forma segura un producto del catálogo junto con sus lotes sin ventas (uso exclusivo Super Admin).
     * Bloquea la eliminación si el producto ya tiene ventas o traslados históricos.
     */
    public function deleteProductAsAdmin(Product $product): void
    {
        $hasOrders = DB::table('order_items')
            ->where('product_id', $product->id)
            ->exists();

        $hasTransfers = DB::table('stock_transfer_items')
            ->where('product_id', $product->id)
            ->exists();

        if ($hasOrders || $hasTransfers) {
            throw new RuntimeException(
                'No se puede eliminar este producto porque ya tiene ventas o traslados registrados. Desactívalo con el interruptor "Activo" para ocultarlo de Caja.'
            );
        }

        DB::transaction(function () use ($product): void {
            $batchIds = InventoryBatch::query()
                ->where('product_id', $product->id)
                ->pluck('id');

            if ($batchIds->isNotEmpty()) {
                $hasSalesMovements = InventoryMovement::query()
                    ->whereIn('inventory_batch_id', $batchIds)
                    ->whereIn('type', ['venta_pos', 'venta_online', 'devolucion'])
                    ->exists();

                if ($hasSalesMovements) {
                    throw new RuntimeException(
                        'No se puede eliminar este producto porque sus lotes tienen ventas o devoluciones registradas en Kardex. Desactívalo con el interruptor "Activo" para ocultarlo de Caja.'
                    );
                }

                InventoryMovement::query()
                    ->whereIn('inventory_batch_id', $batchIds)
                    ->delete();

                InventoryBatch::query()
                    ->whereIn('id', $batchIds)
                    ->delete();
            }

            $product->delete();
        });
    }

    /**
     * Verifica en servidor que el usuario tenga permiso sobre la sucursal indicada.
     */
    protected function assertBranchAccess(int $userId, int $branchId): void
    {
        $user = User::findOrFail($userId);

        if (! $user->canAccessBranch($branchId)) {
            throw new InvalidArgumentException('No tienes permiso para modificar inventario de otra sucursal.');
        }
    }

    /**
     * Ingresa existencias capturadas como cajas + blísters sueltos + unidades sueltas y las convierte
     * a unidades base según el empaque definido en el producto (genera lote y movimiento de Kardex).
     *
     * @param  array{product_id:int, branch_id:int, boxes?:int, blisters?:int, units?:int, batch_number:string, expiration_date:string, cost_price?:float, notes?:string|null}  $data
     */
    public function registerStockByPacks(array $data, int $userId): InventoryBatch
    {
        $this->assertBranchAccess($userId, (int) $data['branch_id']);

        $product = Product::query()->findOrFail((int) $data['product_id']);

        $boxes = max(0, (int) ($data['boxes'] ?? 0));
        $blisters = max(0, (int) ($data['blisters'] ?? 0));
        $units = max(0, (int) ($data['units'] ?? 0));

        $unitsPerBox = (int) ($product->units_per_box ?: $product->unitsForPackType('caja'));
        $unitsPerBlister = (int) ($product->units_per_blister ?: 0);

        if ($boxes > 0 && $unitsPerBox <= 1) {
            throw new InvalidArgumentException('Este producto no tiene definidas las unidades por caja. Edítalo en "Empaque y conversiones" antes de ingresar cajas.');
        }

        if ($blisters > 0 && $unitsPerBlister <= 1) {
            throw new InvalidArgumentException('Este producto no tiene definidas las unidades por blíster. Edítalo en "Empaque y conversiones" antes de ingresar blísters.');
        }

        $baseQuantity = ($boxes * max(1, $unitsPerBox)) + ($blisters * max(1, $unitsPerBlister)) + $units;

        if ($baseQuantity <= 0) {
            throw new InvalidArgumentException('Indica al menos una caja, un blíster o una unidad para ingresar.');
        }

        $detail = [];
        if ($boxes > 0) {
            $detail[] = "{$boxes} caja(s)";
        }
        if ($blisters > 0) {
            $detail[] = "{$blisters} blíster(es)";
        }
        if ($units > 0) {
            $detail[] = "{$units} unidad(es)";
        }

        return $this->registerBatchEntry([
            'product_id' => $product->id,
            'branch_id' => (int) $data['branch_id'],
            'batch_number' => $data['batch_number'],
            'expiration_date' => $data['expiration_date'],
            'quantity' => $baseQuantity,
            'cost_price' => (float) ($data['cost_price'] ?? 0),
            'notes' => ($data['notes'] ?? 'Ingreso manual de existencias') . ' (' . implode(' + ', $detail) . ')',
        ], $userId);
    }

    /**
     * Registra el ingreso de un lote nuevo (o suma stock si el lote ya existe en esa sucursal)
     * convirtiendo automáticamente si se eligió una presentación (ej. Cajas -> unidades base)
     * y generando el movimiento en el Kardex.
     */
    public function registerBatchEntry(array $data, int $userId): InventoryBatch
    {
        $this->assertBranchAccess($userId, (int) $data['branch_id']);

        $rawQuantity = (int) $data['quantity'];

        if ($rawQuantity <= 0) {
            throw new InvalidArgumentException('La cantidad de entrada debe ser mayor que cero.');
        }

        // Si el bodeguero seleccionó una presentación (ej. Caja x100), multiplicamos por units_per_pack.
        $unitsPerPack = 1;
        $presentationNote = '';

        if (! empty($data['product_presentation_id'])) {
            $presentation = ProductPresentation::query()
                ->where('product_id', $data['product_id'])
                ->findOrFail($data['product_presentation_id']);

            $unitsPerPack = max(1, (int) $presentation->units_per_pack);
            $presentationNote = " ({$rawQuantity} x {$presentation->name})";
        }

        $baseQuantity = $rawQuantity * $unitsPerPack;
        $baseCostPrice = $unitsPerPack > 1
            ? round((float) $data['cost_price'] / $unitsPerPack, 4)
            : (float) $data['cost_price'];

        return DB::transaction(function () use ($data, $baseQuantity, $baseCostPrice, $presentationNote, $userId): InventoryBatch {
            // Bloqueamos el registro del lote si ya existe para evitar condiciones de carrera.
            $batch = InventoryBatch::query()
                ->where('branch_id', $data['branch_id'])
                ->where('product_id', $data['product_id'])
                ->where('batch_number', $data['batch_number'])
                ->lockForUpdate()
                ->first();

            if ($batch) {
                $batch->quantity += $baseQuantity;
                $batch->cost_price = $baseCostPrice;
                $batch->expiration_date = $data['expiration_date'];
                $batch->save();
            } else {
                $batch = InventoryBatch::create([
                    'branch_id' => $data['branch_id'],
                    'product_id' => $data['product_id'],
                    'batch_number' => $data['batch_number'],
                    'expiration_date' => $data['expiration_date'],
                    'quantity' => $baseQuantity,
                    'cost_price' => $baseCostPrice,
                ]);
            }

            InventoryMovement::create([
                'branch_id' => $batch->branch_id,
                'inventory_batch_id' => $batch->id,
                'user_id' => $userId,
                'type' => 'entrada',
                'quantity' => $baseQuantity,
                'notes' => ($data['notes'] ?? 'Ingreso de lote al inventario') . $presentationNote,
            ]);

            return $batch;
        });
    }

    /**
     * Ajusta el stock de un lote al conteo físico exacto (cajas + blísters + unidades),
     * validando sucursal y dejando trazabilidad automática como 'ajuste' en Kardex.
     *
     * @return array{batch: InventoryBatch, previous: int, new: int, delta: int}
     */
    public function setBatchExactStock(
        int $batchId,
        int $boxes,
        int $blisters,
        int $units,
        int $userId,
        string $reason
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Indica el motivo de la corrección de existencias.');
        }

        if ($boxes < 0 || $blisters < 0 || $units < 0) {
            throw new InvalidArgumentException('Las cantidades no pueden ser negativas.');
        }

        return DB::transaction(function () use ($batchId, $boxes, $blisters, $units, $userId, $cleanReason): array {
            $batch = InventoryBatch::whereKey($batchId)
                ->with('product')
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertBranchAccess($userId, (int) $batch->branch_id);

            $product = $batch->product;
            $unitsPerBox = (int) ($product?->units_per_box ?: ($product?->unitsForPackType('caja') ?? 0));
            $unitsPerBlister = ($product && Product::usesBlisters($product->pharmaceutical_form))
                ? (int) ($product->units_per_blister ?: 0)
                : 0;

            if ($boxes > 0 && $unitsPerBox <= 1) {
                throw new InvalidArgumentException('Este producto no tiene definidas las unidades por caja.');
            }

            if ($blisters > 0 && $unitsPerBlister <= 1) {
                throw new InvalidArgumentException('Este producto no tiene definidas las unidades por blíster.');
            }

            $newQuantity = ($boxes * max(1, $unitsPerBox)) + ($blisters * max(1, $unitsPerBlister)) + $units;
            $previousQuantity = (int) $batch->quantity;
            $delta = $newQuantity - $previousQuantity;

            if ($delta !== 0) {
                $batch->quantity = $newQuantity;
                $batch->save();

                $prevFmt = $product ? $product->formatBaseUnits($previousQuantity) : "{$previousQuantity} u.";
                $newFmt = $product ? $product->formatBaseUnits($newQuantity) : "{$newQuantity} u.";

                InventoryMovement::create([
                    'branch_id' => $batch->branch_id,
                    'inventory_batch_id' => $batch->id,
                    'user_id' => $userId,
                    'type' => 'ajuste',
                    'quantity' => $delta,
                    'notes' => "Corrección de existencias ({$prevFmt} -> {$newFmt}): {$cleanReason}",
                ]);
            }

            return [
                'batch' => $batch->fresh(),
                'previous' => $previousQuantity,
                'new' => $newQuantity,
                'delta' => $delta,
            ];
        });
    }

    /**
     * Ajusta el stock de un lote específico dentro de una transacción con bloqueo pesimista
     * y registra el movimiento correspondiente en el Kardex.
     */
    public function adjustBatchStock(
        int $batchId,
        int $deltaQuantity,
        string $type,
        int $userId,
        ?string $notes = null,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): InventoryBatch {
        $allowedTypes = ['entrada', 'salida', 'venta', 'venta_pos', 'venta_online', 'devolucion', 'ajuste', 'vencido'];

        if (! in_array($type, $allowedTypes, true)) {
            throw new InvalidArgumentException("Tipo de movimiento inválido: {$type}.");
        }

        if ($deltaQuantity === 0) {
            throw new InvalidArgumentException('La cantidad del movimiento no puede ser cero.');
        }

        return DB::transaction(function () use (
            $batchId,
            $deltaQuantity,
            $type,
            $userId,
            $notes,
            $referenceType,
            $referenceId
        ): InventoryBatch {
            // Bloqueo pesimista para garantizar integridad de stock ante peticiones concurrentes.
            $batch = InventoryBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();

            $this->assertBranchAccess($userId, (int) $batch->branch_id);

            if (in_array($type, ['salida', 'venta', 'venta_pos', 'venta_online', 'vencido'], true)) {
                if ($deltaQuantity <= 0) {
                    throw new InvalidArgumentException('La cantidad de salida debe ser mayor que cero.');
                }
                $newQuantity = $batch->quantity - $deltaQuantity;
                $recordedQuantity = $deltaQuantity;
            } elseif (in_array($type, ['entrada', 'devolucion'], true)) {
                $added = abs($deltaQuantity);
                $newQuantity = $batch->quantity + $added;
                $recordedQuantity = $added;
            } else {
                // Ajuste manual (permite incremento o decremento según el signo recibido).
                $newQuantity = $batch->quantity + $deltaQuantity;
                $recordedQuantity = $deltaQuantity;
            }

            if ($newQuantity < 0) {
                throw new InvalidArgumentException(
                    "Stock insuficiente en el lote {$batch->batch_number}. Disponible: {$batch->quantity}."
                );
            }

            $batch->quantity = $newQuantity;
            $batch->save();

            InventoryMovement::create([
                'branch_id' => $batch->branch_id,
                'inventory_batch_id' => $batch->id,
                'user_id' => $userId,
                'type' => $type,
                'quantity' => $recordedQuantity,
                'notes' => $notes,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ]);

            return $batch;
        });
    }

    /**
     * Descuenta stock de un producto en una sucursal aplicando el principio FEFO
     * (Primero en vencer, primero en salir) con bloqueo pesimista.
     *
     * @return array<int, InventoryMovement>
     */
    public function dispatchStockFefo(
        int $branchId,
        int $productId,
        int $quantityNeeded,
        string $type,
        int $userId,
        ?string $notes = null,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): array {
        if ($quantityNeeded <= 0) {
            throw new InvalidArgumentException('La cantidad solicitada debe ser mayor que cero.');
        }

        if (! in_array($type, ['salida', 'venta', 'venta_pos', 'venta_online'], true)) {
            throw new InvalidArgumentException("Tipo de despacho FEFO inválido: {$type}.");
        }

        return DB::transaction(function () use (
            $branchId,
            $productId,
            $quantityNeeded,
            $type,
            $userId,
            $notes,
            $referenceType,
            $referenceId
        ): array {
            // Obtenemos lotes no vencidos con existencia, ordenados por fecha de vencimiento (FEFO).
            $batches = InventoryBatch::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->where('quantity', '>', 0)
                ->whereDate('expiration_date', '>=', now()->toDateString())
                ->fefo()
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $totalAvailable = (int) $batches->sum('quantity');

            if ($totalAvailable < $quantityNeeded) {
                throw new InvalidArgumentException(
                    "Stock insuficiente para despachar {$quantityNeeded} unidades. Disponible: {$totalAvailable}."
                );
            }

            $remaining = $quantityNeeded;
            $movements = [];

            foreach ($batches as $batch) {
                if ($remaining <= 0) {
                    break;
                }

                $deduct = min($batch->quantity, $remaining);
                $batch->quantity -= $deduct;
                $batch->save();

                $movements[] = InventoryMovement::create([
                    'branch_id' => $branchId,
                    'inventory_batch_id' => $batch->id,
                    'user_id' => $userId,
                    'type' => $type,
                    'quantity' => $deduct,
                    'notes' => $notes ?? 'Despacho automático FEFO',
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                ]);

                $remaining -= $deduct;
            }

            return $movements;
        });
    }

    /**
     * Despacha un traslado entre sucursales: descuenta el stock de origen
     * y genera los movimientos 'traslado_salida' en el Kardex.
     */
    public function sendTransfer(StockTransfer $transfer, int $userId): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $userId): StockTransfer {
            $lockedTransfer = StockTransfer::whereKey($transfer->id)
                ->lockForUpdate()
                ->with('items')
                ->firstOrFail();

            if ($lockedTransfer->status !== 'pendiente') {
                throw new InvalidArgumentException('Solo se pueden despachar traslados en estado pendiente.');
            }

            if ($lockedTransfer->from_branch_id === $lockedTransfer->to_branch_id) {
                throw new InvalidArgumentException('La sucursal de origen y destino deben ser distintas.');
            }

            if ($lockedTransfer->items->isEmpty()) {
                throw new InvalidArgumentException('El traslado debe contener al menos un producto.');
            }

            foreach ($lockedTransfer->items as $item) {
                $sourceBatch = InventoryBatch::whereKey($item->inventory_batch_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $sourceBatch->branch_id !== (int) $lockedTransfer->from_branch_id) {
                    throw new InvalidArgumentException(
                        "El lote {$sourceBatch->batch_number} no pertenece a la sucursal de origen."
                    );
                }

                if ($sourceBatch->quantity < $item->quantity) {
                    throw new InvalidArgumentException(
                        "Stock insuficiente en el lote {$sourceBatch->batch_number}. Disponible: {$sourceBatch->quantity}."
                    );
                }

                $sourceBatch->quantity -= $item->quantity;
                $sourceBatch->save();

                InventoryMovement::create([
                    'branch_id' => $lockedTransfer->from_branch_id,
                    'inventory_batch_id' => $sourceBatch->id,
                    'user_id' => $userId,
                    'type' => 'traslado_salida',
                    'quantity' => $item->quantity,
                    'notes' => "Traslado #{$lockedTransfer->id} hacia sucursal destino",
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $lockedTransfer->id,
                ]);
            }

            $lockedTransfer->update([
                'status' => 'en_transito',
                'approved_by' => $userId,
            ]);

            return $lockedTransfer->fresh(['fromBranch', 'toBranch', 'items']);
        });
    }

    /**
     * Confirma la recepción de un traslado en la sucursal destino:
     * suma o crea el lote en destino y registra 'traslado_entrada' en el Kardex.
     */
    public function receiveTransfer(StockTransfer $transfer, int $userId): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $userId): StockTransfer {
            $lockedTransfer = StockTransfer::whereKey($transfer->id)
                ->lockForUpdate()
                ->with('items')
                ->firstOrFail();

            if ($lockedTransfer->status !== 'en_transito') {
                throw new InvalidArgumentException('Solo se pueden recibir traslados que estén en tránsito.');
            }

            foreach ($lockedTransfer->items as $item) {
                $sourceBatch = InventoryBatch::findOrFail($item->inventory_batch_id);

                // Buscamos si ya existe el mismo lote en la sucursal destino, bloqueándolo para sumar.
                $destBatch = InventoryBatch::query()
                    ->where('branch_id', $lockedTransfer->to_branch_id)
                    ->where('product_id', $item->product_id)
                    ->where('batch_number', $sourceBatch->batch_number)
                    ->lockForUpdate()
                    ->first();

                if ($destBatch) {
                    $destBatch->quantity += $item->quantity;
                    $destBatch->save();
                } else {
                    $destBatch = InventoryBatch::create([
                        'branch_id' => $lockedTransfer->to_branch_id,
                        'product_id' => $item->product_id,
                        'batch_number' => $sourceBatch->batch_number,
                        'expiration_date' => $sourceBatch->expiration_date,
                        'quantity' => $item->quantity,
                        'cost_price' => $sourceBatch->cost_price,
                    ]);
                }

                InventoryMovement::create([
                    'branch_id' => $lockedTransfer->to_branch_id,
                    'inventory_batch_id' => $destBatch->id,
                    'user_id' => $userId,
                    'type' => 'traslado_entrada',
                    'quantity' => $item->quantity,
                    'notes' => "Recepción de traslado #{$lockedTransfer->id}",
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $lockedTransfer->id,
                ]);
            }

            $lockedTransfer->update([
                'status' => 'recibido',
            ]);

            return $lockedTransfer->fresh(['fromBranch', 'toBranch', 'items']);
        });
    }
}

