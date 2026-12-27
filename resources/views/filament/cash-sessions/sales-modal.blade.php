<div style="display: flex; flex-direction: column; gap: 0.9rem; font-variant-numeric: tabular-nums;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.6rem; padding: 0.7rem; border-radius: 0.6rem; border: 1px solid rgba(56, 109, 195, 0.25); background: rgba(56, 109, 195, 0.06); font-size: 0.82rem;">
        <div><strong>Empleado:</strong> {{ $session->user?->name ?? '-' }}</div>
        <div><strong>Sucursal:</strong> {{ $session->branch?->name ?? '-' }}</div>
        <div><strong>Apertura:</strong> {{ $session->opened_at?->format('d/m/Y H:i') ?? '-' }}</div>
        <div><strong>Cierre:</strong> {{ $session->closed_at?->format('d/m/Y H:i') ?? 'En curso' }}</div>
        <div><strong>Ventas completadas:</strong> {{ $completedCount }}</div>
        <div><strong>Total vendido:</strong> Q{{ number_format($completedTotal, 2) }}</div>
    </div>

    @if ($orders->isEmpty())
        <div style="font-size: 0.85rem; opacity: 0.75; padding: 1rem 0;">
            No hay ventas registradas en este turno.
        </div>
    @else
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem;">
                <thead>
                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.4); text-align: left;">
                        <th style="padding: 0.45rem;">Hora</th>
                        <th style="padding: 0.45rem;">Comprobante</th>
                        <th style="padding: 0.45rem;">Productos vendidos</th>
                        <th style="padding: 0.45rem; text-align: right;">Descuento</th>
                        <th style="padding: 0.45rem; text-align: right;">Total</th>
                        <th style="padding: 0.45rem;">Estado</th>
                        <th style="padding: 0.45rem; text-align: center;">Recibo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php
                            $grouped = [];
                            foreach ($order->items as $item) {
                                $key = ($item->product?->name ?? 'Producto') . ' (' . ($item->presentation?->name ?? 'Unidad') . ')';
                                $grouped[$key] = ($grouped[$key] ?? 0) + (int) $item->quantity;
                            }
                        @endphp
                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.22);">
                            <td style="padding: 0.45rem; white-space: nowrap;">{{ $order->created_at?->format('H:i') }}</td>
                            <td style="padding: 0.45rem; white-space: nowrap; font-weight: 600;">{{ $order->order_number }}</td>
                            <td style="padding: 0.45rem;">
                                @foreach ($grouped as $label => $qty)
                                    <div>{{ $qty }}× {{ $label }}</div>
                                @endforeach
                            </td>
                            <td style="padding: 0.45rem; text-align: right; white-space: nowrap;">
                                @if ((float) ($order->discount_amount ?? 0) > 0)
                                    -Q{{ number_format((float) $order->discount_amount, 2) }}
                                @else
                                    -
                                @endif
                            </td>
                            <td style="padding: 0.45rem; text-align: right; font-weight: 600; white-space: nowrap;">
                                Q{{ number_format((float) $order->total, 2) }}
                            </td>
                            <td style="padding: 0.45rem;">{{ ucfirst($order->order_status) }}</td>
                            <td style="padding: 0.45rem; text-align: center; white-space: nowrap;">
                                <a
                                    href="{{ route('pos.orders.receipt', $order) }}"
                                    target="_blank"
                                    style="display: inline-block; padding: 0.22rem 0.55rem; border-radius: 0.4rem; background: rgba(56, 109, 195, 0.16); border: 1px solid rgba(56, 109, 195, 0.45); color: #386DC3; font-weight: 600; font-size: 0.75rem; text-decoration: none;"
                                >
                                    Imprimir recibo
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
