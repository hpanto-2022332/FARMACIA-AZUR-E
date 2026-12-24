<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\InventoryBackup;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Laboratory;
use App\Models\Product;
use App\Models\ProductPresentation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class InventoryBackupService
{
    /**
     * Genera un respaldo completo en JSON (catálogo, casas farmacéuticas, presentaciones,
     * configuración por sucursal y lotes FEFO) para una sucursal específica o global.
     */
    public function createBackup(
        ?int $branchId,
        int $userId,
        string $type = 'manual',
        ?string $label = null,
        ?string $notes = null
    ): InventoryBackup {
        $branch = $branchId ? Branch::query()->find($branchId) : null;
        $scopeSlug = $branch ? Str::slug($branch->code) : 'global';

        $batches = InventoryBatch::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('id')
            ->get()
            ->map(fn (InventoryBatch $b): array => [
                'id' => $b->id,
                'branch_id' => $b->branch_id,
                'product_id' => $b->product_id,
                'batch_number' => $b->batch_number,
                'expiration_date' => $b->expiration_date?->format('Y-m-d'),
                'quantity' => (int) $b->quantity,
                'cost_price' => (float) $b->cost_price,
            ])
            ->all();

        $branchProducts = BranchProduct::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('id')
            ->get()
            ->map(fn (BranchProduct $bp): array => [
                'branch_id' => $bp->branch_id,
                'product_id' => $bp->product_id,
                'is_available' => (bool) $bp->is_available,
                'shelf_location' => $bp->shelf_location,
                'extra_attributes' => $bp->extra_attributes,
            ])
            ->all();

        $products = Product::query()
            ->with('presentations')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'laboratory_id' => $p->laboratory_id,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'name' => $p->name,
                'slug' => $p->slug,
                'active_ingredient' => $p->active_ingredient,
                'base_unit_name' => $p->base_unit_name,
                'pharmaceutical_form' => $p->pharmaceutical_form,
                'description' => $p->description,
                'therapeutic_use' => $p->therapeutic_use,
                'dosage_instructions' => $p->dosage_instructions,
                'extra_attributes' => $p->extra_attributes,
                'price' => (float) $p->price,
                'requires_prescription' => (bool) $p->requires_prescription,
                'min_stock_alert' => (int) $p->min_stock_alert,
                'is_active' => (bool) $p->is_active,
                'presentations' => $p->presentations->map(fn (ProductPresentation $pres): array => [
                    'name' => $pres->name,
                    'units_per_pack' => (int) $pres->units_per_pack,
                    'barcode' => $pres->barcode,
                    'price' => (float) $pres->price,
                    'is_default_pos' => (bool) $pres->is_default_pos,
                    'sell_online' => (bool) $pres->sell_online,
                    'is_active' => (bool) $pres->is_active,
                ])->all(),
            ])
            ->all();

        $payload = [
            'schema_version' => 1,
            'created_at' => now()->toIso8601String(),
            'type' => $type,
            'branch_id' => $branchId,
            'branch_name' => $branch?->name ?? 'Consolidado Global',
            'categories' => Category::query()->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'is_active'])->toArray(),
            'casas_farmaceuticas' => Laboratory::query()->orderBy('id')->get(['id', 'name', 'is_active'])->toArray(),
            'products' => $products,
            'branch_products' => $branchProducts,
            'inventory_batches' => $batches,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('No se pudo serializar el respaldo de inventario.');
        }

        $relativePath = 'backups/backup_' . $scopeSlug . '_' . now()->format('Y-m-d_His') . '_' . Str::lower(Str::random(5)) . '.json';
        Storage::disk('local')->put($relativePath, $json);

        $computedLabel = $label ?: match ($type) {
            'pre_import' => 'Respaldo automático previo a importación (' . ($branch?->name ?? 'Global') . ')',
            'pre_restore' => 'Respaldo automático de seguridad previo a restauración',
            'pre_purge' => 'Respaldo automático previo a limpieza de inventario (' . ($branch?->name ?? 'Global') . ')',
            default => 'Respaldo manual (' . ($branch?->name ?? 'Global') . ')',
        };

        return InventoryBackup::create([
            'branch_id' => $branchId,
            'created_by' => $userId,
            'type' => $type,
            'label' => $computedLabel,
            'file_path' => $relativePath,
            'products_count' => count($products),
            'batches_count' => count($batches),
            'size_bytes' => strlen($json),
            'notes' => $notes,
        ]);
    }

    /**
     * Restaura un respaldo preservando integridad referencial y dejando Kardex de auditoría.
     *
     * @return array{products_restored: int, batches_restored: int, safety_backup_id: int}
     */
    public function restoreBackup(InventoryBackup $backup, int $actorId): array
    {
        if (! Storage::disk('local')->exists($backup->file_path)) {
            throw new RuntimeException('El archivo de respaldo no existe en el servidor.');
        }

        $decoded = json_decode((string) Storage::disk('local')->get($backup->file_path), true);
        if (! is_array($decoded) || ! isset($decoded['products'], $decoded['inventory_batches'])) {
            throw new RuntimeException('El archivo de respaldo tiene un formato inválido o corrupto.');
        }

        // Creamos respaldo de seguridad antes de revertir cambios.
        $safety = $this->createBackup(
            branchId: $backup->branch_id,
            userId: $actorId,
            type: 'pre_restore',
            label: "Auto-respaldo previo a restaurar #{$backup->id}",
            notes: "Generado automáticamente antes de restaurar backup #{$backup->id}.",
        );

        $productsRestored = 0;
        $batchesRestored = 0;

        DB::transaction(function () use ($decoded, $backup, $actorId, &$productsRestored, &$batchesRestored): void {
            $categoryIdMap = [];
            foreach ($decoded['categories'] ?? [] as $catRow) {
                $cat = Category::updateOrCreate(
                    ['slug' => $catRow['slug']],
                    ['name' => $catRow['name'], 'is_active' => (bool) ($catRow['is_active'] ?? true)]
                );
                $categoryIdMap[(int) $catRow['id']] = $cat->id;
            }

            $labIdMap = [];
            foreach ($decoded['casas_farmaceuticas'] ?? [] as $labRow) {
                $lab = Laboratory::updateOrCreate(
                    ['name' => $labRow['name']],
                    ['is_active' => (bool) ($labRow['is_active'] ?? true)]
                );
                $labIdMap[(int) $labRow['id']] = $lab->id;
            }

            $productIdMap = [];
            foreach ($decoded['products'] as $pRow) {
                $mappedCatId = $categoryIdMap[(int) ($pRow['category_id'] ?? 0)]
                    ?? Category::query()->value('id');
                $mappedLabId = isset($pRow['laboratory_id']) && $pRow['laboratory_id']
                    ? ($labIdMap[(int) $pRow['laboratory_id']] ?? null)
                    : null;

                $product = Product::updateOrCreate(
                    ['sku' => $pRow['sku']],
                    [
                        'category_id' => $mappedCatId,
                        'laboratory_id' => $mappedLabId,
                        'barcode' => $pRow['barcode'] ?? null,
                        'name' => $pRow['name'],
                        'slug' => $pRow['slug'],
                        'active_ingredient' => $pRow['active_ingredient'] ?? null,
                        'base_unit_name' => $pRow['base_unit_name'] ?? 'Unidad',
                        'pharmaceutical_form' => $pRow['pharmaceutical_form'] ?? 'otro',
                        'description' => $pRow['description'] ?? null,
                        'therapeutic_use' => $pRow['therapeutic_use'] ?? null,
                        'dosage_instructions' => $pRow['dosage_instructions'] ?? null,
                        'extra_attributes' => $pRow['extra_attributes'] ?? null,
                        'price' => $pRow['price'] ?? 0,
                        'requires_prescription' => (bool) ($pRow['requires_prescription'] ?? false),
                        'min_stock_alert' => (int) ($pRow['min_stock_alert'] ?? 10),
                        'is_active' => (bool) ($pRow['is_active'] ?? true),
                    ]
                );

                $productIdMap[(int) $pRow['id']] = $product->id;
                $productsRestored++;

                foreach ($pRow['presentations'] ?? [] as $presRow) {
                    $existingPres = ProductPresentation::query()
                        ->where('product_id', $product->id)
                        ->where('name', $presRow['name'])
                        ->first();

                    $safeBarcode = $presRow['barcode'] ?? null;
                    if ($safeBarcode !== null) {
                        $conflict = ProductPresentation::query()
                            ->where('barcode', $safeBarcode)
                            ->when($existingPres, fn ($q) => $q->where('id', '!=', $existingPres->id))
                            ->exists();
                        if ($conflict) {
                            $safeBarcode = null;
                        }
                    }

                    $presPayload = [
                        'product_id' => $product->id,
                        'name' => $presRow['name'],
                        'units_per_pack' => (int) ($presRow['units_per_pack'] ?? 1),
                        'barcode' => $safeBarcode,
                        'price' => (float) ($presRow['price'] ?? 0),
                        'is_default_pos' => (bool) ($presRow['is_default_pos'] ?? false),
                        'sell_online' => (bool) ($presRow['sell_online'] ?? true),
                        'is_active' => (bool) ($presRow['is_active'] ?? true),
                    ];

                    if ($existingPres) {
                        $existingPres->update($presPayload);
                    } else {
                        ProductPresentation::create($presPayload);
                    }
                }
            }

            foreach ($decoded['branch_products'] ?? [] as $bpRow) {
                $targetProductId = $productIdMap[(int) $bpRow['product_id']] ?? null;
                if (! $targetProductId) {
                    continue;
                }

                BranchProduct::updateOrCreate(
                    [
                        'branch_id' => (int) $bpRow['branch_id'],
                        'product_id' => $targetProductId,
                    ],
                    [
                        'is_available' => (bool) ($bpRow['is_available'] ?? true),
                        'shelf_location' => $bpRow['shelf_location'] ?? null,
                        'extra_attributes' => $bpRow['extra_attributes'] ?? null,
                    ]
                );
            }

            // Ponemos en 0 lotes de esa sucursal que no existían en la foto, luego restauramos cantidades exactas.
            $restoredBatchIds = [];
            foreach ($decoded['inventory_batches'] as $bRow) {
                $targetProductId = $productIdMap[(int) $bRow['product_id']] ?? null;
                if (! $targetProductId) {
                    continue;
                }

                $targetBranchId = (int) $bRow['branch_id'];
                $targetQty = (int) $bRow['quantity'];

                $batch = InventoryBatch::query()
                    ->where('branch_id', $targetBranchId)
                    ->where('product_id', $targetProductId)
                    ->where('batch_number', $bRow['batch_number'])
                    ->first();

                $oldQty = $batch ? (int) $batch->quantity : 0;

                if ($batch) {
                    $batch->update([
                        'expiration_date' => $bRow['expiration_date'],
                        'quantity' => $targetQty,
                        'cost_price' => (float) ($bRow['cost_price'] ?? 0),
                    ]);
                } else {
                    $batch = InventoryBatch::create([
                        'branch_id' => $targetBranchId,
                        'product_id' => $targetProductId,
                        'batch_number' => $bRow['batch_number'],
                        'expiration_date' => $bRow['expiration_date'],
                        'quantity' => $targetQty,
                        'cost_price' => (float) ($bRow['cost_price'] ?? 0),
                    ]);
                }

                $restoredBatchIds[] = $batch->id;
                $delta = $targetQty - $oldQty;

                if ($delta !== 0) {
                    InventoryMovement::create([
                        'branch_id' => $targetBranchId,
                        'inventory_batch_id' => $batch->id,
                        'user_id' => $actorId,
                        'type' => 'ajuste',
                        'quantity' => $delta,
                        'reference_type' => 'inventory_backup_restore',
                        'reference_id' => $backup->id,
                        'notes' => "Restauración de backup #{$backup->id} ({$backup->label})",
                    ]);
                }

                $batchesRestored++;
            }

            // Cualquier lote agregado después del backup en esa sucursal queda en 0 (conservando historial).
            $extraBatches = InventoryBatch::query()
                ->when($backup->branch_id !== null, fn ($q) => $q->where('branch_id', $backup->branch_id))
                ->when(! empty($restoredBatchIds), fn ($q) => $q->whereNotIn('id', $restoredBatchIds))
                ->where('quantity', '>', 0)
                ->get();

            foreach ($extraBatches as $extraBatch) {
                $oldQty = (int) $extraBatch->quantity;
                $extraBatch->update(['quantity' => 0]);

                InventoryMovement::create([
                    'branch_id' => $extraBatch->branch_id,
                    'inventory_batch_id' => $extraBatch->id,
                    'user_id' => $actorId,
                    'type' => 'ajuste',
                    'quantity' => -$oldQty,
                    'reference_type' => 'inventory_backup_restore',
                    'reference_id' => $backup->id,
                    'notes' => "Lote posterior puesto en 0 al restaurar backup #{$backup->id}",
                ]);
            }
        });

        return [
            'products_restored' => $productsRestored,
            'batches_restored' => $batchesRestored,
            'safety_backup_id' => $safety->id,
        ];
    }

    public function absoluteFilePath(InventoryBackup $backup): string
    {
        return Storage::disk('local')->path($backup->file_path);
    }
}
