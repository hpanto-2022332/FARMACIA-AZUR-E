<?php

namespace App\Services;

use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Laboratory;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class InventoryPurgeService
{
    /** Tipos de movimiento que ya forman parte del historial contable y protegen el lote. */
    protected const PROTECTED_MOVEMENT_TYPES = ['venta_pos', 'venta_online', 'devolucion'];

    public function __construct(
        protected InventoryBackupService $backupService,
    ) {}

    /**
     * Elimina el inventario cargado (productos, lotes y existencias) de una sucursal o de ambas,
     * protegiendo todo lo que ya tenga ventas, devoluciones o traslados registrados.
     * Siempre genera un respaldo automático previo (tipo pre_purge) que se puede restaurar.
     *
     * @return array{
     *     backup_id: int,
     *     batches_deleted: int,
     *     batches_kept_with_history: int,
     *     products_deleted: int,
     *     products_kept_with_sales: int,
     *     products_kept_other_branch: int,
     *     laboratories_deleted: int,
     *     categories_deleted: int
     * }
     */
    public function purge(?int $branchId, int $userId): array
    {
        $backup = $this->backupService->createBackup(
            branchId: $branchId,
            userId: $userId,
            type: 'pre_purge',
            notes: 'Respaldo automático previo a la limpieza de inventario.'
        );

        return DB::transaction(function () use ($branchId, $backup): array {
            $protectedBatchIds = $this->protectedBatchIds();

            $batchesQuery = InventoryBatch::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

            $allBatchIds = (clone $batchesQuery)->pluck('id');
            $deletableBatchIds = $allBatchIds->reject(fn ($id) => isset($protectedBatchIds[$id]))->values();

            foreach ($deletableBatchIds->chunk(500) as $chunk) {
                InventoryMovement::query()->whereIn('inventory_batch_id', $chunk)->delete();
                InventoryBatch::query()->whereIn('id', $chunk)->delete();
            }

            BranchProduct::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->delete();

            // Productos candidatos: los que ya no tienen lotes ni configuración en ninguna sucursal.
            $candidateIds = Product::query()
                ->whereDoesntHave('inventoryBatches')
                ->whereDoesntHave('branchProducts')
                ->pluck('id');

            $withSalesIds = DB::table('order_items')->whereIn('product_id', $candidateIds)->distinct()->pluck('product_id')
                ->merge(DB::table('stock_transfer_items')->whereIn('product_id', $candidateIds)->distinct()->pluck('product_id'))
                ->unique()
                ->flip();

            $deletableProductIds = $candidateIds->reject(fn ($id) => isset($withSalesIds[$id]))->values();

            $touched = Product::query()
                ->whereIn('id', $deletableProductIds)
                ->get(['id', 'laboratory_id', 'category_id']);

            $labIds = $touched->pluck('laboratory_id')->filter()->unique()->values();
            $categoryIds = $touched->pluck('category_id')->filter()->unique()->values();

            foreach ($deletableProductIds->chunk(500) as $chunk) {
                Product::query()->whereIn('id', $chunk)->delete();
            }

            $labsDeleted = Laboratory::query()
                ->whereIn('id', $labIds)
                ->whereDoesntHave('products')
                ->delete();

            $categoriesDeleted = Category::query()
                ->whereIn('id', $categoryIds)
                ->whereDoesntHave('products')
                ->delete();

            $keptWithSalesCount = $withSalesIds->count();

            // Productos que siguen existiendo porque conservan lotes/configuración en la otra sucursal.
            $keptOtherBranch = $branchId !== null
                ? Product::query()
                    ->where(function ($q): void {
                        $q->whereHas('inventoryBatches')->orWhereHas('branchProducts');
                    })
                    ->count()
                : 0;

            return [
                'backup_id' => (int) $backup->id,
                'batches_deleted' => $deletableBatchIds->count(),
                'batches_kept_with_history' => $allBatchIds->count() - $deletableBatchIds->count(),
                'products_deleted' => $deletableProductIds->count(),
                'products_kept_with_sales' => $keptWithSalesCount,
                'products_kept_other_branch' => $keptOtherBranch,
                'laboratories_deleted' => (int) $labsDeleted,
                'categories_deleted' => (int) $categoriesDeleted,
            ];
        });
    }

    /**
     * IDs de lotes con ventas, devoluciones o traslados (no se pueden borrar sin perder historial).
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
