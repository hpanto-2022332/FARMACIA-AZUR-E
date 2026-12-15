<?php

namespace App\Http\Controllers;

use App\Models\InventoryBackup;
use App\Services\InventoryBackupService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventoryBackupController extends Controller
{
    public function __construct(
        protected InventoryBackupService $backupService,
    ) {}

    /**
     * Descarga el archivo JSON de respaldo de inventario.
     */
    public function download(Request $request, InventoryBackup $backup): BinaryFileResponse
    {
        $user = $request->user();

        if (! $user || ! $user->canImportInventoryExcel()) {
            abort(403, 'No tienes permiso para descargar respaldos de inventario.');
        }

        if (! $user->hasGlobalBranchAccess() && (int) $backup->branch_id !== (int) $user->branch_id) {
            abort(403, 'No puedes descargar respaldos de otra sucursal.');
        }

        $path = $this->backupService->absoluteFilePath($backup);
        if (! is_file($path)) {
            abort(404, 'El archivo de respaldo no se encontró en el almacenamiento.');
        }

        $fileName = basename($backup->file_path);

        return response()->download($path, $fileName, [
            'Content-Type' => 'application/json',
        ]);
    }
}
