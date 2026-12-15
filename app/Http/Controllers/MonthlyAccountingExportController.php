<?php

namespace App\Http\Controllers;

use App\Services\AccountingExcelExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MonthlyAccountingExportController extends Controller
{
    public function __construct(
        protected AccountingExcelExportService $excelExportService,
    ) {}

    /**
     * Descarga el libro Excel contable mensual (3 hojas con logotipo AZUR-E S.A.).
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        $user = $request->user();

        if (! $user || ! $user->canViewAccounting()) {
            abort(403, 'No tienes permiso para descargar reportes contables mensuales.');
        }

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $branchId = $user->isSuperAdmin()
            ? (isset($validated['branch_id']) && $validated['branch_id'] !== '' ? (int) $validated['branch_id'] : null)
            : $user->branch_id;

        $filePath = $this->excelExportService->buildMonthlyAccountingWorkbook($year, $month, $branchId, $user);

        $paddedMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $scope = $branchId ? "Sucursal_{$branchId}" : 'Consolidado';
        $fileName = "Cierre_Mensual_AZUR-E_{$year}_{$paddedMonth}_{$scope}.xlsx";

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
