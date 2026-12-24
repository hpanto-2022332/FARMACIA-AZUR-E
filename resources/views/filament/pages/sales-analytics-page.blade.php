@php
    use Filament\Support\Facades\FilamentAsset;

    $period = $this->period;
    $overview = $this->overview;
    $distChart = $this->distributionChartData;
    $chartKey = $this->chartKey;
    $growthPositive = $overview['growth_pct'] >= 0;
    $chartScriptUrl = FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets');
@endphp

<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem; font-variant-numeric: tabular-nums;">
        {{-- Barra de filtros y período --}}
        <x-filament::section>
            <div style="display: flex; flex-wrap: wrap; gap: 0.9rem; align-items: center; justify-content: space-between;">
                <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                    <x-filament::button
                        size="sm"
                        :color="$periodType === 'semanal' ? 'primary' : 'gray'"
                        wire:click="setPeriod('semanal')"
                    >
                        Semanal
                    </x-filament::button>
                    <x-filament::button
                        size="sm"
                        :color="$periodType === 'mensual' ? 'primary' : 'gray'"
                        wire:click="setPeriod('mensual')"
                    >
                        Mensual
                    </x-filament::button>
                    <x-filament::button
                        size="sm"
                        :color="$periodType === 'ultimos_30' ? 'primary' : 'gray'"
                        wire:click="setPeriod('ultimos_30')"
                    >
                        Últimos 30 días
                    </x-filament::button>

                    <span style="width: 1px; height: 22px; background: rgba(148, 163, 184, 0.35); margin: 0 0.25rem;"></span>

                    <x-filament::button size="sm" color="gray" wire:click="shiftPeriod(-1)">
                        ← Anterior
                    </x-filament::button>
                    <input
                        type="date"
                        wire:model.live="referenceDate"
                        style="border-radius: 0.5rem; border: 1px solid rgba(148, 163, 184, 0.4); padding: 0.36rem 0.6rem; font-size: 0.82rem; background: transparent;"
                    />
                    <x-filament::button size="sm" color="gray" wire:click="shiftPeriod(1)">
                        Siguiente →
                    </x-filament::button>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center;">
                    <select
                        wire:model.live="branchFilter"
                        style="border-radius: 0.5rem; border: 1px solid rgba(148, 163, 184, 0.4); padding: 0.4rem 0.7rem; font-size: 0.82rem; background: transparent;"
                    >
                        <option value="all">Todas las sucursales</option>
                        @foreach ($this->branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>

                    <a
                        href="{{ $this->exportSalesUrl }}"
                        target="_blank"
                        style="display: inline-flex; align-items: center; gap: 0.4rem; background: #10B981; color: #FFFFFF; padding: 0.46rem 0.9rem; border-radius: 0.55rem; font-size: 0.82rem; font-weight: 600; text-decoration: none;"
                    >
                        Descargar Excel Lo Vendido (.xlsx)
                    </a>
                </div>
            </div>

            <div style="margin-top: 0.65rem; font-size: 0.8rem; opacity: 0.78;">
                Mostrando: <strong>{{ $period['label'] }}</strong> · Comparado contra: {{ $period['prev_label'] }}
            </div>
        </x-filament::section>

        {{-- 4 KPIs calculados --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <x-filament::section>
                <div style="font-size: 0.76rem; font-weight: 600; opacity: 0.78;">Ventas Netas del Período</div>
                <div style="font-size: 1.6rem; font-weight: 700; margin-top: 0.25rem; color: #386DC3;">
                    Q{{ number_format((float) $overview['total_sales'], 2) }}
                </div>
                <div style="margin-top: 0.35rem; font-size: 0.76rem;">
                    <x-filament::badge :color="$growthPositive ? 'success' : 'danger'">
                        {{ $growthPositive ? '+' : '' }}{{ $overview['growth_pct'] }}% vs período anterior
                    </x-filament::badge>
                </div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.76rem; font-weight: 600; opacity: 0.78;">Ticket Promedio</div>
                <div style="font-size: 1.6rem; font-weight: 700; margin-top: 0.25rem;">
                    Q{{ number_format((float) $overview['average_ticket'], 2) }}
                </div>
                <div style="margin-top: 0.35rem; font-size: 0.76rem; opacity: 0.78;">
                    {{ number_format((int) $overview['orders_count']) }} venta(s) completada(s)
                </div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.76rem; font-weight: 600; opacity: 0.78;">Unidades Vendidas</div>
                <div style="font-size: 1.6rem; font-weight: 700; margin-top: 0.25rem;">
                    {{ number_format((int) $overview['units_sold']) }}
                </div>
                <div style="margin-top: 0.35rem; font-size: 0.76rem; opacity: 0.78;">
                    Descuentos otorgados: Q{{ number_format((float) $overview['discounts_total'], 2) }}
                </div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.76rem; font-weight: 600; opacity: 0.78;">Ganancia Bruta Estimada</div>
                <div style="font-size: 1.6rem; font-weight: 700; margin-top: 0.25rem; color: #10B981;">
                    Q{{ number_format((float) $overview['estimated_profit'], 2) }}
                </div>
                <div style="margin-top: 0.35rem; font-size: 0.76rem; opacity: 0.78;">
                    Margen aprox.: <strong>{{ $overview['margin_pct'] }}%</strong>
                    @if ($overview['has_missing_costs'])
                        · <span style="color: #F59E0B;">(hay lotes sin costo registrado)</span>
                    @endif
                </div>
            </x-filament::section>
        </div>

        {{-- Gráfica 1: Evolución diaria --}}
        <x-filament::section>
            <x-slot name="heading">
                Evolución Diaria de Ventas (Q) — {{ $period['label'] }}
            </x-slot>

            <div
                wire:key="trend-{{ $chartKey }}"
                x-load
                x-load-src="{{ $chartScriptUrl }}"
                wire:ignore
                data-chart-type="line"
                x-data="chart({
                    cachedData: @js($this->trendChartData),
                    options: {
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true } },
                    },
                    type: 'line',
                })"
                style="height: 270px; position: relative;"
            >
                <canvas x-ref="canvas"></canvas>
                <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
            </div>
        </x-filament::section>

        {{-- Gráficas 2 y 3 lado a lado --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.25rem;">
            <x-filament::section>
                <x-slot name="heading">
                    Top 8 Más Vendidos por Ingresos (Q)
                </x-slot>

                @if ($this->topProducts->isEmpty())
                    <div style="font-size: 0.85rem; opacity: 0.72; padding: 2rem 0; text-align: center;">
                        Aún no hay ventas completadas en este período.
                    </div>
                @else
                    <div
                        wire:key="top-{{ $chartKey }}"
                        x-load
                        x-load-src="{{ $chartScriptUrl }}"
                        wire:ignore
                        data-chart-type="bar"
                        x-data="chart({
                            cachedData: @js($this->topProductsChartData),
                            options: {
                                indexAxis: 'y',
                                plugins: { legend: { display: false } },
                                scales: { x: { beginAtZero: true } },
                            },
                            type: 'bar',
                        })"
                        style="height: 290px; position: relative;"
                    >
                        <canvas x-ref="canvas"></canvas>
                        <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                        <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                        <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                        <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                        <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                        <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                        <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">
                    {{ $distChart['title'] }}
                </x-slot>

                <div
                    wire:key="dist-{{ $chartKey }}"
                    x-load
                    x-load-src="{{ $chartScriptUrl }}"
                    wire:ignore
                    data-chart-type="doughnut"
                    x-data="chart({
                        cachedData: @js($distChart['data']),
                        options: {
                            plugins: { legend: { position: 'bottom' } },
                        },
                        type: 'doughnut',
                    })"
                    style="height: 290px; position: relative;"
                >
                    <canvas x-ref="canvas"></canvas>
                    <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                    <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                    <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                    <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                    <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
                </div>
            </x-filament::section>
        </div>

        {{-- Tablas: Más vendidos vs Menos vendidos --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 1.25rem;">
            <x-filament::section>
                <x-slot name="heading">
                    Lo que MÁS se vende (Top 10)
                </x-slot>

                @if ($this->topProducts->isEmpty())
                    <div style="font-size: 0.84rem; opacity: 0.72;">Sin ventas completadas en este período.</div>
                @else
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                    <th style="padding: 0.42rem;">#</th>
                                    <th style="padding: 0.42rem;">Medicamento</th>
                                    <th style="padding: 0.42rem; text-align: right;">Unid.</th>
                                    <th style="padding: 0.42rem; text-align: right;">Ingresos</th>
                                    <th style="padding: 0.42rem; text-align: right;">Stock</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->topProducts as $idx => $row)
                                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                        <td style="padding: 0.42rem; font-weight: 700;">{{ $idx + 1 }}</td>
                                        <td style="padding: 0.42rem;">
                                            <div style="font-weight: 600;">{{ $row['name'] }}</div>
                                            <div style="font-size: 0.72rem; opacity: 0.72;">{{ $row['laboratory_name'] }} · {{ $row['sku'] }}</div>
                                        </td>
                                        <td style="padding: 0.42rem; text-align: right;">{{ number_format((int) $row['units_sold']) }}</td>
                                        <td style="padding: 0.42rem; text-align: right; font-weight: 600;">Q{{ number_format((float) $row['revenue'], 2) }}</td>
                                        <td style="padding: 0.42rem; text-align: right;">
                                            <x-filament::badge :color="$row['current_stock'] > 0 ? 'info' : 'danger'">
                                                {{ number_format((int) $row['current_stock']) }}
                                            </x-filament::badge>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">
                    Lo que MENOS se vende / Sin rotación (Con stock)
                </x-slot>

                @if ($this->leastSellingProducts->isEmpty())
                    <div style="font-size: 0.84rem; opacity: 0.72;">No hay productos con existencia en esta vista.</div>
                @else
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                    <th style="padding: 0.42rem;">Medicamento</th>
                                    <th style="padding: 0.42rem;">Estante</th>
                                    <th style="padding: 0.42rem; text-align: right;">Vendido</th>
                                    <th style="padding: 0.42rem; text-align: right;">Stock</th>
                                    <th style="padding: 0.42rem; text-align: right;">Capital Q</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->leastSellingProducts as $row)
                                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                        <td style="padding: 0.42rem;">
                                            <div style="font-weight: 600;">{{ $row['name'] }}</div>
                                            <div style="font-size: 0.72rem; opacity: 0.72;">{{ $row['laboratory_name'] }} · {{ $row['sku'] }}</div>
                                        </td>
                                        <td style="padding: 0.42rem;">{{ $row['shelf_location'] }}</td>
                                        <td style="padding: 0.42rem; text-align: right;">
                                            <x-filament::badge :color="$row['units_sold'] === 0 ? 'warning' : 'gray'">
                                                {{ number_format((int) $row['units_sold']) }}
                                            </x-filament::badge>
                                        </td>
                                        <td style="padding: 0.42rem; text-align: right;">{{ number_format((int) $row['current_stock']) }}</td>
                                        <td style="padding: 0.42rem; text-align: right; font-weight: 600;">Q{{ number_format((float) $row['stock_cost_value'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>

        {{-- Tablas: Casas farmacéuticas y Rendimiento por empleada --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 1.25rem;">
            <x-filament::section>
                <x-slot name="heading">
                    Casas Farmacéuticas Líderes
                </x-slot>

                @if ($this->topLaboratories->isEmpty())
                    <div style="font-size: 0.84rem; opacity: 0.72;">Sin ventas completadas en este período.</div>
                @else
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                    <th style="padding: 0.42rem;">Casa Farmacéutica</th>
                                    <th style="padding: 0.42rem; text-align: right;">Unidades</th>
                                    <th style="padding: 0.42rem; text-align: right;">Total (Q)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->topLaboratories as $row)
                                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                        <td style="padding: 0.42rem; font-weight: 600;">{{ $row['name'] }}</td>
                                        <td style="padding: 0.42rem; text-align: right;">{{ number_format((int) $row['units_sold']) }}</td>
                                        <td style="padding: 0.42rem; text-align: right; font-weight: 600;">Q{{ number_format((float) $row['revenue'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">
                    Rendimiento por Empleada / Cajero
                </x-slot>

                @if ($this->cashierPerformance->isEmpty())
                    <div style="font-size: 0.84rem; opacity: 0.72;">Sin ventas completadas en este período.</div>
                @else
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                    <th style="padding: 0.42rem;">Empleada / Cajero</th>
                                    <th style="padding: 0.42rem; text-align: right;">Ventas</th>
                                    <th style="padding: 0.42rem; text-align: right;">Ticket Prom.</th>
                                    <th style="padding: 0.42rem; text-align: right;">Total (Q)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->cashierPerformance as $row)
                                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                        <td style="padding: 0.42rem; font-weight: 600;">{{ $row['name'] }}</td>
                                        <td style="padding: 0.42rem; text-align: right;">{{ number_format((int) $row['orders_count']) }}</td>
                                        <td style="padding: 0.42rem; text-align: right;">Q{{ number_format((float) $row['average_ticket'], 2) }}</td>
                                        <td style="padding: 0.42rem; text-align: right; font-weight: 600;">Q{{ number_format((float) $row['total_sales'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
