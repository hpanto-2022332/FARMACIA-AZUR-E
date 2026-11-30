<?php

namespace App\Filament\Resources\CashSessionResource\Pages;

use App\Filament\Resources\CashSessionResource;
use App\Services\SaleService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCashSessions extends ManageRecords
{
    protected static string $resource = CashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Abrir turno de caja')
                ->using(fn (array $data) => app(SaleService::class)->openCashSession(
                    branchId: (int) $data['branch_id'],
                    userId: (int) auth()->id(),
                    openingAmount: (float) $data['opening_amount'],
                    notes: $data['notes'] ?? null,
                )),
        ];
    }
}

