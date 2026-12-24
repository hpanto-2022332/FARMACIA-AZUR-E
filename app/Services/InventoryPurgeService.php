<?php

namespace App\Services;

use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Laboratory;
use App\Models\Product;
use App\Support\StockAlerts;
use Illuminate\Support\Facades\DB;

class InventoryPurgeService
{
    /** Tipos de movimiento que forman parte del historial contable y protegen el lote en limpieza segura. */
    protected const PROTECTED_MOVEMENT_TYPES = [
        'venta',
        'venta_pos',
        'venta_online',
        'devolucion',
        'traslado_salida',
        'traslado_entrada',
    ];

    public function __construct(
        protected InventoryBackupService $backupService,
    ) {}

    /**
     * Elimina el inventario cargado (productos, lotes y existencias) de una sucursal o de ambas.
     *
     * - Modo seguro ($includeSalesHistory = false): borra lotes/productos sin historial, pone en 0
     *   los lotes con ventas/traslados (registrando ajuste en Kardex) y desactiva productos sin stock
     *   que conservan referencias contables.
     * - Modo reinicio total ($includeSalesHistory = true): vacía también ventas de prueba, turnos de caja,
     *   facturas, cierres mensuales y traslados del alcance seleccionado para dejarlo en 0 absoluto.
     *
     * Siempre genera un respaldo automático previo (tipo pre_purge) que se puede restaurar.
     *
     * @return array{
     *     backup_id: int,
     *     batches_deleted: int,
     *     batches_zeroed: int,
     *     batches_kept_with_history: int,
     *     orders_deleted: int,
     *     products_deleted: int,
     *     products_deactivated: int,
     *     products_kept_with_sales: int,
     *     products_kept_other_branch: int,
     *     laboratories_deleted: int,
     *     categories_deleted: int
     * }
     */
    public function purge(?int $branchId, int $userId, bool $includeSalesHistory = false): array
    {
        $backup = $this->backupService->createBackup(
            branchId: $branchId,
            userId: $userId,
            type: 'pre_purge',
            notes: $includeSalesHistory
                ? 'Respaldo automático previo al reinicio total (inventario + ventas de prueba).'
                : 'Respaldo automático previo a la limpieza de inventario.'
        );

        $result = DB::transaction(function () use ($branchId, $userId, $includeSalesHistory, $backup): array {
            $ordersDeleted = 0;
            $batchesZeroed = 0;
            $batchesDeleted = 0;
            $batchesKept = 0;

            if ($includeSalesHistory) {
                $ordersDeleted = $this->purgeSalesAndTransfersForBranch($branchId);
            }

            $batchesQuery = InventoryBatch::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

            $allBatchIds = (clone $batchesQuery)->pluck('id');

            if ($includeSalesHistory) {
                // Tras vaciar ventas/traslados del alcance, verificamos si algún lote sigue referenciado por otra sede.
                $stillReferenced = DB::table('order_items')->whereNotNull('inventory_batch_id')->distinct()->pluck('inventory_batch_id')
                    ->merge(DB::table('stock_transfer_items')->whereNotNull('inventory_batch_id')->distinct()->pluck('inventory_batch_id'))
                    ->mapWithKeys(fn ($id) => [(int) $id => true])
                    ->all();

                $deletableBatchIds = $allBatchIds->reject(fn ($id) => isset($stillReferenced[(int) $id]))->values();
                $remainingBatchIds = $allBatchIds->filter(fn ($id) => isset($stillReferenced[(int) $id]))->values();
            } else {
                $protectedBatchIds = $this->protectedBatchIds();
                $deletableBatchIds = $allBatchIds->reject(fn ($id) => isset($protectedBatchIds[(int) $id]))->values();
                $remainingBatchIds = $allBatchIds->filter(fn ($id) => isset($protectedBatchIds[(int) $id]))->values();
            }

            foreach ($deletableBatchIds->chunk(500) as $chunk) {
                InventoryMovement::query()->whereIn('inventory_batch_id', $chunk)->delete();
                $batchesDeleted += InventoryBatch::query()->whereIn('id', $chunk)->delete();
            }

            // En lotes protegidos por historial contable, ponemos la existencia en 0 para que no queden activos.
            if ($remainingBatchIds->isNotEmpty()) {
                $batchesKept = $remainingBatchIds->count();
                foreach ($remainingBatchIds->chunk(500) as $chunk) {
                    $toZero = InventoryBatch::query()
                        ->whereIn('id', $chunk)
                        ->where('quantity', '>', 0)
                        ->get(['id', 'branch_id', 'quantity']);

                    foreach ($toZero as $batch) {
                        $oldQty = (int) $batch->quantity;
                        $batch->update(['quantity' => 0]);

                        InventoryMovement::create([
                            'branch_id' => $batch->branch_id,
                            'inventory_batch_id' => $batch->id,
                            'user_id' => $userId,
                            'type' => 'ajuste',
                            'quantity' => -$oldQty,
                            'notes' => 'Stock puesto en 0 por limpieza de inventario.',
                        ]);

                        $batchesZeroed++;
                    }
                }
            }

            // Quitamos la configuración de catálogo/estantería en la(s) sucursal(es) limpiada(s).
            BranchProduct::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->delete();

            // 1) Productos completamente huérfanos (sin lotes ni branch_products en ninguna sucursal).
            $candidateIds = Product::query()
                ->whereDoesntHave('inventoryBatches')
                ->whereDoesntHave('branchProducts')
                ->pluck('id');

            $withHistoryMap = [];
            foreach ($candidateIds->chunk(500) as $chunk) {
                $orderProductIds = DB::table('order_items')->whereIn('product_id', $chunk)->distinct()->pluck('product_id');
                $transferProductIds = DB::table('stock_transfer_items')->whereIn('product_id', $chunk)->distinct()->pluck('product_id');

                foreach ($orderProductIds->merge($transferProductIds) as $pid) {
                    $withHistoryMap[(int) $pid] = true;
                }
            }

            $deletableProductIds = $candidateIds->reject(fn ($id) => isset($withHistoryMap[(int) $id]))->values();
            $deactivatableProductIds = $candidateIds->filter(fn ($id) => isset($withHistoryMap[(int) $id]))->values();

            $labIds = collect();
            $categoryIds = collect();
            $productsDeleted = 0;

            foreach ($deletableProductIds->chunk(500) as $chunk) {
                $touched = Product::query()
                    ->whereIn('id', $chunk)
                    ->get(['id', 'laboratory_id', 'category_id']);

                $labIds = $labIds->merge($touched->pluck('laboratory_id')->filter());
                $categoryIds = $categoryIds->merge($touched->pluck('category_id')->filter());

                $productsDeleted += Product::query()->whereIn('id', $chunk)->delete();
            }

            $labIds = $labIds->unique()->values();
            $categoryIds = $categoryIds->unique()->values();

            // 2) Desactivamos productos con historial que quedaron sin stock activo ni presencia en otra sede.
            $productsDeactivated = 0;
            if ($deactivatableProductIds->isNotEmpty()) {
                foreach ($deactivatableProductIds->chunk(500) as $chunk) {
                    $productsDeactivated += Product::query()
                        ->whereIn('id', $chunk)
                        ->where('is_active', true)
                        ->update(['is_active' => false]);
                }
            }

            // También desactivamos productos que solo conservan lotes en 0 (protegidos) y no tienen stock/configuración en otra sede.
            $zeroOnlyIds = Product::query()
                ->where('is_active', true)
                ->whereDoesntHave('branchProducts')
                ->whereDoesntHave('inventoryBatches', fn ($q) => $q->where('quantity', '>', 0))
                ->pluck('id');

            if ($zeroOnlyIds->isNotEmpty()) {
                foreach ($zeroOnlyIds->chunk(500) as $chunk) {
                    $productsDeactivated += Product::query()
                        ->whereIn('id', $chunk)
                        ->where('is_active', true)
                        ->update(['is_active' => false]);
                }
            }

            $labsDeleted = 0;
            foreach ($labIds->chunk(500) as $chunk) {
                $labsDeleted += Laboratory::query()
                    ->whereIn('id', $chunk)
                    ->whereDoesntHave('products')
                    ->delete();
            }

            $categoriesDeleted = 0;
            foreach ($categoryIds->chunk(500) as $chunk) {
                $categoriesDeleted += Category::query()
                    ->whereIn('id', $chunk)
                    ->whereDoesntHave('products')
                    ->delete();
            }

            $keptOtherBranch = $branchId !== null
                ? Product::query()
                    ->where(function ($q): void {
                        $q->whereHas('inventoryBatches', fn ($ib) => $ib->where('quantity', '>', 0))
                            ->orWhereHas('branchProducts');
                    })
                    ->count()
                : 0;

            return [
                'backup_id' => (int) $backup->id,
                'batches_deleted' => $batchesDeleted,
                'batches_zeroed' => $batchesZeroed,
                'batches_kept_with_history' => $batchesKept,
                'orders_deleted' => $ordersDeleted,
                'products_deleted' => $productsDeleted,
                'products_deactivated' => $productsDeactivated,
                'products_kept_with_sales' => $productsDeactivated,
                'products_kept_other_branch' => $keptOtherBranch,
                'laboratories_deleted' => (int) $labsDeleted,
                'categories_deleted' => (int) $categoriesDeleted,
            ];
        });

        StockAlerts::flushCache();

        return $result;
    }

