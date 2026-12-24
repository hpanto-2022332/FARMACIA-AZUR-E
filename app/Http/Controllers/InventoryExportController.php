<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\InventoryExcelExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventoryExportController extends Controller
{
    public function __construct(
        protected InventoryExcelExportService $exportService,
    ) {}

    /**
     * Descarga el libro Excel (.xlsx) del inventario con todos los parámetros y filtros elegidos.
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        $user = $request->user();

        if (! $user || ! $user->canManageInventory()) {
            abort(403, 'No tienes permiso para exportar el inventario.');
        }

        $validated = $request->validate([
            'scope' => ['nullable', 'string', Rule::in(InventoryExcelExportService::VALID_SCOPES)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'laboratory_id' => ['nullable', 'integer', 'exists:laboratories,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'include_batches' => ['nullable', 'boolean'],
        ]);

        $scope = (string) ($validated['scope'] ?? 'todo');

        if (in_array($scope, ['vendido', 'reorden', 'registro_total'], true) && ! $user->canViewInternalSales()) {
            abort(403, 'Solo el Super Administrador puede exportar reportes de ventas o sugerencias de compra.');
        }

        $branchId = $user->hasGlobalBranchAccess()
            ? (isset($validated['branch_id']) && $validated['branch_id'] !== '' ? (int) $validated['branch_id'] : null)
            : (int) $user->branch_id;

        $filePath = $this->exportService->buildWorkbook([
            'scope' => $scope,
            'branch_id' => $branchId,
            'laboratory_id' => isset($validated['laboratory_id']) ? (int) $validated['laboratory_id'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
            'include_batches' => $request->boolean('include_batches', true),
        ], $user);

        $scopeSlug = InventoryExcelExportService::SCOPE_FILE_SLUGS[$scope] ?? 'Todo';
        $branchSlug = $branchId
            ? Str::slug((string) (Branch::query()->whereKey($branchId)->value('code') ?: "Suc{$branchId}"), '_')
            : 'Consolidado';
        $dateStamp = now()->format('Y-m-d');
        $fileName = "Inventario_AZUR-E_{$scopeSlug}_{$branchSlug}_{$dateStamp}.xlsx";

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
