<?php

use App\Http\Controllers\BranchContextController;
use App\Http\Controllers\CashSessionReportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryBackupController;
use App\Http\Controllers\InventoryExportController;
use App\Http\Controllers\InventoryTemplateExportController;
use App\Http\Controllers\MonthlyAccountingExportController;
use App\Http\Controllers\PosReceiptController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::post('/admin/branch-context', [BranchContextController::class, 'switch'])
        ->name('admin.branch-context.switch');

    Route::get('/admin/pos/orders/{order}/receipt', [PosReceiptController::class, 'show'])
        ->name('pos.orders.receipt');

    Route::get('/admin/pos/cash-sessions/{cashSession}/corte-z', [CashSessionReportController::class, 'show'])
        ->name('pos.cash-sessions.corte-z');

    Route::get('/admin/pos/cash-sessions/{cashSession}/excel', [CashSessionReportController::class, 'exportExcel'])
        ->name('pos.cash-sessions.excel');

    Route::get('/admin/accounting/monthly-export', [MonthlyAccountingExportController::class, 'exportExcel'])
        ->name('accounting.monthly.excel');

    Route::get('/admin/inventory/import-template', [InventoryTemplateExportController::class, 'downloadTemplate'])
        ->name('inventory.import.template');

    Route::get('/admin/inventory/backups/{backup}/download', [InventoryBackupController::class, 'download'])
        ->name('inventory.backups.download');

    Route::get('/admin/inventory/export-excel', [InventoryExportController::class, 'exportExcel'])
        ->name('inventory.export.excel');
});
