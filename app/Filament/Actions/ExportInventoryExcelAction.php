<?php

namespace App\Filament\Actions;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Laboratory;
use App\Support\BranchContext;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ExportInventoryExcelAction
{
    public static function make(string $name = 'export_inventory_excel'): Action
    {
        return Action::make($name)
            ->label('Descargar Excel')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('success')
            ->modalHeading('Exportar Inventario a Excel (.xlsx)')
            ->modalDescription('Elige qué registros quieres descargar. El archivo incluye el logotipo de Farmacia AZUR-E S.A. y todos los parámetros configurados.')
            ->modalSubmitActionLabel('Generar y descargar Excel')
            ->modalCancelActionLabel('Cancelar')
            ->modalWidth('lg')
            ->visible(fn (): bool => auth()->user()?->canManageInventory() ?? false)
            ->schema(function (): array {
                $user = auth()->user();
                $isGlobal = $user?->hasGlobalBranchAccess() ?? false;
                $canViewSales = $user?->canViewInternalSales() ?? false;

                $scopeOptions = [
                    'todo' => 'Todo el inventario (catálogo completo + existencias + todos los parámetros)',
                    'en_existencia' => 'Solo lo que queda en existencia (stock disponible > 0)',
                    'stock_bajo' => 'Solo productos con stock bajo / en alerta',
                    'agotados' => 'Solo productos agotados (0 existencias)',
                    'por_vencer' => 'Solo lotes próximos a vencer o vencidos',
                    'registro_bodega' => 'Registro completo de bodega (Inventario + Lotes + Kardex)',
                ];

                if ($canViewSales) {
                    $scopeOptions['vendido'] = 'Solo lo vendido (resumen por producto + detalle de ventas)';
                    $scopeOptions['reorden'] = 'Sugerencia automática de compra (Qué pedir según ventas)';
                    $scopeOptions['registro_total'] = 'Registro TOTAL (Inventario + Lotes + Lo vendido + Kardex)';
                }

                return [
                    Select::make('scope')
                        ->label('¿Qué deseas descargar?')
                        ->options($scopeOptions)
                        ->default('todo')
                        ->required()
                        ->native(false)
                        ->live(),

                    Select::make('branch_id')
                        ->label('Sucursal')
                        ->options(fn (): array => Branch::query()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->placeholder('Todas las sucursales (Consolidado)')
                        ->default(BranchContext::activeBranchId())
                        ->disabled(! $isGlobal)
                        ->dehydrated($isGlobal)
                        ->native(false),

                    Select::make('laboratory_id')
                        ->label('Casa Farmacéutica (opcional)')
                        ->options(fn (): array => Laboratory::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->placeholder('Todas las casas farmacéuticas')
                        ->searchable()
                        ->native(false),

                    Select::make('category_id')
                        ->label('Categoría (opcional)')
                        ->options(fn (): array => Category::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->placeholder('Todas las categorías')
                        ->searchable()
                        ->native(false),

                    DatePicker::make('date_from')
                        ->label('Desde fecha (opcional)')
                        ->helperText('Déjalo vacío si quieres incluir todo el historial.')
                        ->visible(fn (Get $get): bool => in_array($get('scope'), ['vendido', 'registro_bodega', 'registro_total'], true)),

                    DatePicker::make('date_to')
                        ->label('Hasta fecha (opcional)')
                        ->visible(fn (Get $get): bool => in_array($get('scope'), ['vendido', 'registro_bodega', 'registro_total'], true)),

                    Toggle::make('include_batches')
                        ->label('Incluir hoja detallada de Lotes y Vencimientos')
                        ->default(true)
                        ->visible(fn (Get $get): bool => in_array($get('scope'), ['todo', 'en_existencia', 'stock_bajo', 'agotados'], true)),
                ];
            })
            ->action(function (array $data, $livewire): void {
                $params = array_filter([
                    'scope' => $data['scope'] ?? 'todo',
                    'branch_id' => $data['branch_id'] ?? null,
                    'laboratory_id' => $data['laboratory_id'] ?? null,
                    'category_id' => $data['category_id'] ?? null,
                    'date_from' => $data['date_from'] ?? null,
                    'date_to' => $data['date_to'] ?? null,
                ], fn ($v): bool => $v !== null && $v !== '');

                $params['include_batches'] = ! empty($data['include_batches']) ? '1' : '0';

                $livewire->redirect(route('inventory.export.excel', $params), navigate: false);
            });
    }
}
