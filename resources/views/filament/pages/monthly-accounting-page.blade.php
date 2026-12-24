<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem; font-variant-numeric: tabular-nums;">
        {{-- Selector único de año y mes --}}
        <x-filament::section>
            <x-slot name="heading">
                Período Contable (cortes y ventas separados por sede)
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; gap: 0.9rem; align-items: flex-end;">
                <div>
                    <label style="display: block; font-size: 0.78rem; font-weight: 600; margin-bottom: 0.3rem;">Año</label>
                    <select
                        wire:model.live="year"
                        style="border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.75rem; font-size: 0.875rem; background: transparent;"
                    >
                        @foreach ($this->availableYears as $y)
                            <option value="{{ $y }}">{{ $y }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label style="display: block; font-size: 0.78rem; font-weight: 600; margin-bottom: 0.3rem;">Mes</label>
                    <select
                        wire:model.live="month"
                        style="border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.75rem; font-size: 0.875rem; background: transparent;"
                    >
                        @foreach ($this->monthOptions as $num => $name)
                            <option value="{{ $num }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-filament::section>

        {{-- Un bloque totalmente independiente por cada sede --}}
        @foreach ($this->summariesByBranch as $block)
            @php
                $branch = $block['branch'];
                $summary = $block['summary'];
                $sales = $block['sales'];
                $topProducts = $block['top_products'] ?? collect();
                $existingClosing = $summary['existing_closing'];
                $exportUrl = route('accounting.monthly.excel', [
                    'year' => $this->year,
                    'month' => $this->month,
                    'branch_id' => $branch->id,
                ]);
            @endphp

            <x-filament::section>
                <x-slot name="heading">
                    Corte Mensual — {{ $branch->name }} ({{ $branch->code }}) · {{ $summary['month_name'] }} {{ $this->year }}
                </x-slot>

                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; justify-content: space-between;">
                        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                            @if ($existingClosing)
                                <x-filament::badge color="success" size="lg">
                                    Sede cerrada el {{ $existingClosing->closed_at?->format('d/m/Y H:i') }}
                                </x-filament::badge>
                            @else
                                <x-filament::badge color="warning" size="lg">
                                    Período preliminar (abierto)
                                </x-filament::badge>
                            @endif
                            <x-filament::badge color="info">
                                {{ $summary['orders_count'] }} venta(s) completada(s)
                            </x-filament::badge>
                        </div>

                        <a
                            href="{{ $exportUrl }}"
                            target="_blank"
                            style="display: inline-flex; align-items: center; gap: 0.45rem; background: #10B981; color: #FFFFFF; padding: 0.5rem 0.95rem; border-radius: 0.5rem; font-size: 0.84rem; font-weight: 600; text-decoration: none;"
                        >
                            Descargar Excel {{ str_replace('Sucursal ', '', $branch->name) }} (.xlsx)
                        </a>
                    </div>

                    {{-- KPIs exclusivos de esta sede --}}
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 0.75rem;">
                        <div style="padding: 0.75rem; border-radius: 0.65rem; border: 1px solid rgba(56, 109, 195, 0.25); background: rgba(56, 109, 195, 0.05);">
                            <div style="font-size: 0.74rem; opacity: 0.8; font-weight: 600;">Ventas Netas</div>
                            <div style="font-size: 1.35rem; font-weight: 700; color: #386DC3;">Q{{ number_format((float) $summary['net_sales'], 2) }}</div>
                            <div style="font-size: 0.72rem; opacity: 0.75;">
                                Descuentos: Q{{ number_format((float) ($summary['discounts_total'] ?? 0), 2) }} ·
                                Anuladas: Q{{ number_format((float) $summary['voided_sales'], 2) }}
                            </div>
                        </div>

                        <div style="padding: 0.75rem; border-radius: 0.65rem; border: 1px solid rgba(148, 163, 184, 0.3);">
                            <div style="font-size: 0.74rem; opacity: 0.8; font-weight: 600;">Métodos de Pago</div>
                            <div style="font-size: 0.8rem; margin-top: 0.25rem; display: flex; flex-direction: column; gap: 0.15rem;">
                                <div style="display: flex; justify-content: space-between;"><span>Efectivo:</span><strong>Q{{ number_format((float) $summary['cash_sales'], 2) }}</strong></div>
                                <div style="display: flex; justify-content: space-between;"><span>Tarjeta:</span><strong>Q{{ number_format((float) $summary['card_sales'], 2) }}</strong></div>
                                <div style="display: flex; justify-content: space-between;"><span>Transf.:</span><strong>Q{{ number_format((float) $summary['transfer_sales'], 2) }}</strong></div>
                            </div>
                        </div>

                        <div style="padding: 0.75rem; border-radius: 0.65rem; border: 1px solid rgba(148, 163, 184, 0.3);">
                            <div style="font-size: 0.74rem; opacity: 0.8; font-weight: 600;">Arqueos de Caja</div>
                            <div style="font-size: 1.25rem; font-weight: 700; color: {{ $summary['cash_difference_total'] < 0 ? '#EF4444' : '#10B981' }};">
                                {{ $summary['cash_difference_total'] >= 0 ? '+' : '' }}Q{{ number_format((float) $summary['cash_difference_total'], 2) }}
                            </div>
                            <div style="font-size: 0.72rem; opacity: 0.75;">
                                Cerrados: {{ $summary['cash_sessions_count'] }} · Abiertos: {{ $summary['open_sessions_count'] }}
                            </div>
                        </div>
                    </div>

                    {{-- Top 5 más vendidos del mes en esta sede --}}
                    <div style="border-radius: 0.65rem; border: 1px solid rgba(56, 109, 195, 0.25); padding: 0.75rem;">
                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.45rem;">
                            <div style="font-size: 0.82rem; font-weight: 700;">
                                Top 5 más vendidos del mes en {{ $branch->name }}
                            </div>
                            <a href="{{ url('/admin/sales-analytics-page') }}" style="font-size: 0.76rem; font-weight: 600; color: #386DC3; text-decoration: none;">
                                Ver gráficas completas →
                            </a>
                        </div>

                        @if ($topProducts->isEmpty())
                            <div style="font-size: 0.8rem; opacity: 0.72;">
                                Sin ventas completadas en esta sede durante {{ $summary['month_name'] }} {{ $this->year }}.
                            </div>
                        @else
                            <div style="overflow-x: auto;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 0.79rem;">
                                    <thead>
                                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                            <th style="padding: 0.35rem;">#</th>
                                            <th style="padding: 0.35rem;">Medicamento</th>
                                            <th style="padding: 0.35rem;">Casa</th>
                                            <th style="padding: 0.35rem; text-align: right;">Unidades</th>
                                            <th style="padding: 0.35rem; text-align: right;">Total (Q)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($topProducts as $idx => $tp)
                                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.16);">
                                                <td style="padding: 0.35rem; font-weight: 700;">{{ $idx + 1 }}</td>
                                                <td style="padding: 0.35rem; font-weight: 600;">{{ $tp['name'] }}</td>
                                                <td style="padding: 0.35rem;">{{ $tp['laboratory_name'] }}</td>
                                                <td style="padding: 0.35rem; text-align: right;">{{ number_format((int) $tp['units_sold']) }}</td>
                                                <td style="padding: 0.35rem; text-align: right; font-weight: 600;">Q{{ number_format((float) $tp['revenue'], 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    {{-- Tabla de ventas de esta sede --}}
                    <div>
                        <div style="font-size: 0.84rem; font-weight: 700; margin-bottom: 0.4rem;">
                            Ventas registradas en {{ $branch->name }} ({{ $sales->count() }})
                        </div>

                        @if ($sales->isEmpty())
                            <div style="font-size: 0.82rem; opacity: 0.72;">
                                Sin ventas registradas en {{ $branch->name }} durante {{ $summary['month_name'] }} {{ $this->year }}.
                            </div>
                        @else
                            <div style="overflow-x: auto; max-height: 320px; overflow-y: auto;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                                    <thead>
                                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.4); text-align: left;">
                                            <th style="padding: 0.4rem;">Fecha / Hora</th>
                                            <th style="padding: 0.4rem;">Empleado</th>
                                            <th style="padding: 0.4rem;">Comprobante</th>
                                            <th style="padding: 0.4rem;">Productos</th>
                                            <th style="padding: 0.4rem; text-align: right;">Desc.</th>
                                            <th style="padding: 0.4rem; text-align: right;">Total</th>
                                            <th style="padding: 0.4rem;">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($sales as $sale)
                                            @php
                                                $grouped = [];
                                                foreach ($sale->items as $it) {
                                                    $k = ($it->product?->name ?? 'Producto') . ' (' . ($it->presentation?->name ?? 'u.') . ')';
                                                    $grouped[$k] = ($grouped[$k] ?? 0) + (int) $it->quantity;
                                                }
                                            @endphp
                                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.2);">
                                                <td style="padding: 0.38rem 0.4rem; white-space: nowrap;">{{ $sale->created_at?->format('d/m/Y H:i') }}</td>
                                                <td style="padding: 0.38rem 0.4rem;">{{ $sale->cashier?->name ?? '-' }}</td>
                                                <td style="padding: 0.38rem 0.4rem; white-space: nowrap; font-weight: 600;">{{ $sale->order_number }}</td>
                                                <td style="padding: 0.38rem 0.4rem;">
                                                    {{ collect($grouped)->map(fn ($q, $l) => "{$q}× {$l}")->implode(', ') }}
                                                </td>
                                                <td style="padding: 0.38rem 0.4rem; text-align: right; white-space: nowrap;">
                                                    {{ (float) ($sale->discount_amount ?? 0) > 0 ? '-Q' . number_format((float) $sale->discount_amount, 2) : '-' }}
                                                </td>
                                                <td style="padding: 0.38rem 0.4rem; text-align: right; font-weight: 600; white-space: nowrap;">Q{{ number_format((float) $sale->total, 2) }}</td>
                                                <td style="padding: 0.38rem 0.4rem;">{{ ucfirst($sale->order_status) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    {{-- Cierre formal individual de esta sede --}}
                    @if ($existingClosing)
                        <div style="font-size: 0.82rem; opacity: 0.85;">
                            Cerrado por <strong>{{ $existingClosing->closedBy?->name ?? 'Usuario' }}</strong>
                            el {{ $existingClosing->closed_at?->format('d/m/Y H:i') }}.
                            @if ($existingClosing->notes)
                                Notas: {{ $existingClosing->notes }}
                            @endif
                        </div>
                    @else
                        @if ($summary['open_sessions_count'] > 0)
                            <div style="padding: 0.55rem 0.8rem; border-radius: 0.5rem; border: 1px solid #F59E0B; background: rgba(245, 158, 11, 0.1); font-size: 0.8rem;">
                                Hay <strong>{{ $summary['open_sessions_count'] }}</strong> turno(s) de caja abierto(s) en {{ $branch->name }}. Ciérralos primero para poder cerrar el mes de esta sede.
                            </div>
                        @endif
                        <div style="display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center;">
                            <input
                                type="text"
                                wire:model="closingNotesByBranch.{{ $branch->id }}"
                                placeholder="Observaciones del cierre para {{ $branch->name }} (opcional)"
                                style="flex: 1; min-width: 240px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.7rem; font-size: 0.84rem; background: transparent;"
                            />
                            <x-filament::button
                                wire:click="closeBranchMonth({{ $branch->id }})"
                                wire:confirm="¿Confirmas cerrar el mes de {{ $summary['month_name'] }} {{ $this->year }} para {{ $branch->name }}?"
                                color="primary"
                                size="sm"
                                :disabled="$summary['open_sessions_count'] > 0"
                            >
                                Cerrar mes de {{ str_replace('Sucursal ', '', $branch->name) }}
                            </x-filament::button>
                        </div>
                    @endif
                </div>
            </x-filament::section>
        @endforeach

        {{-- Resumen consolidado opcional (solo lectura) --}}
        @if ($this->consolidatedSummary)
            @php
                $cons = $this->consolidatedSummary;
                $consUrl = route('accounting.monthly.excel', ['year' => $this->year, 'month' => $this->month]);
            @endphp
            <details style="border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 0.75rem; padding: 0.85rem 1rem;">
                <summary style="cursor: pointer; font-weight: 700; font-size: 0.9rem;">
                    Ver resumen consolidado (ambas sedes — solo lectura)
                </summary>
                <div style="margin-top: 0.75rem; display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; font-size: 0.85rem;">
                    <div>
                        Ventas netas globales: <strong>Q{{ number_format((float) $cons['net_sales'], 2) }}</strong> ·
                        Descuentos: <strong>Q{{ number_format((float) ($cons['discounts_total'] ?? 0), 2) }}</strong> ·
                        Efectivo: <strong>Q{{ number_format((float) $cons['cash_sales'], 2) }}</strong> ·
                        Tarjeta: <strong>Q{{ number_format((float) $cons['card_sales'], 2) }}</strong> ·
                        Transf.: <strong>Q{{ number_format((float) $cons['transfer_sales'], 2) }}</strong>
                    </div>
                    <a href="{{ $consUrl }}" target="_blank" style="color: #386DC3; font-weight: 600; text-decoration: none;">
                        Descargar Excel consolidado (.xlsx)
                    </a>
                </div>
            </details>
        @endif

        {{-- Historial de cierres --}}
        <x-filament::section>
            <x-slot name="heading">
                Historial de Cierres Mensuales Registrados
            </x-slot>

            @if ($this->closingHistory->isEmpty())
                <div style="font-size: 0.85rem; opacity: 0.75;">
                    Aún no se ha ejecutado ningún cierre mensual oficial.
                </div>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.83rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #CBD5E1; text-align: left;">
                                <th style="padding: 0.45rem;">Período</th>
                                <th style="padding: 0.45rem;">Sede</th>
                                <th style="padding: 0.45rem; text-align: right;">Ventas Netas</th>
                                <th style="padding: 0.45rem; text-align: right;">Dif. Arqueos</th>
                                <th style="padding: 0.45rem;">Cerrado por</th>
                                <th style="padding: 0.45rem; text-align: right;">Excel</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->closingHistory as $closing)
                                @php
                                    $rowExcelUrl = route('accounting.monthly.excel', array_filter([
                                        'year' => $closing->year,
                                        'month' => $closing->month,
                                        'branch_id' => $closing->branch_id,
                                    ], fn ($v) => $v !== null));
                                    $mName = $this->monthOptions[$closing->month] ?? $closing->month;
                                @endphp
                                <tr style="border-bottom: 1px solid rgba(203, 213, 225, 0.45);">
                                    <td style="padding: 0.45rem; font-weight: 600;">{{ $mName }} {{ $closing->year }}</td>
                                    <td style="padding: 0.45rem;">{{ $closing->branch?->name ?? 'Consolidado Global' }}</td>
                                    <td style="padding: 0.45rem; text-align: right;">Q{{ number_format((float) $closing->net_sales, 2) }}</td>
                                    <td style="padding: 0.45rem; text-align: right; color: {{ (float) $closing->cash_difference_total < 0 ? '#EF4444' : '#10B981' }}; font-weight: 600;">
                                        Q{{ number_format((float) $closing->cash_difference_total, 2) }}
                                    </td>
                                    <td style="padding: 0.45rem;">
                                        {{ $closing->closedBy?->name ?? '-' }}
                                        <span style="opacity: 0.7; font-size: 0.75rem;">({{ $closing->closed_at?->format('d/m/Y H:i') }})</span>
                                    </td>
                                    <td style="padding: 0.45rem; text-align: right;">
                                        <a href="{{ $rowExcelUrl }}" target="_blank" style="color: #386DC3; font-weight: 600; text-decoration: none;">
                                            Descargar .xlsx
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
