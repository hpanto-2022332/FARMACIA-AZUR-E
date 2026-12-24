<div style="display: flex; flex-direction: column; gap: 0.9rem; font-variant-numeric: tabular-nums;">
    <div style="font-size: 0.82rem; opacity: 0.82;">
        Usa el filtro <strong>Empleado / Cajero</strong> de la tabla o el botón <strong>Historial empleado</strong> en cualquier fila para ver cada venta con sus productos y hora exacta.
    </div>

    @if ($rows->isEmpty())
        <div style="font-size: 0.85rem; opacity: 0.72;">
            No hay empleados registrados.
        </div>
    @else
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem;">
                <thead>
                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.4); text-align: left;">
                        <th style="padding: 0.45rem;">Nombre</th>
                        <th style="padding: 0.45rem;">Usuario</th>
                        <th style="padding: 0.45rem;">Sucursal</th>
                        <th style="padding: 0.45rem; text-align: right;">Completadas</th>
                        <th style="padding: 0.45rem; text-align: right;">Anuladas</th>
                        <th style="padding: 0.45rem; text-align: right;">Total Vendido</th>
                        <th style="padding: 0.45rem;">Última Venta</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                            <td style="padding: 0.45rem; font-weight: 600;">{{ $row['name'] }}</td>
                            <td style="padding: 0.45rem;">
                                <x-filament::badge color="gray">{{ $row['username'] }}</x-filament::badge>
                            </td>
                            <td style="padding: 0.45rem;">{{ $row['branch_name'] }}</td>
                            <td style="padding: 0.45rem; text-align: right;">{{ number_format((int) $row['completed_count']) }}</td>
                            <td style="padding: 0.45rem; text-align: right;">{{ number_format((int) $row['voided_count']) }}</td>
                            <td style="padding: 0.45rem; text-align: right; font-weight: 700;">Q{{ number_format((float) $row['total_sales'], 2) }}</td>
                            <td style="padding: 0.45rem; white-space: nowrap;">{{ $row['last_sale_at'] ?: 'Sin ventas' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
