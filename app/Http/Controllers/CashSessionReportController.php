<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Services\AccountingExcelExportService;
use App\Services\CashSessionService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CashSessionReportController extends Controller
{
    public function __construct(
        protected CashSessionService $cashSessionService,
        protected AccountingExcelExportService $excelExportService,
    ) {}

    /**
     * Muestra el comprobante Corte Z imprimible (80 mm) de un turno de caja.
     */
    public function show(Request $request, CashSession $cashSession): View
    {
        $this->authorizeSessionAccess($request, $cashSession);

        $cashSession->load(['branch', 'user', 'movements.user']);

        return view('pos.corte-z', [
            'cashSession' => $cashSession,
            'summary' => $this->cashSessionService->buildSessionSummary($cashSession),
        ]);
    }

    /**
     * Descarga en formato Excel (.xlsx con logotipo) el Corte Z de un turno de caja.
     */
    public function exportExcel(Request $request, CashSession $cashSession): BinaryFileResponse
    {
        $this->authorizeSessionAccess($request, $cashSession);

        $user = $request->user();
        $filePath = $this->excelExportService->buildCashSessionCorteZWorkbook($cashSession, $user);
        $dateSuffix = ($cashSession->closed_at ?? $cashSession->opened_at ?? now())->format('Y-m-d');
        $fileName = "CorteZ_Turno_{$cashSession->id}_{$dateSuffix}.xlsx";

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    protected function authorizeSessionAccess(Request $request, CashSession $cashSession): void
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Debe iniciar sesión para consultar cortes de caja.');
        }

        if ($user->hasGlobalBranchAccess()) {
            return;
        }

        $isBranchManager = $user->hasRole('encargado_sucursal')
            && (int) $user->branch_id === (int) $cashSession->branch_id;
        $isOwner = (int) $user->id === (int) $cashSession->user_id
            && (int) $user->branch_id === (int) $cashSession->branch_id;

        if (! $isBranchManager && ! $isOwner) {
            abort(403, 'No tienes permiso para ver o exportar turnos de otra sucursal o usuario.');
        }
    }
}
