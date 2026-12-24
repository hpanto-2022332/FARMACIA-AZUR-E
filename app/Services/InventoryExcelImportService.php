<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Laboratory;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Support\SpreadsheetReader;
use App\Support\XlsxWorkbookBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class InventoryExcelImportService
{
    public const EXTRA_MAPPING_KEY = '__extra__';

    public const IGNORE_MAPPING_KEY = '__ignore__';

    public function __construct(
        protected InventoryBackupService $backupService,
    ) {}

    /**
     * Parámetros estándar de la base de datos disponibles para mapear columnas de Excel.
     *
     * @return array<string, string>
     */
    public static function standardFields(): array
    {
        return [
            'sku' => 'SKU / Código interno',
            'barcode' => 'Código de barras principal / unidad',
            'name' => 'Nombre comercial del medicamento *',
            'active_ingredient' => 'Principio activo / Genérico',
            'category' => 'Categoría',
            'laboratory' => 'Casa Farmacéutica',
            'pharmaceutical_form' => 'Forma farmacéutica (Tableta / Cápsula / Polvo Sobre / Jarabe...)',
            'base_unit_name' => 'Unidad base mínima (Tableta, Cápsula, Sobre...)',
            'therapeutic_use' => 'Uso terapéutico (¿Para qué sirve?)',
            'dosage_instructions' => 'Dosis recomendada / Posología',
            'shelf_location' => 'Estantería / Ubicación en sucursal',
            'requires_prescription' => 'Requiere receta (SI / NO)',
            'min_stock_alert' => 'Stock mínimo alerta',
            'branch_code' => 'Sucursal (Código o Nombre)',
            'batch_number' => 'Número de lote',
            'expiration_date' => 'Fecha de vencimiento',
            'stock_quantity' => 'Existencia / Stock inicial (unidades base)',
            'unit_cost' => 'Costo por unidad base (Q)',
            'price_unit' => 'Precio Unidad / Sobre (Q)',
            'units_half_blister' => 'Unidades en Medio Blíster',
            'price_half_blister' => 'Precio Medio Blíster (Q)',
            'units_blister' => 'Unidades en Blíster',
            'price_blister' => 'Precio Blíster (Q)',
            'barcode_blister' => 'Código de barras Blíster',
            'units_box' => 'Unidades en Caja',
            'price_box' => 'Precio Caja (Q)',
            'barcode_box' => 'Código de barras Caja',
        ];
    }

    /**
     * Genera una plantilla Excel (.xlsx) oficial con logotipo AZUR-E S.A. lista para llenar o adaptar.
     */
    public function buildTemplateWorkbook(): string
    {
        $xlsx = (new XlsxWorkbookBuilder())
            ->setLogoPath(public_path('images/logo-excel.png'));

        $s = $xlsx->addSheet('Inventario Farmacia');

        $headers = [
            'SKU',
            'Codigo Barras Unidad',
            'Medicamento',
            'Principio Activo',
            'Categoria',
            'Casa Farmaceutica',
            'Forma Farmaceutica',
            'Uso Terapeutico',
            'Dosis Recomendada',
            'Precio Unidad',
            'Unid Medio Blister',
            'Precio Medio Blister',
            'Unid Blister',
            'Precio Blister',
            'Unid Caja',
            'Precio Caja',
            'Stock Inicial Base',
            'Lote',
            'Vencimiento',
            'Costo Unitario',
            'Sucursal',
            'Requiere Receta',
            'Stock Minimo',
            'Estanteria / Ubicacion',
        ];

        $widths = [
            1 => 13, 2 => 18, 3 => 28, 4 => 22, 5 => 16, 6 => 16,
            7 => 18, 8 => 30, 9 => 30, 10 => 13, 11 => 14, 12 => 15,
            13 => 12, 14 => 13, 15 => 12, 16 => 13, 17 => 15, 18 => 14,
            19 => 14, 20 => 13, 21 => 14, 22 => 13, 23 => 13, 24 => 22,
        ];
        $xlsx->setColumnWidths($s, $widths);

        $xlsx->applyBrandHeader(
            $s,
            'PLANTILLA PARAMETRIZABLE DE INVENTARIO FARMACÉUTICO',
            'Completa las columnas (puedes agregar columnas extra al final; se guardarán automáticamente como parámetros del producto).',
            count($headers)
        );

        $hRow = 6;
        $xlsx->setRowHeight($s, $hRow, 28);
        foreach ($headers as $idx => $header) {
            $xlsx->setCellString($s, $hRow, $idx + 1, $header, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        // Fila ejemplo 1: Tabletas (Unidad / Medio Blíster / Blíster / Caja)
        $ex1 = [
            'IMP-TAB-001', '7409901000011', 'Paracetamol 500mg Ejemplo', 'Acetaminofén', 'Analgésicos', 'MK Genéricos',
            'tableta', 'Alivio del dolor leve a moderado y fiebre.', '1 tableta cada 8 horas después de comer (máx. 4 al día).',
            1.25, 5, 6.00, 10, 11.00, 100, 95.00, 200, 'LOTE-2027A', '2027-08-30', 0.45, 'SUM-01', 'NO', 20, 'Estante A-1',
        ];
        foreach ($ex1 as $idx => $val) {
            $col = $idx + 1;
            if (is_int($val) || is_float($val)) {
                $style = in_array($col, [10, 12, 14, 16, 20], true) ? XlsxWorkbookBuilder::STYLE_CURRENCY : XlsxWorkbookBuilder::STYLE_CENTER;
                $xlsx->setCellNumber($s, 7, $col, $val, $style);
            } else {
                $xlsx->setCellString($s, 7, $col, $val, XlsxWorkbookBuilder::STYLE_NORMAL);
            }
        }

        // Fila ejemplo 2: Polvo / Sobres (Sobre Unidad / Caja)
        $ex2 = [
            'IMP-SOB-001', '7409901000028', 'Sueroral Sales Rehidratantes Ejemplo', 'Electrolitos + Glucosa', 'Hidratación', 'Lancasco',
            'polvo_sobre', 'Reposición de líquidos y electrolitos en deshidratación leve o diarrea.', 'Disolver 1 sobre en 1 litro de agua pura y tomar a sorbos.',
            4.50, 0, 0.0, 0, 0.0, 12, 48.00, 60, 'LOTE-SOB1', '2027-11-15', 2.10, 'SUM-01', 'NO', 12, 'Estante B-3',
        ];
        foreach ($ex2 as $idx => $val) {
            $col = $idx + 1;
            if (is_int($val) || is_float($val)) {
                $style = in_array($col, [10, 12, 14, 16, 20], true) ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT;
                $xlsx->setCellNumber($s, 8, $col, $val, $style);
            } else {
                $xlsx->setCellString($s, 8, $col, $val, XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT);
            }
        }

        return $xlsx->saveToTempFile('azur_plantilla_inventario_');
    }

    /**
     * Convierte una URL normal de Google Sheets en URL directa de descarga .xlsx.
     */
    public function buildGoogleSheetExportUrl(string $rawUrl): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            throw new RuntimeException('Ingresa la URL del Google Sheets de la sucursal.');
        }

        if (str_contains($url, 'output=csv') || str_contains($url, 'format=xlsx') || str_contains($url, 'format=csv')) {
            return $url;
        }

        if (preg_match('#docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)#', $url, $matches)) {
            $sheetId = $matches[1];
            $gid = null;
            if (preg_match('/[#?&]gid=([0-9]+)/', $url, $gidMatch)) {
                $gid = $gidMatch[1];
            }

            $export = "https://docs.google.com/spreadsheets/d/{$sheetId}/export?format=xlsx";
            if ($gid !== null) {
                $export .= "&gid={$gid}";
            }

            return $export;
        }

        throw new RuntimeException('La URL no parece ser un enlace válido de Google Sheets (docs.google.com/spreadsheets/d/...).');
    }

    /**
     * Descarga temporalmente la hoja de Google Sheets de una sucursal como archivo .xlsx/.csv.
     *
     * @return array{path: string, name: string}
     */
    public function downloadGoogleSheetToTempFile(string $rawUrl): array
    {
        $exportUrl = $this->buildGoogleSheetExportUrl($rawUrl);

        $response = Http::timeout(25)
            ->withOptions(['allow_redirects' => true])
            ->get($exportUrl);

        if (! $response->successful()) {
            throw new RuntimeException(
                "Google Sheets devolvió HTTP {$response->status()}. Asegúrate de compartir el documento como 'Cualquier persona con el enlace (Lector)'."
            );
        }

        $body = $response->body();
        $trimmed = ltrim($body);
        if (str_starts_with(strtolower($trimmed), '<!doctype html') || str_starts_with(strtolower($trimmed), '<html')) {
            throw new RuntimeException(
                "El Google Sheets es privado o requiere inicio de sesión. Cámbialo a 'Cualquier persona con el enlace puede ver'."
            );
        }

        $isCsv = str_contains(strtolower($exportUrl), 'csv') || str_contains(strtolower((string) $response->header('Content-Type')), 'text/csv');
        $ext = $isCsv ? 'csv' : 'xlsx';
        $tmpBase = tempnam(sys_get_temp_dir(), 'azur_gsheet_');
        if ($tmpBase === false) {
            throw new RuntimeException('No se pudo crear archivo temporal para Google Sheets.');
        }

        $targetPath = $tmpBase . '.' . $ext;
        @unlink($tmpBase);
        file_put_contents($targetPath, $body);

        return [
            'path' => $targetPath,
            'name' => "google_sheet_sucursal.{$ext}",
        ];
    }

    /**
     * Lee el archivo cargado, extrae sus encabezados, vista previa y mapeo sugerido automáticamente.
     *
     * @return array{headers: array<int, string>, total_rows: int, preview_rows: array<int, array<int, string>>, mapping: array<int, string>}
     */
    public function inspectFile(string $path, ?string $originalName = null): array
    {
        $parsed = SpreadsheetReader::read($path, $originalName);

        return [
            'headers' => $parsed['headers'],
            'total_rows' => count($parsed['rows']),
            'preview_rows' => array_slice($parsed['rows'], 0, 5),
            'mapping' => $this->suggestMapping($parsed['headers']),
        ];
    }

    /**
     * Sugiere automáticamente a qué parámetro de BD corresponde cada columna del Excel.
     *
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    public function suggestMapping(array $headers): array
    {
        $aliases = [
            'sku' => ['sku', 'codigo interno', 'cod interno', 'cod', 'clave'],
            'barcode' => ['codigo barras', 'codigo de barras', 'barcode', 'ean', 'upc', 'codigo barras unidad'],
            'name' => ['medicamento', 'nombre', 'nombre comercial', 'producto', 'descripcion producto', 'articulo'],
            'active_ingredient' => ['principio activo', 'generico', 'componente', 'molecula', 'sal'],
            'category' => ['categoria', 'grupo', 'linea', 'familia'],
            'laboratory' => ['casa farmaceutica', 'casa pharma', 'casa', 'laboratorio', 'marca', 'fabricante'],
            'pharmaceutical_form' => ['forma farmaceutica', 'forma', 'presentacion base', 'tipo medicamento'],
            'base_unit_name' => ['unidad base', 'unidad minima', 'umedida'],
            'therapeutic_use' => ['uso', 'uso terapeutico', 'para que sirve', 'indicacion', 'indicaciones', 'sirve para', 'descripcion'],
            'dosage_instructions' => ['dosis', 'dosis recomendada', 'posologia', 'administracion'],
            'shelf_location' => ['ubicacion', 'ubicacion estanteria', 'lugar', 'lugar estanteria', 'estanteria', 'estante', 'anaquel', 'gaveta', 'pasillo', 'tramo', 'modulo', 'estanteria ubicacion'],
            'requires_prescription' => ['receta', 'requiere receta', 'prescripcion'],
            'min_stock_alert' => ['stock minimo', 'minimo', 'alerta minimo', 'min stock'],
            'branch_code' => ['sucursal', 'codigo sucursal', 'tienda', 'sede'],
            'batch_number' => ['lote', 'numero de lote', 'no lote', 'batch'],
            'expiration_date' => ['vencimiento', 'fecha vencimiento', 'caducidad', 'expira', 'exp'],
            'stock_quantity' => ['stock', 'existencia', 'existencias', 'cantidad', 'stock inicial', 'stock inicial base', 'inventario'],
            'unit_cost' => ['costo', 'costo unitario', 'precio costo', 'costo compra'],
            'price_unit' => ['precio unidad', 'precio unitario', 'precio sobre', 'precio venta', 'precio publico', 'precio'],
            'units_half_blister' => ['unid medio blister', 'unidades medio blister', 'medio blister cant'],
            'price_half_blister' => ['precio medio blister', 'p medio blister'],
            'units_blister' => ['unid blister', 'unidades blister', 'blister cant'],
            'price_blister' => ['precio blister', 'p blister'],
            'barcode_blister' => ['codigo blister', 'barcode blister', 'codigo barras blister'],
            'units_box' => ['unid caja', 'unidades caja', 'unidades por caja', 'caja cant'],
            'price_box' => ['precio caja', 'p caja'],
            'barcode_box' => ['codigo caja', 'barcode caja', 'codigo barras caja'],
        ];

        $mapping = [];
        $usedTargets = [];

        foreach ($headers as $colIdx => $header) {
            $norm = $this->normalizeHeader($header);
            $matched = self::EXTRA_MAPPING_KEY;

            foreach ($aliases as $fieldKey => $patterns) {
                if (in_array($fieldKey, $usedTargets, true)) {
                    continue;
                }

                if (in_array($norm, $patterns, true)) {
                    $matched = $fieldKey;
                    $usedTargets[] = $fieldKey;
                    break;
                }
            }

            if ($matched === self::EXTRA_MAPPING_KEY) {
                foreach ($aliases as $fieldKey => $patterns) {
                    if (in_array($fieldKey, $usedTargets, true)) {
                        continue;
                    }

                    foreach ($patterns as $pattern) {
                        if (strlen($pattern) >= 4 && str_contains($norm, $pattern)) {
                            $matched = $fieldKey;
                            $usedTargets[] = $fieldKey;
                            break 2;
                        }
                    }
                }
            }

            $mapping[$colIdx] = $matched;
        }

        return $mapping;
    }

    /**
     * Importa todas las filas parametrizadas a la base de datos para la sucursal indicada:
     * - Genera respaldo automático previo (pre_import) si $createAutoBackup es true.
     * - Aísla el stock y los parámetros por sucursal en branch_products + inventory_batches.
     *
     * @param  array<int, string>  $mapping  colIdx => fieldKey|__extra__|__ignore__
     * @return array{
     *     created_products: int,
     *     updated_products: int,
     *     presentations_saved: int,
     *     batches_imported: int,
     *     extra_columns_saved: int,
     *     backup_id: int|null,
     *     errors: array<int, string>
     * }
     */
    public function importMappedRows(
        string $path,
        ?string $originalName,
        array $mapping,
        int $defaultBranchId,
        int $userId,
        bool $strictBranchScope = true,
        string $stockMode = 'replace',
        bool $createAutoBackup = true
    ): array {
        $parsed = SpreadsheetReader::read($path, $originalName);
        $headers = $parsed['headers'];
        $rows = $parsed['rows'];

        $backupId = null;
        if ($createAutoBackup) {
            $backup = $this->backupService->createBackup(
                branchId: $defaultBranchId,
                userId: $userId,
                type: 'pre_import',
                notes: 'Respaldo automático antes de importar ' . ($originalName ?: 'hoja de inventario')
            );
            $backupId = $backup->id;
        }

        $branchesByCode = Branch::query()->get()->keyBy(fn (Branch $b) => mb_strtoupper(trim($b->code)));
        $branchesByName = Branch::query()->get()->keyBy(fn (Branch $b) => $this->normalizeHeader($b->name));

        $defaultCategory = Category::firstOrCreate(
            ['slug' => 'medicamentos-generales'],
            ['name' => 'Medicamentos Generales', 'is_active' => true]
        );

        $stats = [
            'created_products' => 0,
            'updated_products' => 0,
            'presentations_saved' => 0,
            'batches_imported' => 0,
            'extra_columns_saved' => 0,
            'backup_id' => $backupId,
            'errors' => [],
        ];

        $extraColumnsUsed = [];
        $hasStockColumn = in_array('stock_quantity', $mapping, true);

        foreach ($rows as $rowOffset => $row) {
            $excelRowNumber = $rowOffset + 2;

            try {
                DB::transaction(function () use (
                    $row,
                    $headers,
                    $mapping,
                    $defaultBranchId,
                    $userId,
                    $strictBranchScope,
                    $stockMode,
                    $hasStockColumn,
                    $branchesByCode,
                    $branchesByName,
                    $defaultCategory,
                    &$stats,
                    &$extraColumnsUsed
                ): void {
                    $record = [];
                    $extraParams = [];

                    foreach ($headers as $colIdx => $headerName) {
                        $target = $mapping[$colIdx] ?? self::EXTRA_MAPPING_KEY;
                        $val = trim((string) ($row[$colIdx] ?? ''));

                        if ($target === self::IGNORE_MAPPING_KEY) {
                            continue;
                        }

                        if ($target === self::EXTRA_MAPPING_KEY) {
                            if ($val !== '') {
                                $extraParams[$headerName] = $val;
                                $extraColumnsUsed[$headerName] = true;
                            }
                        } else {
                            $record[$target] = $val;
                        }
                    }

                    $name = trim((string) ($record['name'] ?? ''));
                    $rawSku = trim((string) ($record['sku'] ?? ''));

                    if ($name === '' && $rawSku === '') {
                        return;
                    }

                    if ($name === '') {
                        $name = "Producto {$rawSku}";
                    }

                    // Categoría y Laboratorio
                    $categoryId = $defaultCategory->id;
                    if (! empty($record['category'])) {
                        $catName = trim($record['category']);
                        $cat = Category::firstOrCreate(
                            ['slug' => Str::slug($catName) ?: 'cat-' . substr(md5($catName), 0, 8)],
                            ['name' => $catName, 'is_active' => true]
                        );
                        $categoryId = $cat->id;
                    }

                    $laboratoryId = null;
                    if (! empty($record['laboratory'])) {
                        $labName = trim($record['laboratory']);
                        $lab = Laboratory::firstOrCreate(
                            ['name' => $labName],
                            ['is_active' => true]
                        );
                        $laboratoryId = $lab->id;
                    }

                    $form = $this->normalizePharmaceuticalForm($record['pharmaceutical_form'] ?? null);
                    $baseUnitName = trim((string) ($record['base_unit_name'] ?? ''));
                    if ($baseUnitName === '') {
                        $baseUnitName = Product::defaultBaseUnitForForm($form);
                    }

                    $sku = $rawSku !== ''
                        ? $rawSku
                        : strtoupper(Str::slug(mb_substr($name, 0, 12), '')) . '-' . strtoupper(substr(md5($name), 0, 4));

                    $unitPrice = $this->parseDecimal($record['price_unit'] ?? null);
                    $barcode = $this->nullIfEmpty($record['barcode'] ?? null);

                    $existing = Product::query()
                        ->where('sku', $sku)
                        ->when($barcode !== null, fn ($q) => $q->orWhere('barcode', $barcode))
                        ->first();

                    $mergedExtras = array_merge(
                        is_array($existing?->extra_attributes) ? $existing->extra_attributes : [],
                        $extraParams
                    );

                    $productPayload = [
                        'category_id' => $categoryId,
                        'laboratory_id' => $laboratoryId,
                        'sku' => $sku,
                        'barcode' => $barcode,
                        'name' => $name,
                        'slug' => $existing?->slug ?? $this->uniqueProductSlug($name, $sku),
                        'active_ingredient' => $this->nullIfEmpty($record['active_ingredient'] ?? null) ?? $existing?->active_ingredient,
                        'base_unit_name' => $baseUnitName,
                        'pharmaceutical_form' => $form,
                        'therapeutic_use' => $this->nullIfEmpty($record['therapeutic_use'] ?? null) ?? $existing?->therapeutic_use,
                        'dosage_instructions' => $this->nullIfEmpty($record['dosage_instructions'] ?? null) ?? $existing?->dosage_instructions,
                        'shelf_location' => $this->nullIfEmpty($record['shelf_location'] ?? null) ?? $existing?->shelf_location,
                        'extra_attributes' => ! empty($mergedExtras) ? $mergedExtras : null,
                        'price' => $unitPrice > 0 ? $unitPrice : (float) ($existing?->price ?? 0),
                        'requires_prescription' => $this->parseBoolean($record['requires_prescription'] ?? null, (bool) ($existing?->requires_prescription ?? false)),
                        'min_stock_alert' => max(0, $this->parseInt($record['min_stock_alert'] ?? null, (int) ($existing?->min_stock_alert ?? 10))),
                        'is_active' => true,
                    ];

                    if ($existing) {
                        $existing->update($productPayload);
                        $product = $existing;
                        $stats['updated_products']++;
                    } else {
                        $product = Product::create($productPayload);
                        $stats['created_products']++;
                    }

                    // Presentaciones de venta parametrizadas por forma farmacéutica
                    $stats['presentations_saved'] += $this->syncPresentationsForRow($product, $form, $record, $unitPrice);

                    $targetBranchId = $strictBranchScope
                        ? $defaultBranchId
                        : $this->resolveBranchId(
                            $record['branch_code'] ?? null,
                            $defaultBranchId,
                            $branchesByCode,
                            $branchesByName
                        );

                    // Configuración y parámetros independientes de esta sucursal en branch_products
                    $existingBranchProduct = BranchProduct::query()
                        ->where('branch_id', $targetBranchId)
                        ->where('product_id', $product->id)
                        ->first();

                    $mergedBranchExtras = array_merge(
                        is_array($existingBranchProduct?->extra_attributes) ? $existingBranchProduct->extra_attributes : [],
                        $extraParams
                    );

                    BranchProduct::updateOrCreate(
                        [
                            'branch_id' => $targetBranchId,
                            'product_id' => $product->id,
                        ],
                        [
                            'is_available' => true,
                            'shelf_location' => $this->nullIfEmpty($record['shelf_location'] ?? null)
                                ?? $existingBranchProduct?->shelf_location,
                            'extra_attributes' => ! empty($mergedBranchExtras) ? $mergedBranchExtras : null,
                        ]
                    );

                    // Stock inicial / Lote FEFO + Kardex aislado en $targetBranchId
                    $stockQty = $this->parseInt($record['stock_quantity'] ?? null, 0);
                    $shouldProcessStock = $hasStockColumn && ($stockMode === 'replace' ? $stockQty >= 0 : $stockQty > 0);

                    if ($shouldProcessStock) {
                        $batchNumber = $this->nullIfEmpty($record['batch_number'] ?? null)
                            ?? ('IMP-' . now()->format('Ym'));
                        $expirationDate = SpreadsheetReader::parseDateValue($record['expiration_date'] ?? null)
                            ?? now()->addYear()->toDateString();
                        $unitCost = $this->parseDecimal($record['unit_cost'] ?? null);

                        $batch = InventoryBatch::query()
                            ->where('branch_id', $targetBranchId)
                            ->where('product_id', $product->id)
                            ->where('batch_number', $batchNumber)
                            ->first();

                        $delta = 0;
                        $movType = 'entrada';

                        if ($batch) {
                            $oldQty = (int) $batch->quantity;
                            if ($stockMode === 'replace') {
                                $batch->update([
                                    'quantity' => $stockQty,
                                    'expiration_date' => $expirationDate,
                                    'cost_price' => $unitCost > 0 ? $unitCost : $batch->cost_price,
                                ]);
                                $delta = $stockQty - $oldQty;
                                $movType = 'ajuste';
                            } else {
                                $batch->increment('quantity', $stockQty);
                                if ($unitCost > 0) {
                                    $batch->update(['cost_price' => $unitCost]);
                                }
                                $delta = $stockQty;
                                $movType = 'entrada';
                            }
                        } else {
                            $batch = InventoryBatch::create([
                                'branch_id' => $targetBranchId,
                                'product_id' => $product->id,
                                'batch_number' => $batchNumber,
                                'expiration_date' => $expirationDate,
                                'quantity' => max(0, $stockQty),
                                'cost_price' => $unitCost,
                            ]);
                            $delta = max(0, $stockQty);
                            $movType = 'entrada';
                        }

                        if ($delta !== 0) {
                            InventoryMovement::create([
                                'branch_id' => $targetBranchId,
                                'inventory_batch_id' => $batch->id,
                                'user_id' => $userId,
                                'type' => $movType,
                                'quantity' => $delta,
                                'reference_type' => 'excel_import',
                                'reference_id' => $product->id,
                                'notes' => "Sincronización Sucursal ({$sku} | Lote {$batchNumber} | Modo {$stockMode})",
                            ]);
                        }

                        $stats['batches_imported']++;
                    }
                });
            } catch (Throwable $exception) {
                $stats['errors'][] = "Fila {$excelRowNumber}: {$exception->getMessage()}";
            }
        }

        $stats['extra_columns_saved'] = count($extraColumnsUsed);

        Branch::whereKey($defaultBranchId)->update([
            'last_sheet_synced_at' => now(),
        ]);

        return $stats;
    }

    /**
     * Crea o actualiza las presentaciones permitidas según forma farmacéutica:
     * - Tabletas / Cápsulas: Unidad, Medio Blíster, Blíster, Caja
     * - Polvo / Sobres: Sobre (Unidad), Caja
     *
     * @param  array<string, string>  $record
     */
    protected function syncPresentationsForRow(Product $product, string $form, array $record, float $unitPrice): int
    {
        $saved = 0;

        if (in_array($form, ['tableta', 'capsula'], true)) {
            $blisterUnits = max(2, $this->parseInt($record['units_blister'] ?? null, 10));
            $halfUnits = max(1, $this->parseInt($record['units_half_blister'] ?? null, intdiv($blisterUnits, 2)));
            $boxUnits = max(2, $this->parseInt($record['units_box'] ?? null, 100));

            $priceUnit = $unitPrice;
            $priceBlister = $this->parseDecimal($record['price_blister'] ?? null);
            $priceHalf = $this->parseDecimal($record['price_half_blister'] ?? null);
            $priceBox = $this->parseDecimal($record['price_box'] ?? null);

            if ($priceUnit <= 0 && $priceBlister > 0) {
                $priceUnit = round($priceBlister / $blisterUnits, 2);
            }
            if ($priceBlister <= 0 && $priceUnit > 0) {
                $priceBlister = round($priceUnit * $blisterUnits, 2);
            }
            if ($priceHalf <= 0) {
                $priceHalf = $priceBlister > 0
                    ? round($priceBlister / 2, 2)
                    : round($priceUnit * $halfUnits, 2);
            }
            if ($priceBox <= 0 && $priceUnit > 0) {
                $priceBox = round($priceUnit * $boxUnits, 2);
            }

            $specs = [
                ['name' => 'Unidad', 'units' => 1, 'price' => $priceUnit, 'barcode' => $product->barcode, 'default' => true],
                ['name' => 'Medio Blíster', 'units' => $halfUnits, 'price' => $priceHalf, 'barcode' => null, 'default' => false],
                ['name' => 'Blíster', 'units' => $blisterUnits, 'price' => $priceBlister, 'barcode' => $this->nullIfEmpty($record['barcode_blister'] ?? null), 'default' => false],
                ['name' => 'Caja', 'units' => $boxUnits, 'price' => $priceBox, 'barcode' => $this->nullIfEmpty($record['barcode_box'] ?? null), 'default' => false],
            ];
        } elseif ($form === 'polvo_sobre') {
            $boxUnits = max(2, $this->parseInt($record['units_box'] ?? null, 12));
            $priceBox = $this->parseDecimal($record['price_box'] ?? null);
            $priceSobre = $unitPrice > 0 ? $unitPrice : ($priceBox > 0 ? round($priceBox / $boxUnits, 2) : 0.0);
            if ($priceBox <= 0 && $priceSobre > 0) {
                $priceBox = round($priceSobre * $boxUnits, 2);
            }

            $specs = [
                ['name' => 'Sobre (Unidad)', 'units' => 1, 'price' => $priceSobre, 'barcode' => $product->barcode, 'default' => true],
                ['name' => 'Caja', 'units' => $boxUnits, 'price' => $priceBox, 'barcode' => $this->nullIfEmpty($record['barcode_box'] ?? null), 'default' => false],
            ];
        } else {
            $specs = [
                ['name' => $product->base_unit_name ?: 'Unidad', 'units' => 1, 'price' => $unitPrice, 'barcode' => $product->barcode, 'default' => true],
            ];

            $boxUnits = $this->parseInt($record['units_box'] ?? null, 0);
            $priceBox = $this->parseDecimal($record['price_box'] ?? null);
            if ($boxUnits > 1 || $priceBox > 0) {
                $units = max(2, $boxUnits);
                $specs[] = [
                    'name' => 'Caja',
                    'units' => $units,
                    'price' => $priceBox > 0 ? $priceBox : round($unitPrice * $units, 2),
                    'barcode' => $this->nullIfEmpty($record['barcode_box'] ?? null),
                    'default' => false,
                ];
            }
        }

        foreach ($specs as $spec) {
            $existingPres = null;
            if ($spec['barcode'] !== null) {
                $existingPres = ProductPresentation::query()
                    ->where('product_id', $product->id)
                    ->where('barcode', $spec['barcode'])
                    ->first();
            }
            if (! $existingPres) {
                $existingPres = ProductPresentation::query()
                    ->where('product_id', $product->id)
                    ->where('name', $spec['name'])
                    ->first();
            }

            // Evita colisión si el mismo código de barras ya pertenece a otro registro.
            $safeBarcode = $spec['barcode'];
            if ($safeBarcode !== null) {
                $conflict = ProductPresentation::query()
                    ->where('barcode', $safeBarcode)
                    ->when($existingPres, fn ($q) => $q->where('id', '!=', $existingPres->id))
                    ->exists();
                if ($conflict) {
                    $safeBarcode = null;
                }
            }

            $payload = [
                'product_id' => $product->id,
                'name' => $spec['name'],
                'units_per_pack' => $spec['units'],
                'price' => $spec['price'],
                'barcode' => $safeBarcode,
                'is_default_pos' => $spec['default'],
                'sell_online' => true,
                'is_active' => true,
            ];

            if ($existingPres) {
                $existingPres->update($payload);
            } else {
                ProductPresentation::create($payload);
            }
            $saved++;
        }

        return $saved;
    }

    protected function normalizePharmaceuticalForm(?string $raw): string
    {
        $norm = $this->normalizeHeader((string) $raw);

        if (str_contains($norm, 'tableta') || str_contains($norm, 'pastilla') || str_contains($norm, 'comprimido')) {
            return 'tableta';
        }
        if (str_contains($norm, 'capsula')) {
            return 'capsula';
        }
        if (str_contains($norm, 'polvo') || str_contains($norm, 'sobre') || str_contains($norm, 'granulado')) {
            return 'polvo_sobre';
        }
        if (str_contains($norm, 'jarabe') || str_contains($norm, 'suspension') || str_contains($norm, 'solucion')) {
            return 'jarabe';
        }
        if (str_contains($norm, 'crema') || str_contains($norm, 'pomada') || str_contains($norm, 'unguento') || str_contains($norm, 'gel')) {
            return 'crema';
        }
        if (str_contains($norm, 'inyect') || str_contains($norm, 'ampolla')) {
            return 'inyectable';
        }
        if (str_contains($norm, 'gota')) {
            return 'gotas';
        }

        return 'otro';
    }

    protected function normalizeHeader(string $header): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($header)));
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '';

        return trim($clean);
    }

    protected function uniqueProductSlug(string $name, string $sku): string
    {
        $base = Str::slug($name) ?: 'producto';
        $candidate = $base;
        if (Product::where('slug', $candidate)->exists()) {
            $candidate = "{$base}-" . Str::slug($sku);
        }
        while (Product::where('slug', $candidate)->exists()) {
            $candidate = "{$base}-" . Str::lower(Str::random(4));
        }

        return $candidate;
    }

    protected function parseDecimal(?string $raw): float
    {
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', (string) $raw)) ?? '';

        return $clean !== '' ? round(max(0.0, (float) $clean), 2) : 0.0;
    }

    protected function parseInt(?string $raw, int $default = 0): int
    {
        $clean = preg_replace('/[^0-9\-]/', '', (string) $raw) ?? '';

        return $clean !== '' ? (int) $clean : $default;
    }

    protected function parseBoolean(?string $raw, bool $default = false): bool
    {
        $norm = $this->normalizeHeader((string) $raw);
        if ($norm === '') {
            return $default;
        }

        return in_array($norm, ['si', 'yes', '1', 'true', 'verdadero', 'x'], true);
    }

    protected function nullIfEmpty(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function resolveBranchId(?string $rawBranch, int $defaultBranchId, $branchesByCode, $branchesByName): int
    {
        $clean = trim((string) $rawBranch);
        if ($clean === '') {
            return $defaultBranchId;
        }

        $upper = mb_strtoupper($clean);
        if ($branchesByCode->has($upper)) {
            return (int) $branchesByCode->get($upper)->id;
        }

        $norm = $this->normalizeHeader($clean);
        if ($branchesByName->has($norm)) {
            return (int) $branchesByName->get($norm)->id;
        }

        return $defaultBranchId;
    }
}
