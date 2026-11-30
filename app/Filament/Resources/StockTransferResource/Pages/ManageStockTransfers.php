<?php

namespace App\Filament\Resources\StockTransferResource\Pages;

use App\Filament\Resources\StockTransferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStockTransfers extends ManageRecords
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Solicitar traslado')
                ->mutateDataUsing(function (array $data): array {
                    $data['requested_by'] = auth()->id();
                    $data['status'] = 'pendiente';

                    return $data;
                }),
        ];
    }
}

