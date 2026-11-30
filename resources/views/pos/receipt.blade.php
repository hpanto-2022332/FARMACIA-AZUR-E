<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprobante {{ $order->order_number }} — Farmacia AZUR-E</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Courier New', Courier, monospace;
            background: #f3f4f6;
            margin: 0;
            padding: 20px;
            color: #111827;
        }
        .ticket {
            width: 80mm;
            max-width: 100%;
            margin: 0 auto;
            background: #ffffff;
            padding: 12px;
            border: 1px solid #d1d5db;
            font-size: 12px;
            line-height: 1.4;
        }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .divider {
            border-top: 1px dashed #6b7280;
            margin: 8px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        th, td {
            padding: 3px 0;
            vertical-align: top;
        }
        .void-banner {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #ef4444;
            text-align: center;
            font-weight: bold;
            padding: 4px;
            margin: 6px 0;
        }
        .actions {
            width: 80mm;
            margin: 12px auto 0;
            display: flex;
            gap: 8px;
            justify-content: center;
        }
        .btn {
            padding: 8px 14px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-family: sans-serif;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .btn-print { background: #d97706; color: #fff; }
        .btn-back { background: #e5e7eb; color: #111827; }
        @media print {
            body { background: #fff; padding: 0; }
            .ticket { border: none; width: 80mm; padding: 4px; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="ticket">
        <div class="center">
            <div class="bold" style="font-size: 15px;">FARMACIA AZUR-E</div>
            <div>{{ $order->branch?->name ?? 'Sucursal' }}</div>
            @if ($order->branch?->address)
                <div>{{ $order->branch->address }}</div>
            @endif
            @if ($order->branch?->phone)
                <div>Tel: {{ $order->branch->phone }}</div>
            @endif
        </div>

        <div class="divider"></div>

        <div><span class="bold">Comprobante:</span> {{ $order->order_number }}</div>
        <div><span class="bold">Fecha:</span> {{ $order->created_at?->format('d/m/Y H:i') }}</div>
        <div><span class="bold">Cajero:</span> {{ $order->cashier?->name ?? 'Sistema' }}</div>
        <div><span class="bold">Cliente:</span> {{ $order->customer?->name ?? 'Consumidor Final' }}</div>
        <div><span class="bold">NIT:</span> {{ $order->customer?->nit ?? 'CF' }}</div>

        @if ($order->order_status === 'anulado')
            <div class="void-banner">*** VENTA ANULADA ***</div>
        @endif

        <div class="divider"></div>

        <table>
            <thead>
                <tr>
                    <th align="left">Producto / Presentación</th>
                    <th align="center">Cant</th>
                    <th align="right">Subt.</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>
                            <div class="bold">{{ $item->product?->name }}</div>
                            <div style="font-size: 10px; color: #4b5563;">
                                {{ $item->presentation?->name ?? 'Unidad' }} (Q{{ number_format((float) $item->unit_price, 2) }})
                                <br>
                                Desc: {{ $item->units_deducted }} {{ $item->product?->base_unit_name ?? 'u.' }}
                                @if ($item->inventoryBatch)
                                    | Lote: {{ $item->inventoryBatch->batch_number }}
                                @endif
                            </div>
                        </td>
                        <td align="center">{{ $item->quantity > 0 ? $item->quantity : '-' }}</td>
                        <td align="right">Q{{ number_format((float) $item->subtotal, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="divider"></div>

        <table>
            <tr>
                <td class="bold">TOTAL:</td>
                <td class="right bold" style="font-size: 14px;">Q{{ number_format((float) $order->total, 2) }}</td>
            </tr>
            @foreach ($order->payments as $payment)
                <tr>
                    <td>
                        Pago {{ strtoupper(str_replace('_', ' ', $payment->payment_method)) }}
                        @if ($payment->reference_number)
                            (#{{ $payment->reference_number }})
                        @endif
                    </td>
                    <td class="right">Q{{ number_format((float) $payment->amount, 2) }}</td>
                </tr>
            @endforeach
            @if ((float) $order->change_given > 0)
                <tr>
                    <td>Cambio / Vuelto:</td>
                    <td class="right bold">Q{{ number_format((float) $order->change_given, 2) }}</td>
                </tr>
            @endif
        </table>

        <div class="divider"></div>
        <div class="center" style="font-size: 11px;">
            Documento interno de control — No válido como factura SAT.<br>
            ¡Gracias por su preferencia!
        </div>
    </div>

    <div class="actions">
        <button type="button" class="btn btn-print" onclick="window.print()">Imprimir Ticket</button>
        <a href="{{ url('/admin/pos-cashier-page') }}" class="btn btn-back">Volver al POS</a>
    </div>
</body>
</html>
