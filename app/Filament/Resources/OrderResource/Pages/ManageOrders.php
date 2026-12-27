<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Support\BranchContext;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ManageOrders extends ManageRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resumen_por_empleado')
                ->label('Resumen por empleado')
                ->icon(Heroicon::OutlinedUsers)
                ->color('info')
                ->modalWidth('4xl')
                ->modalHeading('Resumen de Ventas por Empleado / Cajero')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Cerrar')
                ->modalContent(function () {
                    $scopedBranchId = BranchContext::activeBranchId();

                    $stats = DB::table('orders')
                        ->whereNotNull('cashier_id')
                        ->when($scopedBranchId !== null, fn ($q) => $q->where('branch_id', $scopedBranchId))
                        ->groupBy('cashier_id')
                        ->selectRaw(
                            'cashier_id, '
                            . "SUM(CASE WHEN order_status = 'completado' THEN 1 ELSE 0 END) as completed_count, "
                            . "SUM(CASE WHEN order_status = 'anulado' THEN 1 ELSE 0 END) as voided_count, "
                            . "SUM(CASE WHEN order_status = 'completado' THEN total ELSE 0 END) as total_sales, "
                            . 'MAX(created_at) as last_sale_at'
                        )
                        ->get()
                        ->keyBy('cashier_id');

                    $rows = User::query()
                        ->with('branch')
                        ->when($scopedBranchId !== null, fn (Builder $q) => $q->where('branch_id', $scopedBranchId))
                        ->orderBy('name')
                        ->get()
                        ->map(function (User $u) use ($stats): array {
                            $st = $stats->get($u->id);

                            return [
                                'name' => $u->name,
                                'username' => (string) $u->username,
                                'branch_name' => $u->branch?->name ?? 'Global / Todas',
                                'completed_count' => (int) ($st->completed_count ?? 0),
                                'voided_count' => (int) ($st->voided_count ?? 0),
                                'total_sales' => (float) ($st->total_sales ?? 0.0),
                                'last_sale_at' => ! empty($st?->last_sale_at)
                                    ? Carbon::parse($st->last_sale_at)->format('d/m/Y H:i')
                                    : null,
                            ];
                        })
                        ->sortByDesc('total_sales')
                        ->values();

                    return view('filament.orders.employees-summary-modal', [
                        'rows' => $rows,
                    ]);
                }),
        ];
    }

    /**
     * Separa el historial de ventas por sede en pestañas independientes.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        if (BranchContext::activeBranchId() !== null) {
            return [];
        }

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
