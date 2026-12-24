<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Laboratory;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Support\XlsxWorkbookBuilder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InventoryExcelExportService
{
    public const VALID_SCOPES = [
        'todo',
        'en_existencia',
        'stock_bajo',
        'agotados',
        'por_vencer',
        'vendido',
        'reorden',
        'registro_bodega',
        'registro_total',
    ];

    public const SCOPE_LABELS = [
        'todo' => 'Todo el Inventario (Catálogo Completo + Parámetros)',
        'en_existencia' => 'Solo En Existencia (Stock Disponible > 0)',
        'stock_bajo' => 'Solo Stock Bajo / En Alerta',
        'agotados' => 'Solo Productos Agotados (0 Existencias)',
        'por_vencer' => 'Solo Lotes Próximos a Vencer o Vencidos',
        'vendido' => 'Solo Lo Vendido (Resumen y Detalle)',
        'reorden' => 'Sugerencia Automática de Compra (Qué Pedir)',
        'registro_bodega' => 'Registro Completo de Bodega (Inventario + Lotes + Kardex)',
        'registro_total' => 'Registro Total (Inventario + Lotes + Vendido + Kardex)',
    ];

    public const SCOPE_FILE_SLUGS = [
        'todo' => 'Todo',
        'en_existencia' => 'EnExistencia',
        'stock_bajo' => 'StockBajo',
        'agotados' => 'Agotados',
        'por_vencer' => 'PorVencer',
        'vendido' => 'LoVendido',
        'reorden' => 'SugerenciaCompra',
        'registro_bodega' => 'RegistroBodega',
        'registro_total' => 'RegistroTotal',
    ];

    public function __construct(
        protected SystemSettingsService $settingsService,
    ) {}

    /**
     * Genera el libro Excel (.xlsx) de inventario con logotipo AZUR-E S.A.
     * y todos los parámetros según el alcance y filtros elegidos.
     *
     * @param  array{
     *     scope?: string,
     *     branch_id?: int|null,
     *     laboratory_id?: int|null,
     *     category_id?: int|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     include_batches?: bool
     * }  $filters
     */
    public function buildWorkbook(array $filters, User $generatedBy): string
    {
        $scope = in_array($filters['scope'] ?? 'todo', self::VALID_SCOPES, true)
            ? (string) $filters['scope']
            : 'todo';

        $branchId = isset($filters['branch_id']) && $filters['branch_id'] > 0
            ? (int) $filters['branch_id']
            : null;
        $laboratoryId = isset($filters['laboratory_id']) && $filters['laboratory_id'] > 0
            ? (int) $filters['laboratory_id']
            : null;
        $categoryId = isset($filters['category_id']) && $filters['category_id'] > 0
            ? (int) $filters['category_id']
            : null;
        $dateFrom = ! empty($filters['date_from']) ? (string) $filters['date_from'] : null;
        $dateTo = ! empty($filters['date_to']) ? (string) $filters['date_to'] : null;
        $includeBatches = (bool) ($filters['include_batches'] ?? true);

        $activeBranches = Branch::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'code']);

        $branchLabel = $branchId
            ? ($activeBranches->firstWhere('id', $branchId)?->name ?? "Sucursal #{$branchId}")
            : 'Todas las Sucursales (Consolidado)';

        $filterParts = ["Sucursal: {$branchLabel}"];
        if ($laboratoryId) {
            $labName = Laboratory::query()->whereKey($laboratoryId)->value('name') ?? "#{$laboratoryId}";
            $filterParts[] = "Casa: {$labName}";
        }
        if ($categoryId) {
            $catName = Category::query()->whereKey($categoryId)->value('name') ?? "#{$categoryId}";
            $filterParts[] = "Categoría: {$catName}";
        }
        if ($dateFrom || $dateTo) {
            $fromStr = $dateFrom ? Carbon::parse($dateFrom)->format('d/m/Y') : 'Inicio';
            $toStr = $dateTo ? Carbon::parse($dateTo)->format('d/m/Y') : 'Hoy';
            $filterParts[] = "Fechas: {$fromStr} a {$toStr}";
        }
        $filterParts[] = "Generado por: {$generatedBy->name} (" . now()->format('d/m/Y H:i') . ')';
        $subtitle = implode(' | ', $filterParts);

        $xlsx = (new XlsxWorkbookBuilder())
            ->setLogoPath(public_path('images/logo-excel.png'));

        // Pre-agregación de lotes vigentes (evita N+1)
        $stockByProductBranch = $this->loadActiveBatchMetrics($branchId);

        // 1. Hoja de Inventario (Catálogo + Todos los parámetros + Existencias)
        if (in_array($scope, ['todo', 'en_existencia', 'stock_bajo', 'agotados', 'registro_bodega', 'registro_total'], true)) {
            $this->buildInventorySheet(
                $xlsx,
                $scope,
                $branchId,
                $laboratoryId,
                $categoryId,
                $activeBranches,
                $stockByProductBranch,
                $subtitle
            );
        }

        // 2. Hoja de Lotes y Vencimientos
        $shouldBuildBatches = in_array($scope, ['por_vencer', 'registro_bodega', 'registro_total'], true)
            || ($includeBatches && ! in_array($scope, ['vendido', 'reorden'], true));

        if ($shouldBuildBatches) {
            $this->buildBatchesSheet(
                $xlsx,
                $scope,
                $branchId,
                $laboratoryId,
                $categoryId,
                $subtitle
            );
        }

        // 2b. Hoja de Sugerencia Automática de Compra (Qué pedir)
        if ($scope === 'reorden') {
            $this->buildReorderSheet($xlsx, $branchId, $subtitle);
        }

        // 3. Hojas de Lo Vendido (Resumen + Detalle) — solo cuando el controlador ya verificó Super Admin
        if (in_array($scope, ['vendido', 'registro_total'], true)) {
            $this->buildSalesSheets(
                $xlsx,
                $branchId,
                $laboratoryId,
                $categoryId,
                $dateFrom,
                $dateTo,
                $stockByProductBranch,
                $subtitle
            );
        }

        // 4. Hoja de Kardex (Movimientos de bodega)
        if (in_array($scope, ['registro_bodega', 'registro_total'], true)) {
            $this->buildKardexSheet(
                $xlsx,
                $branchId,
                $laboratoryId,
                $categoryId,
                $dateFrom,
                $dateTo,
                $subtitle
            );
        }

        return $xlsx->saveToTempFile('azur_inventario_');
    }

    /**
     * @return array<int, array<int, array{qty: int, min_exp: ?string, cost_sum: float}>>
     */
    protected function loadActiveBatchMetrics(?int $branchId): array
    {
        $today = now()->toDateString();

        $rows = DB::table('inventory_batches')
            ->where('quantity', '>', 0)
            ->where('expiration_date', '>=', $today)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('product_id', 'branch_id')
            ->selectRaw(
                'product_id, branch_id, '
                . 'SUM(quantity) as total_qty, '
                . 'MIN(expiration_date) as min_exp, '
                . 'SUM(quantity * COALESCE(cost_price, 0)) as total_cost'
            )
            ->get();

        $matrix = [];
        foreach ($rows as $row) {
            $matrix[(int) $row->product_id][(int) $row->branch_id] = [
                'qty' => (int) $row->total_qty,
                'min_exp' => $row->min_exp ? (string) $row->min_exp : null,
                'cost_sum' => (float) $row->total_cost,
            ];
        }

        return $matrix;
    }

    /**
     * @param  Collection<int, Branch>  $activeBranches
     * @param  array<int, array<int, array{qty: int, min_exp: ?string, cost_sum: float}>>  $stockMatrix
     */
    protected function buildInventorySheet(
        XlsxWorkbookBuilder $xlsx,
        string $scope,
        ?int $branchId,
        ?int $laboratoryId,
        ?int $categoryId,
        Collection $activeBranches,
        array $stockMatrix,
        string $subtitle
    ): void {
        $sheet = $xlsx->addSheet('Inventario');
        $isGlobal = $branchId === null;

        $products = Product::query()
            ->with(['category', 'laboratory', 'presentations', 'branchProducts'])
            ->when($branchId !== null, function (Builder $query) use ($branchId): void {
                $query->where(function (Builder $sub) use ($branchId): void {
                    $sub->whereHas('branchProducts', fn (Builder $bp) => $bp->where('branch_id', $branchId))
                        ->orWhereHas('inventoryBatches', fn (Builder $ib) => $ib->where('branch_id', $branchId));
                });
            })
            ->when($laboratoryId !== null, fn (Builder $q) => $q->where('laboratory_id', $laboratoryId))
            ->when($categoryId !== null, fn (Builder $q) => $q->where('category_id', $categoryId))
            ->orderBy('name')
            ->get();

        $headers = [
            'SKU',
            'Código de Barras',
            'Medicamento',
            'Casa Farmacéutica',
            'Categoría',
            'Principio Activo',
            'Forma Farmacéutica',
            'Ubicación / Estantería',
            'Uso Terapéutico',
            'Dosis / Indicaciones',
            'Descripción',
            'Requiere Receta',
            'Estado',
            'Unidad Base',
            'U. por Blíster',
            'Blísters por Caja',
            'U. por Caja',
            'Alerta Configurada',
            'Presentaciones y Precios (Q)',
            'Precio Base (Q)',
        ];

        $branchColumns = [];
        if ($isGlobal) {
            foreach ($activeBranches as $b) {
                $headers[] = "Stock {$b->name} (u.)";
                $branchColumns[] = (int) $b->id;
            }
            $headers[] = 'Stock Total (u.)';
        } else {
            $headers[] = 'Stock Sucursal (u.)';
        }

        $headers[] = 'Stock Legible (Cajas/Blísters/U.)';
        $headers[] = 'Estado Stock';
        $headers[] = 'Vencimiento Más Próximo';
        $headers[] = 'Costo Promedio (Q)';
        $headers[] = 'Valor al Costo (Q)';
        $headers[] = 'Parámetros Adicionales';

        $lastCol = count($headers);
        $widths = [
            1 => 15, 2 => 18, 3 => 34, 4 => 22, 5 => 18, 6 => 22, 7 => 18, 8 => 18,
            9 => 28, 10 => 28, 11 => 28, 12 => 14, 13 => 12, 14 => 14, 15 => 13,
            16 => 14, 17 => 12, 18 => 20, 19 => 32, 20 => 15,
        ];
        $colPtr = 21;
        if ($isGlobal) {
            foreach ($branchColumns as $_) {
                $widths[$colPtr++] = 18;
            }
        }
        $widths[$colPtr++] = 16; // Stock total / sucursal
        $widths[$colPtr++] = 26; // Stock legible
        $widths[$colPtr++] = 14; // Estado stock
        $widths[$colPtr++] = 18; // Vencimiento
        $widths[$colPtr++] = 16; // Costo promedio
        $widths[$colPtr++] = 17; // Valor al costo
        $widths[$colPtr] = 34;   // Parámetros adicionales

        $xlsx->setColumnWidths($sheet, $widths);
        $title = 'INVENTARIO GENERAL — ' . mb_strtoupper(self::SCOPE_LABELS[$scope] ?? $scope);
        $xlsx->applyBrandHeader($sheet, $title, $subtitle, $lastCol);

        $headerRow = 6;
        $xlsx->setRowHeight($sheet, $headerRow, 28);
        foreach ($headers as $idx => $label) {
            $xlsx->setCellString($sheet, $headerRow, $idx + 1, $label, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $row = 7;
        $totalUnitsSum = 0;
        $totalValueSum = 0.0;
        $branchTotals = array_fill_keys($branchColumns, 0);
        $alertLabels = [
            'caja' => 'Cajas',
            'blister' => 'Blísters',
            'unidad' => 'Unidades',
        ];
        $formLabels = Product::pharmaceuticalForms();

        foreach ($products as $product) {
            $byBranch = $stockMatrix[$product->id] ?? [];

            $stockTotal = 0;
            $costSum = 0.0;
            $minExp = null;

            foreach ($byBranch as $metrics) {
                $stockTotal += $metrics['qty'];
                $costSum += $metrics['cost_sum'];
                if ($metrics['min_exp'] !== null && ($minExp === null || $metrics['min_exp'] < $minExp)) {
                    $minExp = $metrics['min_exp'];
                }
            }

            $threshold = (int) $product->min_stock_alert;

            // Filtros de alcance
            if ($scope === 'en_existencia' && $stockTotal <= 0) {
                continue;
            }
            if ($scope === 'agotados' && $stockTotal > 0) {
                continue;
            }
            if ($scope === 'stock_bajo' && ($threshold <= 0 || $stockTotal > $threshold)) {
                continue;
            }

            $isZebra = (($row - 7) % 2) === 1;
            $textStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
            $currStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;

            $avgCost = $stockTotal > 0 ? round($costSum / $stockTotal, 4) : 0.0;
            $totalCostValue = round($costSum, 2);

            $stockStatus = match (true) {
                $stockTotal <= 0 => 'AGOTADO',
                $threshold > 0 && $stockTotal <= $threshold => 'STOCK BAJO',
                default => 'OK',
            };
            $statusStyle = $stockStatus === 'OK' ? $textStyle : XlsxWorkbookBuilder::STYLE_DANGER_TEXT;

            $shelf = $branchId !== null
                ? ($product->shelfLocationForBranch($branchId) ?: '')
                : ($product->shelf_location ?: '');

            $alertText = $threshold > 0
                ? (($product->alert_quantity ?? $threshold) . ' ' . ($alertLabels[$product->alert_unit ?? 'unidad'] ?? 'Unidades') . " ({$threshold} u.)")
                : 'Sin alerta';

            $presentationsText = $product->presentations
                ->where('is_active', true)
                ->sortBy('units_per_pack')
                ->map(fn ($p): string => "{$p->name} (x{$p->units_per_pack}): Q" . number_format((float) $p->price, 2) . ($p->barcode ? " [CB:{$p->barcode}]" : ''))
                ->implode(' | ');

            $extraAttrs = '';
            if (is_array($product->extra_attributes) && ! empty($product->extra_attributes)) {
                $pairs = [];
                foreach ($product->extra_attributes as $k => $v) {
                    if ($v !== null && $v !== '') {
                        $valStr = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
                        $pairs[] = "{$k}: {$valStr}";
                    }
                }
                $extraAttrs = implode(' | ', $pairs);
            }

            $c = 1;
            $xlsx->setCellString($sheet, $row, $c++, $product->sku, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->barcode ?? '', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->name, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->laboratory?->name ?? 'Sin asignar', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->category?->name ?? 'Sin categoría', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->active_ingredient ?? '', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $formLabels[$product->pharmaceutical_form] ?? ($product->pharmaceutical_form ?? ''), $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $shelf, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->therapeutic_use ?? '', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->dosage_instructions ?? '', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->description ?? '', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->requires_prescription ? 'Sí' : 'No', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->is_active ? 'Activo' : 'Inactivo', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->base_unit_name ?? 'Unidad', $textStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, (int) ($product->units_per_blister ?? 0), $textStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, (int) ($product->blisters_per_box ?? 0), $textStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, (int) ($product->units_per_box ?? 0), $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $alertText, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $presentationsText, $textStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, (float) $product->price, $currStyle);

            if ($isGlobal) {
                foreach ($branchColumns as $bId) {
                    $bQty = (int) ($byBranch[$bId]['qty'] ?? 0);
                    $branchTotals[$bId] += $bQty;
                    $xlsx->setCellNumber($sheet, $row, $c++, $bQty, $textStyle);
                }
            }

            $xlsx->setCellNumber($sheet, $row, $c++, $stockTotal, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->formatBaseUnits($stockTotal), $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $stockStatus, $statusStyle);
            $xlsx->setCellString($sheet, $row, $c++, $minExp ? Carbon::parse($minExp)->format('d/m/Y') : '-', $textStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, $avgCost, $currStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, $totalCostValue, $currStyle);
            $xlsx->setCellString($sheet, $row, $c, $extraAttrs, $textStyle);

            $totalUnitsSum += $stockTotal;
            $totalValueSum += $totalCostValue;
            $row++;
        }

        // Fila de totales
        $countRows = $row - 7;
        for ($col = 1; $col <= $lastCol; $col++) {
            $xlsx->setCellString($sheet, $row, $col, '', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        }
        $xlsx->setCellString($sheet, $row, 1, "TOTAL ({$countRows} medicamentos)", XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);

        $totalColPtr = 21;
        if ($isGlobal) {
            foreach ($branchColumns as $bId) {
                $xlsx->setCellNumber($sheet, $row, $totalColPtr++, $branchTotals[$bId], XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
            }
        }
        $xlsx->setCellNumber($sheet, $row, $totalColPtr, $totalUnitsSum, XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sheet, $row, $totalColPtr + 5, round($totalValueSum, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
    }

    protected function buildBatchesSheet(
        XlsxWorkbookBuilder $xlsx,
        string $scope,
        ?int $branchId,
        ?int $laboratoryId,
        ?int $categoryId,
        string $subtitle
    ): void {
        $sheet = $xlsx->addSheet('Lotes y Vencimientos');

        $dCrit = max(1, $this->settingsService->getInt('expiry_days_critical', 30));
        $dWarn = max($dCrit + 1, $this->settingsService->getInt('expiry_days_warning', 60));
        $dNotice = max($dWarn + 1, $this->settingsService->getInt('expiry_days_notice', 90));
        $today = now()->startOfDay();
        $noticeLimit = now()->addDays($dNotice)->toDateString();

        $batches = InventoryBatch::query()
            ->with(['branch', 'product.laboratory', 'product.presentations'])
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($laboratoryId !== null, fn (Builder $q) => $q->whereHas('product', fn (Builder $p) => $p->where('laboratory_id', $laboratoryId)))
            ->when($categoryId !== null, fn (Builder $q) => $q->whereHas('product', fn (Builder $p) => $p->where('category_id', $categoryId)))
            ->when($scope === 'por_vencer', fn (Builder $q) => $q->where('quantity', '>', 0)->where('expiration_date', '<=', $noticeLimit))
            ->when($scope === 'en_existencia', fn (Builder $q) => $q->where('quantity', '>', 0)->where('expiration_date', '>=', $today->toDateString()))
            ->when($scope === 'agotados', fn (Builder $q) => $q->where('quantity', '<=', 0))
            ->orderBy('expiration_date')
            ->orderBy('branch_id')
            ->get();

        $headers = [
            'Sucursal',
            'SKU',
            'Medicamento',
            'Casa Farmacéutica',
            'Ubicación',
            'No. Lote',
            'Fecha Vencimiento',
            'Días Restantes',
            'Estado Vencimiento',
            'Cantidad (u.)',
            'Desglose Legible',
            'Costo Unit. (Q)',
            'Valor Lote (Q)',
        ];

        $lastCol = count($headers);
        $xlsx->setColumnWidths($sheet, [
            1 => 24, 2 => 15, 3 => 34, 4 => 22, 5 => 14, 6 => 18, 7 => 17,
            8 => 14, 9 => 18, 10 => 14, 11 => 24, 12 => 15, 13 => 16,
        ]);
        $xlsx->applyBrandHeader(
            $sheet,
            $scope === 'por_vencer' ? "LOTES PRÓXIMOS A VENCER (≤ {$dNotice} DÍAS) Y VENCIDOS" : 'DETALLE DE LOTES Y FECHAS DE VENCIMIENTO (FEFO)',
            $subtitle,
            $lastCol
        );

        $headerRow = 6;
        $xlsx->setRowHeight($sheet, $headerRow, 26);
        foreach ($headers as $idx => $label) {
            $xlsx->setCellString($sheet, $headerRow, $idx + 1, $label, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $row = 7;
        $sumUnits = 0;
        $sumValue = 0.0;

        foreach ($batches as $batch) {
            $product = $batch->product;
            if (! $product) {
                continue;
            }

            $qty = (int) $batch->quantity;
            $cost = (float) $batch->cost_price;
            $value = round($qty * $cost, 2);
            $exp = $batch->expiration_date ? Carbon::parse($batch->expiration_date)->startOfDay() : null;
            $daysLeft = $exp ? (int) $today->diffInDays($exp, false) : null;

            $expState = match (true) {
                $daysLeft === null => 'SIN FECHA',
                $daysLeft < 0 => 'VENCIDO',
                $daysLeft <= $dCrit => "CRÍTICO (≤{$dCrit}d)",
                $daysLeft <= $dWarn => "ALERTA (≤{$dWarn}d)",
                $daysLeft <= $dNotice => "PRÓXIMO (≤{$dNotice}d)",
                default => 'VIGENTE',
            };

            $isZebra = (($row - 7) % 2) === 1;
            $textStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
            $currStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;
            $stateStyle = in_array($expState, ['VENCIDO'], true) || str_starts_with($expState, 'CRÍTICO')
                ? XlsxWorkbookBuilder::STYLE_DANGER_TEXT
                : $textStyle;

            $c = 1;
            $xlsx->setCellString($sheet, $row, $c++, $batch->branch?->name ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->sku, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->name, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->laboratory?->name ?? 'Sin asignar', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->shelfLocationForBranch((int) $batch->branch_id) ?: '', $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $batch->batch_number, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $exp ? $exp->format('d/m/Y') : '-', $textStyle);
            if ($daysLeft !== null) {
                $xlsx->setCellNumber($sheet, $row, $c++, $daysLeft, $stateStyle);
            } else {
                $xlsx->setCellString($sheet, $row, $c++, '-', $textStyle);
            }
            $xlsx->setCellString($sheet, $row, $c++, $expState, $stateStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, $qty, $textStyle);
            $xlsx->setCellString($sheet, $row, $c++, $product->formatBaseUnits($qty), $textStyle);
            $xlsx->setCellNumber($sheet, $row, $c++, round($cost, 4), $currStyle);
            $xlsx->setCellNumber($sheet, $row, $c, $value, $currStyle);

            $sumUnits += $qty;
            $sumValue += $value;
            $row++;
        }

        $countRows = $row - 7;
        for ($col = 1; $col <= $lastCol; $col++) {
            $xlsx->setCellString($sheet, $row, $col, '', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        }
        $xlsx->setCellString($sheet, $row, 1, "TOTAL ({$countRows} lotes)", XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sheet, $row, 10, $sumUnits, XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sheet, $row, 13, round($sumValue, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
    }

    /**
     * @param  array<int, array<int, array{qty: int, min_exp: ?string, cost_sum: float}>>  $stockMatrix
     */
    protected function buildSalesSheets(
        XlsxWorkbookBuilder $xlsx,
        ?int $branchId,
        ?int $laboratoryId,
        ?int $categoryId,
        ?string $dateFrom,
        ?string $dateTo,
        array $stockMatrix,
        string $subtitle
    ): void {
        $items = OrderItem::query()
            ->with(['order.branch', 'order.cashier', 'product.laboratory', 'product.presentations', 'presentation'])
            ->whereHas('order', function (Builder $q) use ($branchId, $dateFrom, $dateTo): void {
                $q->where('order_status', 'completado')
                    ->when($branchId !== null, fn (Builder $oq) => $oq->where('branch_id', $branchId))
                    ->when($dateFrom !== null, fn (Builder $oq) => $oq->where('created_at', '>=', Carbon::parse($dateFrom)->startOfDay()))
                    ->when($dateTo !== null, fn (Builder $oq) => $oq->where('created_at', '<=', Carbon::parse($dateTo)->endOfDay()));
            })
            ->when($laboratoryId !== null, fn (Builder $q) => $q->whereHas('product', fn (Builder $p) => $p->where('laboratory_id', $laboratoryId)))
            ->when($categoryId !== null, fn (Builder $q) => $q->whereHas('product', fn (Builder $p) => $p->where('category_id', $categoryId)))
            ->get()
            ->sortByDesc(fn (OrderItem $item) => $item->order?->created_at?->timestamp ?? 0);

        // Hoja Resumen de Lo Vendido
        $sSum = $xlsx->addSheet('Lo Vendido (Resumen)');
        $sumHeaders = [
            'Sucursal',
            'SKU',
            'Medicamento',
            'Casa Farmacéutica',
            'Presentación',
            'Paquetes Vendidos',
            'Unidades Base Vendidas',
            'Total Vendido (Q)',
            'Stock Restante (u.)',
            'Stock Legible Restante',
        ];
        $sumLastCol = count($sumHeaders);
        $xlsx->setColumnWidths($sSum, [
            1 => 24, 2 => 15, 3 => 34, 4 => 22, 5 => 18,
            6 => 16, 7 => 18, 8 => 17, 9 => 17, 10 => 24,
        ]);
        $xlsx->applyBrandHeader($sSum, 'RESUMEN DE LO VENDIDO POR MEDICAMENTO', $subtitle, $sumLastCol);

        $headerRow = 6;
        $xlsx->setRowHeight($sSum, $headerRow, 26);
        foreach ($sumHeaders as $idx => $label) {
            $xlsx->setCellString($sSum, $headerRow, $idx + 1, $label, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $grouped = [];
        foreach ($items as $item) {
            $order = $item->order;
            $product = $item->product;
            if (! $order || ! $product) {
                continue;
            }
            $presName = $item->presentation?->name ?? 'Presentación estándar';
            $key = "{$order->branch_id}|{$product->id}|{$presName}";

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'branch_id' => (int) $order->branch_id,
                    'branch_name' => $order->branch?->name ?? '-',
                    'product' => $product,
                    'pres_name' => $presName,
                    'packs' => 0,
                    'units' => 0,
                    'amount' => 0.0,
                ];
            }

            $grouped[$key]['packs'] += (int) $item->quantity;
            $grouped[$key]['units'] += (int) ($item->units_deducted ?? $item->quantity);
            $grouped[$key]['amount'] += (float) $item->subtotal;
        }

        uasort($grouped, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        $row = 7;
        $totalPacks = 0;
        $totalUnitsSold = 0;
        $totalAmountSold = 0.0;

        foreach ($grouped as $g) {
            $product = $g['product'];
            $stockLeft = (int) ($stockMatrix[$product->id][$g['branch_id']]['qty'] ?? 0);
            $isZebra = (($row - 7) % 2) === 1;
            $textStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
            $currStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;

            $xlsx->setCellString($sSum, $row, 1, $g['branch_name'], $textStyle);
            $xlsx->setCellString($sSum, $row, 2, $product->sku, $textStyle);
            $xlsx->setCellString($sSum, $row, 3, $product->name, $textStyle);
            $xlsx->setCellString($sSum, $row, 4, $product->laboratory?->name ?? 'Sin asignar', $textStyle);
            $xlsx->setCellString($sSum, $row, 5, $g['pres_name'], $textStyle);
            $xlsx->setCellNumber($sSum, $row, 6, $g['packs'], $textStyle);
            $xlsx->setCellNumber($sSum, $row, 7, $g['units'], $textStyle);
            $xlsx->setCellNumber($sSum, $row, 8, round($g['amount'], 2), $currStyle);
            $xlsx->setCellNumber($sSum, $row, 9, $stockLeft, $textStyle);
            $xlsx->setCellString($sSum, $row, 10, $product->formatBaseUnits($stockLeft), $textStyle);

            $totalPacks += $g['packs'];
            $totalUnitsSold += $g['units'];
            $totalAmountSold += $g['amount'];
            $row++;
        }

        for ($col = 1; $col <= $sumLastCol; $col++) {
            $xlsx->setCellString($sSum, $row, $col, '', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        }
        $xlsx->setCellString($sSum, $row, 1, 'TOTAL VENDIDO (' . count($grouped) . ' renglones)', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sSum, $row, 6, $totalPacks, XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sSum, $row, 7, $totalUnitsSold, XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sSum, $row, 8, round($totalAmountSold, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);

        // Hoja Detalle de Ventas
        $sDet = $xlsx->addSheet('Detalle de Ventas');
        $detHeaders = [
            'Fecha y Hora',
            'No. Orden',
            'Sucursal',
            'Empleado / Cajero',
            'SKU',
            'Medicamento',
            'Presentación',
            'Cantidad',
            'Unidades Base',
            'Precio Unit. (Q)',
            'Subtotal Línea (Q)',
            'Descuento Orden (Q)',
        ];
        $detLastCol = count($detHeaders);
        $xlsx->setColumnWidths($sDet, [
            1 => 19, 2 => 18, 3 => 24, 4 => 24, 5 => 15, 6 => 32,
            7 => 18, 8 => 12, 9 => 15, 10 => 15, 11 => 16, 12 => 17,
        ]);
        $xlsx->applyBrandHeader($sDet, 'DETALLE COMPLETO DE VENTAS REALIZADAS', $subtitle, $detLastCol);

        $xlsx->setRowHeight($sDet, $headerRow, 26);
        foreach ($detHeaders as $idx => $label) {
            $xlsx->setCellString($sDet, $headerRow, $idx + 1, $label, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $row = 7;
        $detUnits = 0;
        $detSubtotal = 0.0;

        foreach ($items as $item) {
            $order = $item->order;
            $product = $item->product;
            if (! $order || ! $product) {
                continue;
            }

            $isZebra = (($row - 7) % 2) === 1;
            $textStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
            $currStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;
            $units = (int) ($item->units_deducted ?? $item->quantity);
            $sub = (float) $item->subtotal;

            $xlsx->setCellString($sDet, $row, 1, $order->created_at?->format('d/m/Y H:i') ?? '-', $textStyle);
            $xlsx->setCellString($sDet, $row, 2, (string) $order->order_number, $textStyle);
            $xlsx->setCellString($sDet, $row, 3, $order->branch?->name ?? '-', $textStyle);
            $xlsx->setCellString($sDet, $row, 4, $order->cashier?->name ?? '-', $textStyle);
            $xlsx->setCellString($sDet, $row, 5, $product->sku, $textStyle);
            $xlsx->setCellString($sDet, $row, 6, $product->name, $textStyle);
            $xlsx->setCellString($sDet, $row, 7, $item->presentation?->name ?? 'Estándar', $textStyle);
            $xlsx->setCellNumber($sDet, $row, 8, (int) $item->quantity, $textStyle);
            $xlsx->setCellNumber($sDet, $row, 9, $units, $textStyle);
            $xlsx->setCellNumber($sDet, $row, 10, (float) $item->unit_price, $currStyle);
            $xlsx->setCellNumber($sDet, $row, 11, round($sub, 2), $currStyle);
            $xlsx->setCellNumber($sDet, $row, 12, (float) ($order->discount_amount ?? 0), $currStyle);

            $detUnits += $units;
            $detSubtotal += $sub;
            $row++;
        }

        for ($col = 1; $col <= $detLastCol; $col++) {
            $xlsx->setCellString($sDet, $row, $col, '', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        }
        $xlsx->setCellString($sDet, $row, 1, 'TOTAL (' . ($row - 7) . ' líneas)', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sDet, $row, 9, $detUnits, XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sDet, $row, 11, round($detSubtotal, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
    }

    protected function buildKardexSheet(
        XlsxWorkbookBuilder $xlsx,
        ?int $branchId,
        ?int $laboratoryId,
        ?int $categoryId,
        ?string $dateFrom,
        ?string $dateTo,
        string $subtitle
    ): void {
        $sheet = $xlsx->addSheet('Kardex Movimientos');
        $limit = 5000;

        $movements = InventoryMovement::query()
            ->with(['branch', 'user', 'inventoryBatch.product.laboratory'])
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($dateFrom !== null, fn (Builder $q) => $q->where('created_at', '>=', Carbon::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== null, fn (Builder $q) => $q->where('created_at', '<=', Carbon::parse($dateTo)->endOfDay()))
            ->when($laboratoryId !== null, fn (Builder $q) => $q->whereHas('inventoryBatch.product', fn (Builder $p) => $p->where('laboratory_id', $laboratoryId)))
            ->when($categoryId !== null, fn (Builder $q) => $q->whereHas('inventoryBatch.product', fn (Builder $p) => $p->where('category_id', $categoryId)))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $headers = [
            'Fecha y Hora',
            'Sucursal',
            'Tipo Movimiento',
            'SKU',
            'Medicamento',
            'Casa Farmacéutica',
            'No. Lote',
            'Cantidad (u.)',
            'Usuario',
            'Motivo / Notas',
        ];
        $lastCol = count($headers);
        $xlsx->setColumnWidths($sheet, [
            1 => 19, 2 => 24, 3 => 20, 4 => 15, 5 => 32,
            6 => 22, 7 => 18, 8 => 14, 9 => 22, 10 => 40,
        ]);
        $xlsx->applyBrandHeader($sheet, 'KARDEX — HISTORIAL DE MOVIMIENTOS DE BODEGA', $subtitle, $lastCol);

        $headerRow = 6;
        $xlsx->setRowHeight($sheet, $headerRow, 26);
        foreach ($headers as $idx => $label) {
            $xlsx->setCellString($sheet, $headerRow, $idx + 1, $label, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $row = 7;
        foreach ($movements as $mov) {
            $batch = $mov->inventoryBatch;
            $product = $batch?->product;
            $isZebra = (($row - 7) % 2) === 1;
            $textStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;

            $xlsx->setCellString($sheet, $row, 1, $mov->created_at?->format('d/m/Y H:i') ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, 2, $mov->branch?->name ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, 3, strtoupper(str_replace('_', ' ', (string) $mov->type)), $textStyle);
            $xlsx->setCellString($sheet, $row, 4, $product?->sku ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, 5, $product?->name ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, 6, $product?->laboratory?->name ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, 7, $batch?->batch_number ?? '-', $textStyle);
            $xlsx->setCellNumber($sheet, $row, 8, (int) $mov->quantity, $textStyle);
            $xlsx->setCellString($sheet, $row, 9, $mov->user?->name ?? '-', $textStyle);
            $xlsx->setCellString($sheet, $row, 10, (string) ($mov->notes ?? ''), $textStyle);
            $row++;
        }

        if ($movements->count() >= $limit) {
            $xlsx->setCellString($sheet, $row, 1, "Nota: se muestran los {$limit} movimientos más recientes. Usa filtros de fecha para rangos específicos.", XlsxWorkbookBuilder::STYLE_META);
        }
    }

    protected function buildReorderSheet(
        XlsxWorkbookBuilder $xlsx,
        ?int $branchId,
        string $subtitle
    ): void {
        $sheet = $xlsx->addSheet('Sugerencia de Compra');
        $coverageDays = max(1, $this->settingsService->getInt('reorder_coverage_days', 14));

        $rows = app(SalesAnalyticsService::class)
            ->reorderSuggestions($branchId, $coverageDays, 30, 500)
            ->sort(function (array $a, array $b): int {
                $cmp = strcmp($a['laboratory_name'], $b['laboratory_name']);

                return $cmp !== 0 ? $cmp : ($b['suggested_units'] <=> $a['suggested_units']);
            })
            ->values();

        $headers = [
            'Casa Farmacéutica',
            'SKU',
            'Medicamento',
            'Stock Actual (u.)',
            'Stock Legible',
            'Vendido 30d (u.)',
            'Días Cobertura',
            'Stock Objetivo (u.)',
            'Pedir Sugerido (u.)',
            'Pedir Legible (Cajas/Blísters/U.)',
            'Costo Unit. Est. (Q)',
            'Inversión Estimada (Q)',
        ];
        $lastCol = count($headers);
        $xlsx->setColumnWidths($sheet, [
            1 => 24, 2 => 15, 3 => 34, 4 => 15, 5 => 22, 6 => 15,
            7 => 15, 8 => 16, 9 => 16, 10 => 26, 11 => 16, 12 => 18,
        ]);
        $xlsx->applyBrandHeader(
            $sheet,
            "SUGERENCIA AUTOMÁTICA DE COMPRA (COBERTURA {$coverageDays} DÍAS)",
            $subtitle,
            $lastCol
        );

        $headerRow = 6;
        $xlsx->setRowHeight($sheet, $headerRow, 28);
        foreach ($headers as $idx => $label) {
            $xlsx->setCellString($sheet, $headerRow, $idx + 1, $label, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $r = 7;
        $sumUnits = 0;
        $sumCost = 0.0;

        foreach ($rows as $item) {
            $isZebra = (($r - 7) % 2) === 1;
            $textStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
            $currStyle = $isZebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;
            $urgentStyle = $item['current_stock'] === 0 ? XlsxWorkbookBuilder::STYLE_DANGER_TEXT : $textStyle;

            $xlsx->setCellString($sheet, $r, 1, $item['laboratory_name'], $textStyle);
            $xlsx->setCellString($sheet, $r, 2, $item['sku'], $textStyle);
            $xlsx->setCellString($sheet, $r, 3, $item['name'], $textStyle);
            $xlsx->setCellNumber($sheet, $r, 4, (int) $item['current_stock'], $urgentStyle);
            $xlsx->setCellString($sheet, $r, 5, $item['current_stock_formatted'], $urgentStyle);
            $xlsx->setCellNumber($sheet, $r, 6, (int) $item['sold_30d'], $textStyle);
            $xlsx->setCellString($sheet, $r, 7, $item['days_of_cover'] !== null ? ($item['days_of_cover'] . ' días') : 'Sin venta', $textStyle);
            $xlsx->setCellNumber($sheet, $r, 8, (int) $item['target_stock'], $textStyle);
            $xlsx->setCellNumber($sheet, $r, 9, (int) $item['suggested_units'], $textStyle);
            $xlsx->setCellString($sheet, $r, 10, $item['suggested_formatted'], $textStyle);
            $xlsx->setCellNumber($sheet, $r, 11, (float) $item['avg_cost'], $currStyle);
            $xlsx->setCellNumber($sheet, $r, 12, (float) $item['estimated_cost'], $currStyle);

            $sumUnits += (int) $item['suggested_units'];
            $sumCost += (float) $item['estimated_cost'];
            $r++;
        }

        for ($col = 1; $col <= $lastCol; $col++) {
            $xlsx->setCellString($sheet, $r, $col, '', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        }
        $xlsx->setCellString($sheet, $r, 1, 'TOTAL (' . $rows->count() . ' productos a pedir)', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sheet, $r, 9, $sumUnits, XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        $xlsx->setCellNumber($sheet, $r, 12, round($sumCost, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
    }
}
