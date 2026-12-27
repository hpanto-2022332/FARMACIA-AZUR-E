<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Actions\ExportInventoryExcelAction;
use App\Filament\Resources\ProductResource;
use App\Models\BranchProduct;
use App\Models\Product;
use App\Services\InventoryService;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Throwable;

class ManageProducts extends ManageRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportInventoryExcelAction::make(),
            CreateAction::make()
                ->label('Nuevo medicamento')
                ->after(function (Product $record, array $data): void {
                    $user = auth()->user();
                    if ($user && ! $user->hasGlobalBranchAccess() && ! $user->branch_id) {
                        Notification::make()
                            ->title('Tu usuario no tiene sucursal asignada')
                            ->body('Solicita al Super Administrador que te asigne una sucursal antes de ingresar existencias.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $branchId = ($user && ! $user->hasGlobalBranchAccess())
                        ? (int) $user->branch_id
                        : (int) ($data['initial_branch_id'] ?? 0);

                    if ($branchId > 0) {
                        BranchProduct::updateOrCreate(
                            ['branch_id' => $branchId, 'product_id' => $record->id],
                            [
                                'is_available' => true,
                                'shelf_location' => $record->shelf_location,
                            ]
                        );
                    }

                    $boxes = max(0, (int) ($data['initial_boxes'] ?? 0));
                    $blisters = max(0, (int) ($data['initial_blisters'] ?? 0));
                    $units = max(0, (int) ($data['initial_units'] ?? 0));

                    if ($branchId > 0 && ($boxes > 0 || $blisters > 0 || $units > 0)) {
                        try {
                            app(InventoryService::class)->registerStockByPacks([
                                'product_id' => $record->id,
                                'branch_id' => $branchId,
                                'boxes' => $boxes,
                                'blisters' => $blisters,
                                'units' => $units,
                                'batch_number' => trim((string) ($data['initial_batch_number'] ?? '')) ?: ('INI-' . now()->format('Ymd')),
                                'expiration_date' => $data['initial_expiration_date'] ?? now()->addYear()->toDateString(),
                                'cost_price' => (float) ($data['initial_cost_price'] ?? 0),
                                'notes' => 'Stock inicial al crear medicamento',
                            ], (int) auth()->id());
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Producto creado, pero revisa las existencias iniciales')
                                ->body($exception->getMessage())
                                ->warning()
                                ->send();
                        }
                    }
                }),
        ];
    }
}
