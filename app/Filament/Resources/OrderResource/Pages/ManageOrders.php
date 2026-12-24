<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Branch;
use App\Models\Order;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageOrders extends ManageRecords
{
    protected static string $resource = OrderResource::class;

    /**
     * Separa el historial de ventas por sede en pestañas independientes.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [];

        foreach (Branch::query()->where('is_active', true)->orderBy('id')->get() as $branch) {
            $shortName = str_replace('Sucursal ', '', $branch->name);
            $tabs['branch_' . $branch->id] = Tab::make($shortName)
                ->badge(fn (): int => Order::query()->where('branch_id', $branch->id)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('branch_id', $branch->id));
        }

        $tabs['todas'] = Tab::make('Todas las sedes')
            ->badge(fn (): int => Order::query()->count());

        return $tabs;
    }
}
