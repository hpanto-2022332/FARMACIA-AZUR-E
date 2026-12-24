<?php

namespace App\Filament\Resources\InventoryBatchResource\Pages;

use App\Filament\Actions\ExportInventoryExcelAction;
use App\Filament\Resources\InventoryBatchResource;
use App\Services\InventoryService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInventoryBatches extends ManageRecords
{
    protected static string $resource = InventoryBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportInventoryExcelAction::make(),
            CreateAction::make()
                ->label('Ingresar existencias (nuevo lote)')
                ->using(fn (array $data) => app(InventoryService::class)->registerBatchEntry(
                    $data,
                    (int) auth()->id()
                )),
        ];
    }
}

