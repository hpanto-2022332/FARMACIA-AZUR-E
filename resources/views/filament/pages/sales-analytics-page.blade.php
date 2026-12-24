@php
    use Filament\Support\Facades\FilamentAsset;

    $period = $this->period;
    $overview = $this->overview;
    $distChart = $this->distributionChartData;
    $distTotal = (float) array_sum($distChart['data']['datasets'][0]['data'] ?? []);
    $chartKey = $this->chartKey;
    $growthPositive = $overview['growth_pct'] >= 0;
    $chartScriptUrl = FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets');
    $abc = $this->abcData;
    $abcMap = $abc['map'] ?? [];
    $reorderItems = $this->reorderList;
    $stagnantItems = $this->stagnantList;
    $branchGoals = $this->branchGoals;
    $reorderInvestment = (float) $reorderItems->sum('estimated_cost');
    $stagnantCapital = (float) $stagnantItems->sum('stock_cost_value');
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

        {{-- Metas de venta por sucursal --}}
        <x-filament::section>
            <x-slot name="heading">
                Progreso de Metas {{ $periodType === 'semanal' ? 'Semanales' : 'Mensuales' }} por Sucursal
            </x-slot>

            <div style="display: flex; justify-content: flex-end; margin-bottom: 0.65rem;">
                <a href="{{ url('/admin/system-settings-page') }}" style="font-size: 0.78rem; font-weight: 600; color: #386DC3; text-decoration: none;">
                    Configurar metas →
                </a>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
                @foreach ($branchGoals as $g)
                    <div style="border: 1px solid rgba(56, 109, 195, 0.22); border-radius: 0.75rem; padding: 0.85rem 1rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.35rem;">
                            <div style="font-size: 0.88rem; font-weight: 700;">{{ $g['branch_name'] }}</div>
                            @if ($g['goal'] > 0)
                                <x-filament::badge :color="$g['achieved'] ? 'success' : ($g['pct'] >= 70 ? 'info' : 'warning')">
                                    {{ $g['pct'] }}%
                                </x-filament::badge>
                            @else
                                <x-filament::badge color="gray">Sin meta</x-filament::badge>
                            @endif
                        </div>

                        <div style="font-size: 0.82rem; margin-bottom: 0.45rem;">
                            <strong>Q{{ number_format((float) $g['actual'], 2) }}</strong>
                            @if ($g['goal'] > 0)
                                <span style="opacity: 0.72;"> / Q{{ number_format((float) $g['goal'], 2) }}</span>
                            @endif
                        </div>

                        @if ($g['goal'] > 0)
                            <div style="width: 100%; height: 9px; border-radius: 9999px; background: rgba(148, 163, 184, 0.22); overflow: hidden;">
                                <div style="height: 100%; width: {{ $g['bar_pct'] }}%; border-radius: 9999px; background: {{ $g['achieved'] ? '#10B981' : 'linear-gradient(90deg, #386DC3 0%, #03C5CC 100%)' }}; transition: width 0.35s ease;"></div>
                            </div>
                            <div style="margin-top: 0.35rem; font-size: 0.75rem; opacity: 0.78;">
                                @if ($g['achieved'])
                                    ¡Meta cumplida en esta sede!
                                @else
                                    Faltan <strong>Q{{ number_format((float) $g['remaining'], 2) }}</strong> para alcanzar la meta.
                                @endif
                            </div>
                        @else
                            <div style="font-size: 0.75rem; opacity: 0.72;">
                                Configura una meta en Parametrización y Guías para ver la barra de progreso.
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- Clasificación ABC del período --}}
        <x-filament::section>
            <x-slot name="heading">
                Clasificación ABC de Ingresos (Pareto 80 / 15 / 5)
            </x-slot>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.9rem;">
                @foreach ([
                    'A' => ['label' => 'Clase A — Productos Estrella', 'desc' => 'Generan ~80% del ingreso. Priorizar stock y no permitir faltantes.', 'color' => 'success', 'accent' => '#10B981'],
                    'B' => ['label' => 'Clase B — Rotación Media', 'desc' => 'Siguiente ~15% del ingreso. Mantener reposición normal.', 'color' => 'info', 'accent' => '#386DC3'],
                    'C' => ['label' => 'Clase C — Baja Rotación', 'desc' => 'Último ~5% del ingreso. Vigilar exceso de compra.', 'color' => 'warning', 'accent' => '#F59E0B'],
                ] as $cls => $meta)
                    @php $s = $abc['summary'][$cls] ?? ['count' => 0, 'revenue' => 0, 'pct' => 0]; @endphp
                    <div style="border-radius: 0.75rem; border: 1px solid rgba(148, 163, 184, 0.28); border-left: 4px solid {{ $meta['accent'] }}; padding: 0.85rem 1rem;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                            <span style="font-size: 0.82rem; font-weight: 700;">{{ $meta['label'] }}</span>
                            <x-filament::badge :color="$meta['color']">{{ $s['pct'] }}%</x-filament::badge>
                        </div>
                        <div style="font-size: 1.25rem; font-weight: 700; margin-top: 0.3rem;">
                            Q{{ number_format((float) $s['revenue'], 2) }}
                        </div>
                        <div style="font-size: 0.75rem; opacity: 0.78; margin-top: 0.15rem;">
                            {{ number_format((int) $s['count']) }} medicamento(s) · {{ $meta['desc'] }}
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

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
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true } },
                    },
                    type: 'line',
                })"
                style="height: 270px; max-height: 270px; width: 100%; position: relative; overflow: hidden;"
            >
                <canvas x-ref="canvas" style="display: block; width: 100%; height: 100%;"></canvas>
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
                                responsive: true,
                                maintainAspectRatio: false,
                                indexAxis: 'y',
                                plugins: { legend: { display: false } },
                                scales: { x: { beginAtZero: true } },
                            },
                            type: 'bar',
                        })"
                        style="height: 280px; max-height: 280px; width: 100%; position: relative; overflow: hidden;"
                    >
                        <canvas x-ref="canvas" style="display: block; width: 100%; height: 100%;"></canvas>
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

                @if ($distTotal <= 0)
                    <div style="font-size: 0.85rem; opacity: 0.72; padding: 2rem 0; text-align: center;">
                        Aún no hay ventas completadas en este período para graficar.
                    </div>
                @else
                    <div
                        wire:key="dist-{{ $chartKey }}"
                        x-load
                        x-load-src="{{ $chartScriptUrl }}"
                        wire:ignore
                        data-chart-type="doughnut"
                        x-data="chart({
                            cachedData: @js($distChart['data']),
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: { legend: { position: 'bottom' } },
                            },
                            type: 'doughnut',
                        })"
                        style="height: 280px; max-height: 280px; width: 100%; position: relative; overflow: hidden;"
                    >
                        <canvas x-ref="canvas" style="display: block; width: 100%; height: 100%;"></canvas>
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
                                    <th style="padding: 0.42rem;">ABC</th>
                                    <th style="padding: 0.42rem;">Medicamento</th>
                                    <th style="padding: 0.42rem; text-align: right;">Unid.</th>
                                    <th style="padding: 0.42rem; text-align: right;">Ingresos</th>
                                    <th style="padding: 0.42rem; text-align: right;">Stock</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->topProducts as $idx => $row)
                                    @php
                                        $cls = $abcMap[$row['product_id']] ?? 'C';
                                        $clsColor = match ($cls) { 'A' => 'success', 'B' => 'info', default => 'warning' };
                                    @endphp
                                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                        <td style="padding: 0.42rem; font-weight: 700;">{{ $idx + 1 }}</td>
                                        <td style="padding: 0.42rem;">
                                            <x-filament::badge :color="$clsColor">{{ $cls }}</x-filament::badge>
                                        </td>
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

        {{-- Sugerencia Automática de Compra (Reorden Inteligente) --}}
        <x-filament::section>
            <x-slot name="heading">
                Sugerencia Automática de Compra (Qué pedir — cobertura de {{ $this->reorderCoverageDays }} días)
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 0.75rem;">
                <div style="font-size: 0.82rem; opacity: 0.85;">
                    Cruza las ventas de los últimos 30 días contra el stock vigente y tu alerta mínima.
                    @if ($reorderItems->isNotEmpty())
                        Inversión estimada (Top {{ $reorderItems->count() }}): <strong>Q{{ number_format($reorderInvestment, 2) }}</strong>
                    @endif
                </div>
                <a
                    href="{{ $this->exportReorderUrl }}"
                    target="_blank"
                    style="display: inline-flex; align-items: center; gap: 0.4rem; background: #10B981; color: #FFFFFF; padding: 0.44rem 0.9rem; border-radius: 0.55rem; font-size: 0.8rem; font-weight: 600; text-decoration: none;"
                >
                    Descargar Orden Sugerida (.xlsx)
                </a>
            </div>

            @if ($reorderItems->isEmpty())
                <div style="font-size: 0.84rem; opacity: 0.72;">
                    Todo el inventario cubre al menos {{ $this->reorderCoverageDays }} días de demanda o aún no hay alertas/ventas recientes.
                </div>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                <th style="padding: 0.42rem;">Casa</th>
                                <th style="padding: 0.42rem;">Medicamento</th>
                                <th style="padding: 0.42rem; text-align: right;">Stock actual</th>
                                <th style="padding: 0.42rem; text-align: right;">Vendido 30d</th>
                                <th style="padding: 0.42rem; text-align: right;">Cobertura</th>
                                <th style="padding: 0.42rem; text-align: right;">Pedir sugerido</th>
                                <th style="padding: 0.42rem; text-align: right;">Costo est.</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reorderItems as $item)
                                <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                    <td style="padding: 0.42rem;">{{ $item['laboratory_name'] }}</td>
                                    <td style="padding: 0.42rem;">
                                        <div style="font-weight: 600;">{{ $item['name'] }}</div>
                                        <div style="font-size: 0.72rem; opacity: 0.72;">{{ $item['sku'] }}</div>
                                    </td>
                                    <td style="padding: 0.42rem; text-align: right;">
                                        <x-filament::badge :color="$item['current_stock'] === 0 ? 'danger' : 'warning'">
                                            {{ $item['current_stock_formatted'] }}
                                        </x-filament::badge>
                                    </td>
                                    <td style="padding: 0.42rem; text-align: right;">{{ number_format((int) $item['sold_30d']) }} u.</td>
                                    <td style="padding: 0.42rem; text-align: right;">
                                        {{ $item['days_of_cover'] !== null ? $item['days_of_cover'] . ' días' : 'Alerta mín.' }}
                                    </td>
                                    <td style="padding: 0.42rem; text-align: right; font-weight: 700; color: #386DC3;">
                                        {{ $item['suggested_formatted'] }}
                                    </td>
                                    <td style="padding: 0.42rem; text-align: right; font-weight: 600;">
                                        Q{{ number_format((float) $item['estimated_cost'], 2) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Alerta de Inventario Estancado (>N días sin venta) --}}
        <x-filament::section>
            <x-slot name="heading">
                Alerta de Inventario Estancado (&gt;{{ $this->stagnantStockDays }} días sin venta)
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 0.75rem;">
                <div style="font-size: 0.82rem; opacity: 0.85;">
                    Medicamentos con stock vigente sin ninguna venta en los últimos {{ $this->stagnantStockDays }} días.
                    @if ($stagnantItems->isNotEmpty())
                        Capital inmovilizado (Top {{ $stagnantItems->count() }}): <strong>Q{{ number_format($stagnantCapital, 2) }}</strong>
                    @endif
                </div>
                <a
                    href="{{ url('/admin/discounts') }}"
                    style="display: inline-flex; align-items: center; gap: 0.4rem; background: #386DC3; color: #FFFFFF; padding: 0.44rem 0.9rem; border-radius: 0.55rem; font-size: 0.8rem; font-weight: 600; text-decoration: none;"
                >
                    Crear descuento →
                </a>
            </div>

            @if ($stagnantItems->isEmpty())
                <div style="font-size: 0.84rem; opacity: 0.72;">
                    Excelente: no hay productos con stock estancado por más de {{ $this->stagnantStockDays }} días en esta vista.
                </div>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                                <th style="padding: 0.42rem;">Medicamento</th>
                                <th style="padding: 0.42rem;">Estante</th>
                                <th style="padding: 0.42rem; text-align: right;">Stock</th>
                                <th style="padding: 0.42rem;">Vence</th>
                                <th style="padding: 0.42rem; text-align: right;">Capital Q</th>
                                <th style="padding: 0.42rem;">Acción sugerida</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stagnantItems as $item)
                                <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                    <td style="padding: 0.42rem;">
                                        <div style="font-weight: 600;">{{ $item['name'] }}</div>
                                        <div style="font-size: 0.72rem; opacity: 0.72;">{{ $item['laboratory_name'] }} · {{ $item['sku'] }}</div>
                                    </td>
                                    <td style="padding: 0.42rem;">{{ $item['shelf_location'] }}</td>
                                    <td style="padding: 0.42rem; text-align: right;">{{ $item['stock_formatted'] }}</td>
                                    <td style="padding: 0.42rem; white-space: nowrap;">
                                        {{ $item['min_exp'] }}
                                        @if ($item['days_to_expiry'] !== null)
                                            <span style="font-size: 0.72rem; opacity: 0.72;">({{ $item['days_to_expiry'] }}d)</span>
                                        @endif
                                    </td>
                                    <td style="padding: 0.42rem; text-align: right; font-weight: 600;">Q{{ number_format((float) $item['stock_cost_value'], 2) }}</td>
                                    <td style="padding: 0.42rem;">
                                        <x-filament::badge :color="$item['is_expiry_risk'] ? 'danger' : 'warning'">
                                            {{ $item['action_label'] }}
                                        </x-filament::badge>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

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
