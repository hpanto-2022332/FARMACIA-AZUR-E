<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprobante {{ $order->order_number }} — Farmacia AZUR-E S.A.</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Courier New', Courier, monospace;
            font-variant-numeric: tabular-nums;
            background: #F4F7FB;
            margin: 0;
            padding: 20px;
            color: #0F172A;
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
        .fel-box {
            border: 1px solid #9ca3af;
            padding: 5px;
            margin: 6px 0;
            font-size: 10px;
            word-break: break-all;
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
        .btn-print { background: #386DC3; color: #FFFFFF; }
        .btn-back { background: #E2E8F0; color: #0F172A; }
        @media print {
            body { background: #fff; padding: 0; }
            .ticket { border: none; width: 80mm; padding: 4px; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    @php
        $invoice = $order->invoice;
        $isFelCertified = $invoice && $invoice->fel_status === 'certified';
        $isFelCancelled = $invoice && $invoice->fel_status === 'cancelled';
    @endphp

    <div class="ticket">
        <div class="center">
            <img src="{{ asset('images/logo-ticket.svg') }}" alt="Farmacia AZUR-E S.A." style="max-width: 210px; height: auto; margin: 0 auto 6px; display: block;">
            <div class="bold" style="font-size: 13px;">{{ config('fel.issuer.name') }}</div>
            @php
                $issuerNit = trim((string) config('fel.issuer.nit', ''));
                $showIssuerNit = (bool) config('fel.enabled', false)
                    && $issuerNit !== ''
                    && ! in_array(strtoupper($issuerNit), ['12345678-9', 'CF', 'C/F'], true);
            @endphp
            @if ($showIssuerNit)
                <div>NIT Emisor: {{ $issuerNit }}</div>
            @endif
            <div>{{ $order->branch?->name ?? 'Sucursal' }}</div>
            @if ($order->branch?->fel_establishment_code)
                <div>Establecimiento SAT No. {{ $order->branch->fel_establishment_code }}</div>
            @endif
            @if ($order->branch?->fiscal_address || $order->branch?->address)
                <div>{{ $order->branch->fiscal_address ?: $order->branch->address }}</div>
            @endif
            @if ($order->branch?->phone)
                <div>Tel: {{ $order->branch->phone }}</div>
            @endif
        </div>

        <div class="divider"></div>

        @if ($isFelCertified || $isFelCancelled)
            <div class="center bold" style="font-size: 12px;">
                FACTURA ELECTRÓNICA (DTE: {{ $invoice->dte_type }})
            </div>
            <div><span class="bold">Serie:</span> {{ $invoice->fel_serie }}</div>
            <div><span class="bold">Número DTE:</span> {{ $invoice->fel_numero }}</div>
            <div><span class="bold">Certificación:</span> {{ $invoice->fel_certified_at?->format('d/m/Y H:i:s') }}</div>
        @else
            <div class="center bold" style="font-size: 11px;">
                RECIBO DE COMPRA (NO FISCAL)
            </div>
        @endif

        <div><span class="bold">Orden:</span> {{ $order->order_number }}</div>
        <div><span class="bold">Fecha:</span> {{ $order->created_at?->format('d/m/Y H:i') }}</div>
        <div><span class="bold">Cajero:</span> {{ $order->cashier?->name ?? 'Sistema' }}</div>
        <div><span class="bold">Receptor:</span> {{ $invoice?->receiver_name ?? ($order->customer?->name ?? 'Consumidor Final') }}</div>
        <div><span class="bold">NIT:</span> {{ $invoice?->receiver_nit ?? ($order->customer?->nit ?? 'CF') }}</div>

        @if ($order->order_status === 'anulado' || $isFelCancelled)
            <div class="void-banner">*** VENTA / DTE ANULADO ***</div>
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
            @if ((float) ($order->discount_amount ?? 0) > 0)
                <tr>
                    <td>Subtotal:</td>
                    <td class="right">Q{{ number_format((float) $order->subtotal, 2) }}</td>
                </tr>
                <tr>
                    <td>Descuento ({{ $order->discount_name ?? 'Autorizado' }}):</td>
                    <td class="right">-Q{{ number_format((float) $order->discount_amount, 2) }}</td>
                </tr>
            @endif
            <tr>
                <td class="bold">TOTAL:</td>
                <td class="right bold" style="font-size: 14px;">Q{{ number_format((float) $order->total, 2) }}</td>
            </tr>
            @if ($invoice && $invoice->dte_type === 'FACT')
                <tr>
                    <td style="font-size: 10px;">Sujeto a pagos trimestrales (IVA incl.):</td>
                    <td class="right" style="font-size: 10px;">Q{{ number_format((float) $invoice->iva_amount, 2) }}</td>
                </tr>
            @endif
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

        @if ($isFelCertified || $isFelCancelled)
            <div class="fel-box">
                <div class="bold">Autorización SAT (UUID):</div>
                <div>{{ $invoice->fel_uuid }}</div>
                <div style="margin-top: 3px;">
                    <span class="bold">Certificador:</span> {{ config('fel.certifier.name') }} (NIT {{ config('fel.certifier.nit') }})
                </div>
            </div>
        @endif

        <div class="divider"></div>
        <div class="center" style="font-size: 11px;">
            @if ($isFelCertified)
                Factura Electrónica FEL — {{ app(\App\Services\SystemSettingsService::class)->get('receipt_footer_message', '¡Gracias por su compra!') }}
            @else
                {{ app(\App\Services\SystemSettingsService::class)->get('receipt_footer_message', '¡Gracias por su preferencia!') }}
            @endif
        </div>
    </div>

    <div class="actions">
        <button type="button" class="btn btn-print" onclick="window.print()">Imprimir Recibo</button>
        <a href="{{ url('/admin/pos-cashier-page') }}" class="btn btn-back">Volver al POS</a>
    </div>
</body>
</html>
