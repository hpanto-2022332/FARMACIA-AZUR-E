<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Productos por agotarse ({{ $totalCount }})
        </x-slot>

        @if ($rows->isEmpty())
            <div style="font-size: 0.85rem; opacity: 0.8;">
                No hay medicamentos por debajo de su alerta de stock en esta vista.
            </div>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem; font-variant-numeric: tabular-nums;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.35); text-align: left;">
                            <th style="padding: 0.45rem;">Sucursal</th>
                            <th style="padding: 0.45rem;">Medicamento</th>
                            <th style="padding: 0.45rem;">Ubicación</th>
                            <th style="padding: 0.45rem;">Existencia actual</th>
                            <th style="padding: 0.45rem;">Alerta configurada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.2);">
                                <td style="padding: 0.45rem;">
                                    <x-filament::badge color="info">{{ $row['branch_name'] }}</x-filament::badge>
                                </td>
                                <td style="padding: 0.45rem;">
                                    <div style="font-weight: 600;">{{ $row['product_name'] }}</div>
                                    <div style="font-size: 0.72rem; opacity: 0.72;">{{ $row['sku'] }}</div>
                                </td>
                                <td style="padding: 0.45rem;">{{ $row['shelf_location'] ?: '-' }}</td>
                                <td style="padding: 0.45rem;">
                                    <x-filament::badge color="danger">{{ $row['stock_formatted'] }}</x-filament::badge>
                                </td>
                                <td style="padding: 0.45rem;">{{ $row['threshold_label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($totalCount > $rows->count())
                <div style="margin-top: 0.5rem; font-size: 0.76rem; opacity: 0.75;">
                    Mostrando los {{ $rows->count() }} más críticos de {{ $totalCount }} productos con stock bajo.
                </div>
            @endif
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
