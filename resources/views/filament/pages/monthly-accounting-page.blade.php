<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $effectiveBranchId = $this->isSuperAdmin ? ($this->branchId ?: null) : auth()->user()?->branch_id;
        $exportUrl = route('accounting.monthly.excel', array_filter([
            'year' => $this->year,
            'month' => $this->month,
            'branch_id' => $effectiveBranchId,
        ], fn ($v) => $v !== null));
        $existingClosing = $summary['existing_closing'];
    @endphp

    <div style="display: flex; flex-direction: column; gap: 1.25rem; font-variant-numeric: tabular-nums;">
        {{-- Barra de período, sucursal y exportación directa a Excel --}}
        <x-filament::section>
            <x-slot name="heading">
                Selección de Período Contable y Exportación
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; gap: 0.9rem; align-items: flex-end; justify-content: space-between;">
                <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end;">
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

                    <div>
                        <label style="display: block; font-size: 0.78rem; font-weight: 600; margin-bottom: 0.3rem;">Alcance / Sucursal</label>
                        @if ($this->isSuperAdmin)
                            <select
                                wire:model.live="branchId"
                                style="border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.75rem; font-size: 0.875rem; background: transparent; min-width: 240px;"
                            >
                                <option value="">Consolidado (Todas las sucursales)</option>
                                @foreach ($this->branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->code }})</option>
                                @endforeach
                            </select>
                        @else
                            <div style="padding: 0.48rem 0.75rem; border-radius: 0.5rem; border: 1px solid #CBD5E1; font-size: 0.875rem; font-weight: 600;">
                                {{ auth()->user()?->branch?->name ?? 'Mi Sucursal' }}
                            </div>
                        @endif
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center;">
                    <a
                        href="{{ $exportUrl }}"
                        target="_blank"
                        style="display: inline-flex; align-items: center; gap: 0.45rem; background: #10B981; color: #FFFFFF; padding: 0.55rem 1rem; border-radius: 0.5rem; font-size: 0.875rem; font-weight: 600; text-decoration: none;"
                    >
                        Descargar Excel con Logo (.xlsx)
                    </a>

                    @if ($existingClosing)
                        <x-filament::badge color="success" size="lg">
                            Mes Cerrado el {{ $existingClosing->closed_at?->format('d/m/Y H:i') }}
                        </x-filament::badge>
                    @else
                        <x-filament::badge color="warning" size="lg">
                            Período Preliminar (Abierto)
                        </x-filament::badge>
                    @endif
                </div>
            </div>
        </x-filament::section>

        {{-- Tarjetas KPI Contables y Fiscales --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <x-filament::section>
                <div style="font-size: 0.78rem; color: #475569; font-weight: 600;">Ventas Netas del Mes</div>
                <div style="font-size: 1.55rem; font-weight: 700; color: #386DC3; margin-top: 0.25rem;">
                    Q{{ number_format((float) $summary['net_sales'], 2) }}
                </div>
                <div style="font-size: 0.76rem; opacity: 0.8; margin-top: 0.35rem;">
                    Brutas: Q{{ number_format((float) $summary['gross_sales'], 2) }} |
                    Anuladas: Q{{ number_format((float) $summary['voided_sales'], 2) }}
                </div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.78rem; color: #475569; font-weight: 600;">Desglose Fiscal FEL (IVA 12%)</div>
                <div style="font-size: 1.55rem; font-weight: 700; color: #0F172A; margin-top: 0.25rem;">
                    Q{{ number_format((float) $summary['iva_amount'], 2) }}
                </div>
                <div style="font-size: 0.76rem; opacity: 0.8; margin-top: 0.35rem;">
                    Base sin IVA: Q{{ number_format((float) $summary['taxable_base'], 2) }} |
                    Certificadas: {{ $summary['fel_certified_count'] }}
                </div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.78rem; color: #475569; font-weight: 600;">Conciliación por Método de Pago</div>
                <div style="display: flex; flex-direction: column; gap: 0.2rem; margin-top: 0.3rem; font-size: 0.84rem;">
                    <div style="display: flex; justify-content: space-between;">
                        <span>Efectivo Neto:</span>
                        <strong>Q{{ number_format((float) $summary['cash_sales'], 2) }}</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Tarjeta POS:</span>
                        <strong>Q{{ number_format((float) $summary['card_sales'], 2) }}</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Transferencia:</span>
                        <strong>Q{{ number_format((float) $summary['transfer_sales'], 2) }}</strong>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section>
                <div style="font-size: 0.78rem; color: #475569; font-weight: 600;">Auditoría de Cajas del Mes</div>
                <div style="font-size: 1.55rem; font-weight: 700; color: {{ $summary['cash_difference_total'] < 0 ? '#EF4444' : '#10B981' }}; margin-top: 0.25rem;">
                    {{ $summary['cash_difference_total'] >= 0 ? '+' : '' }}Q{{ number_format((float) $summary['cash_difference_total'], 2) }}
                </div>
                <div style="font-size: 0.76rem; opacity: 0.8; margin-top: 0.35rem;">
                    Cerrados: {{ $summary['cash_sessions_count'] }} | Abiertos: {{ $summary['open_sessions_count'] }} |
                    Retiros: Q{{ number_format((float) $summary['cash_retiros'], 2) }}
                </div>
            </x-filament::section>
        </div>

        {{-- Acción formal de Cierre de Mes --}}
        <x-filament::section>
            <x-slot name="heading">
                Cierre Formal del Mes Contable ({{ $summary['month_name'] }} {{ $this->year }})
            </x-slot>

            @if ($existingClosing)
                <div style="display: flex; flex-direction: column; gap: 0.4rem; font-size: 0.88rem;">
                    <div>
                        Este período quedó oficialmente cerrado el
                        <strong>{{ $existingClosing->closed_at?->format('d/m/Y H:i') }}</strong>
                        por <strong>{{ $existingClosing->closedBy?->name ?? 'Usuario' }}</strong>.
                    </div>
                    @if ($existingClosing->notes)
                        <div style="opacity: 0.85;">
                            <strong>Notas del cierre:</strong> {{ $existingClosing->notes }}
                        </div>
                    @endif
                </div>
            @else
                <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                    @if ($summary['open_sessions_count'] > 0)
                        <div style="padding: 0.75rem 1rem; border-radius: 0.5rem; border: 1px solid #F59E0B; background: rgba(245, 158, 11, 0.1); font-size: 0.85rem;">
                            Hay <strong>{{ $summary['open_sessions_count'] }}</strong> turno(s) de caja aún abierto(s) en este período. Ciérralos primero desde "Turnos / Arqueo de Caja" para consolidar saldos exactos.
                        </div>
                    @endif

                    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
                        <input
                            type="text"
                            wire:model="closingNotes"
                            placeholder="Observaciones para el contador (ej. Depósitos bancarios conciliados)"
                            style="flex: 1; min-width: 260px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.75rem; font-size: 0.875rem; background: transparent;"
                        />
                        <x-filament::button
                            wire:click="closeSelectedMonth"
                            wire:confirm="¿Confirmas registrar el cierre contable oficial de {{ $summary['month_name'] }} {{ $this->year }}? Los totales quedarán archivados."
                            color="primary"
                            :disabled="$summary['open_sessions_count'] > 0"
                        >
                            Cerrar Mes Contable
                        </x-filament::button>
                    </div>
                </div>
            @endif
        </x-filament::section>

        {{-- Historial de Meses Cerrados --}}
        <x-filament::section>
            <x-slot name="heading">
                Historial de Cierres Mensuales Registrados
            </x-slot>

            @if ($this->closingHistory->isEmpty())
                <div style="font-size: 0.88rem; opacity: 0.75;">
                    Aún no se ha ejecutado ningún cierre mensual oficial. Cuando cierres el mes aparecerá archivado aquí junto con su enlace directo a Excel.
                </div>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #CBD5E1; text-align: left;">
                                <th style="padding: 0.5rem 0.4rem;">Período</th>
                                <th style="padding: 0.5rem 0.4rem;">Alcance / Sucursal</th>
                                <th style="padding: 0.5rem 0.4rem; text-align: right;">Ventas Netas</th>
                                <th style="padding: 0.5rem 0.4rem; text-align: right;">IVA (12%)</th>
                                <th style="padding: 0.5rem 0.4rem; text-align: right;">Dif. Arqueos</th>
                                <th style="padding: 0.5rem 0.4rem;">Cerrado por</th>
                                <th style="padding: 0.5rem 0.4rem; text-align: right;">Excel</th>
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
                                    <td style="padding: 0.5rem 0.4rem; font-weight: 600;">{{ $mName }} {{ $closing->year }}</td>
                                    <td style="padding: 0.5rem 0.4rem;">{{ $closing->branch?->name ?? 'Consolidado Global' }}</td>
                                    <td style="padding: 0.5rem 0.4rem; text-align: right;">Q{{ number_format((float) $closing->net_sales, 2) }}</td>
                                    <td style="padding: 0.5rem 0.4rem; text-align: right;">Q{{ number_format((float) $closing->iva_amount, 2) }}</td>
                                    <td style="padding: 0.5rem 0.4rem; text-align: right; color: {{ (float) $closing->cash_difference_total < 0 ? '#EF4444' : '#10B981' }}; font-weight: 600;">
                                        Q{{ number_format((float) $closing->cash_difference_total, 2) }}
                                    </td>
                                    <td style="padding: 0.5rem 0.4rem;">
                                        {{ $closing->closedBy?->name ?? '-' }}
                                        <span style="opacity: 0.7; font-size: 0.75rem;">({{ $closing->closed_at?->format('d/m/Y H:i') }})</span>
                                    </td>
                                    <td style="padding: 0.5rem 0.4rem; text-align: right;">
                                        <a
                                            href="{{ $rowExcelUrl }}"
                                            target="_blank"
                                            style="color: #386DC3; font-weight: 600; text-decoration: none;"
                                        >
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