    /**
     * Elimina ventas de prueba, pagos, facturas, turnos de caja, cierres mensuales y traslados
     * de la(s) sucursal(es) indicada(s) en orden seguro para llaves foráneas.
     */
    protected function purgeSalesAndTransfersForBranch(?int $branchId): int
    {
        $orderIds = DB::table('orders')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('id');

        $ordersDeleted = $orderIds->count();

        if ($orderIds->isNotEmpty()) {
            foreach ($orderIds->chunk(500) as $chunk) {
                DB::table('invoices')->whereIn('order_id', $chunk)->delete();
                DB::table('order_items')->whereIn('order_id', $chunk)->delete();
                DB::table('order_payments')->whereIn('order_id', $chunk)->delete();
                DB::table('orders')->whereIn('id', $chunk)->delete();
            }
        }

        // Facturas residuales de la sucursal si quedara alguna sin order_id.
        if ($branchId !== null) {
            DB::table('invoices')->where('branch_id', $branchId)->delete();
        } else {
            DB::table('invoices')->delete();
        }

        $sessionIds = DB::table('cash_sessions')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('id');

        if ($sessionIds->isNotEmpty()) {
            foreach ($sessionIds->chunk(500) as $chunk) {
                DB::table('cash_movements')->whereIn('cash_session_id', $chunk)->delete();
                DB::table('cash_sessions')->whereIn('id', $chunk)->delete();
            }
        }

        DB::table('monthly_closings')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->delete();

        $transferIds = DB::table('stock_transfers')
            ->when($branchId !== null, function ($q) use ($branchId): void {
                $q->where('from_branch_id', $branchId)
                    ->orWhere('to_branch_id', $branchId);
            })
            ->pluck('id');

        if ($transferIds->isNotEmpty()) {
            foreach ($transferIds->chunk(500) as $chunk) {
                DB::table('stock_transfer_items')->whereIn('stock_transfer_id', $chunk)->delete();
                DB::table('stock_transfers')->whereIn('id', $chunk)->delete();
            }
        }

        return $ordersDeleted;
    }

    /**
     * IDs de lotes con ventas, devoluciones o traslados (protegidos en limpieza segura).
     *
     * @return array<int, true>
     */
    protected function protectedBatchIds(): array
    {
        $ids = InventoryMovement::query()
            ->whereIn('type', self::PROTECTED_MOVEMENT_TYPES)
            ->distinct()
            ->pluck('inventory_batch_id')
            ->merge(DB::table('stock_transfer_items')->distinct()->pluck('inventory_batch_id'))
            ->merge(DB::table('order_items')->whereNotNull('inventory_batch_id')->distinct()->pluck('inventory_batch_id'))
            ->filter()
            ->unique();

        return $ids->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }
}
