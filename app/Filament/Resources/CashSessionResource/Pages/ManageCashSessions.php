<?php

namespace App\Filament\Resources\CashSessionResource\Pages;

use App\Filament\Resources\CashSessionResource;
use App\Models\Branch;
use App\Models\CashSession;
use App\Services\CashSessionService;
use App\Support\BranchContext;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageCashSessions extends ManageRecords
{
    protected static string $resource = CashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Abrir turno de caja')
                ->using(function (array $data) {
                    $user = auth()->user();
                    $branchId = ($user && $user->hasGlobalBranchAccess())
                        ? (int) ($data['branch_id'] ?? 0)
                        : (int) ($user?->branch_id ?? 0);

                    return app(CashSessionService::class)->openSession(
                        branchId: $branchId,
                        userId: (int) auth()->id(),
                        openingAmount: (float) $data['opening_amount'],
                        notes: $data['notes'] ?? null,
                    );
                }),
        ];
    }

    /**
     * Pestañas por sede para usuarios globales.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        if (! (auth()->user()?->hasGlobalBranchAccess() ?? false) || BranchContext::activeBranchId() !== null) {
            return [];
        }

        $tabs = [];
        foreach (Branch::query()->where('is_active', true)->orderBy('id')->get() as $branch) {
            $shortName = str_replace('Sucursal ', '', $branch->name);
            $tabs['branch_' . $branch->id] = Tab::make($shortName)
                ->badge(fn (): int => CashSession::query()->where('branch_id', $branch->id)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('branch_id', $branch->id));
        }

        $tabs['todas'] = Tab::make('Todas las sedes')
            ->badge(fn (): int => CashSession::query()->count());

        return $tabs;
    }
}
