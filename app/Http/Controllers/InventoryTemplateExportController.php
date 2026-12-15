<?php

namespace App\Http\Controllers;

use App\Services\InventoryExcelImportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventoryTemplateExportController extends Controller
{
    public function __construct(
        protected InventoryExcelImportService $importService,
    ) {}

    /**
     * Descarga la plantilla Excel parametrizable con logotipo AZUR-E S.A.
     */
    public function downloadTemplate(Request $request): BinaryFileResponse
    {
        $user = $request->user();

        if (! $user || ! $user->canImportInventoryExcel()) {
            abort(403, 'No tienes permiso para descargar plantillas de importación.');
        }

        $filePath = $this->importService->buildTemplateWorkbook();

        return response()->download($filePath, 'Plantilla_Inventario_AZUR-E.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
