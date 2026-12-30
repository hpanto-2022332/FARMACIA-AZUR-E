<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Corte Z Turno #{{ $cashSession->id }} — Farmacia AZUR-E S.A.</title>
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
            background: #FFFFFF;
            padding: 12px;
            border: 1px solid #CBD5E1;
            font-size: 12px;
            line-height: 1.4;
        }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .divider {
            border-top: 1px dashed #64748B;
            margin: 8px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        th, td {
            padding: 2.5px 0;
            vertical-align: top;
        }
        .badge-status {
            border: 1px solid #0F172A;
            padding: 3px 6px;
            margin: 5px 0;
            text-align: center;
            font-weight: bold;
            font-size: 11px;
        }
        .signature-line {
            margin-top: 26px;
            border-top: 1px solid #0F172A;
            padding-top: 3px;
            text-align: center;
            font-size: 10px;
        }
        .actions {
            width: 80mm;
            max-width: 100%;
            margin: 12px auto 0;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
        }
        .btn {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-print { background: #386DC3; color: #FFFFFF; }
        .btn-excel { background: #10B981; color: #FFFFFF; }
        .btn-back { background: #E2E8F0; color: #0F172A; }
        @media print {
            body { background: #FFFFFF; padding: 0; }
            .ticket { border: none; width: 80mm; padding: 4px; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="ticket">
        <div class="center">
            <img src="{{ asset('images/logo-ticket.svg') }}" alt="Farmacia AZUR-E S.A." style="max-width: 210px; height: auto; margin: 0 auto 6px; display: block;">
            <div class="bold" style="font-size: 13px;">{{ config('fel.issuer.name', 'FARMACIA AZUR-E S.A.') }}</div>
            @php
                $issuerNit = trim((string) config('fel.issuer.nit', ''));
                $showIssuerNit = (bool) config('fel.enabled', false)
                    && $issuerNit !== ''
                    && ! in_array(strtoupper($issuerNit), ['12345678-9', 'CF', 'C/F'], true);
            @endphp
            @if ($showIssuerNit)
                <div>NIT Emisor: {{ $issuerNit }}</div>
            @endif
            <div>{{ $cashSession->branch?->name ?? 'Sucursal' }}</div>
        </div>

        <div class="divider"></div>

        <div class="badge-status">
            CORTE Z / CIERRE DE TURNO #{{ $cashSession->id }}
        </div>

        <div><span class="bold">Estado:</span> {{ strtoupper($cashSession->status) }}</div>
        <div><span class="bold">Cajero:</span> {{ $cashSession->user?->name ?? 'Sistema' }}</div>
        <div><span class="bold">Apertura:</span> {{ $cashSession->opened_at?->format('d/m/Y H:i') }}</div>
        <div><span class="bold">Cierre:</span> {{ $cashSession->closed_at?->format('d/m/Y H:i') ?? 'En curso' }}</div>

        <div class="divider"></div>

        <div class="bold center" style="font-size: 11px; margin-bottom: 3px;">RESUMEN DE VENTAS Y FEL</div>
        <table>
            <tr>
                <td>Ventas completadas:</td>
                <td class="right bold">{{ $summary['orders_count'] }}</td>
            </tr>
            <tr>
                <td>Ventas anuladas:</td>
                <td class="right">{{ $summary['voided_orders_count'] }} (Q{{ number_format($summary['voided_sales'], 2) }})</td>
            </tr>
            @if (($summary['discounts_total'] ?? 0) > 0)
                <tr>
                    <td>Descuentos otorgados:</td>
                    <td class="right">-Q{{ number_format($summary['discounts_total'], 2) }}</td>
                </tr>
            @endif
            <tr>
                <td>DTE FEL Certificadas:</td>
                <td class="right">{{ $summary['fel_certified_count'] }}</td>
            </tr>
            <tr>
                <td>DTE FEL Anuladas:</td>
                <td class="right">{{ $summary['fel_cancelled_count'] }}</td>
            </tr>
        </table>

        <div class="divider"></div>

        <div class="bold center" style="font-size: 11px; margin-bottom: 3px;">VENTAS POR MÉTODO DE PAGO</div>
        <table>
            <tr>
                <td>Efectivo Neto:</td>
                <td class="right">Q{{ number_format($summary['cash_net'], 2) }}</td>
            </tr>
            <tr>
                <td>Tarjeta POS:</td>
                <td class="right">Q{{ number_format($summary['card_sales'], 2) }}</td>
            </tr>
            <tr>
                <td>Transferencia:</td>
                <td class="right">Q{{ number_format($summary['transfer_sales'], 2) }}</td>
            </tr>
            <tr>
                <td class="bold" style="padding-top: 4px;">TOTAL VENTAS NETAS:</td>
                <td class="right bold" style="padding-top: 4px; font-size: 13px;">Q{{ number_format($summary['net_sales'], 2) }}</td>
            </tr>
        </table>

        <div class="divider"></div>

        <div class="bold center" style="font-size: 11px; margin-bottom: 3px;">ARQUEO DE GAVETA (EFECTIVO)</div>
        <table>
            <tr>
                <td>(+) Fondo inicial:</td>
                <td class="right">Q{{ number_format($summary['opening_amount'], 2) }}</td>
            </tr>
            <tr>
                <td>(+) Ventas efectivo neto:</td>
                <td class="right">Q{{ number_format($summary['cash_net'], 2) }}</td>
            </tr>
            <tr>
                <td>(+) Ingresos menores:</td>
                <td class="right">Q{{ number_format($summary['ingresos_total'], 2) }}</td>
            </tr>
            <tr>
                <td>(-) Retiros / egresos:</td>
                <td class="right">Q{{ number_format($summary['retiros_total'], 2) }}</td>
            </tr>
            <tr>
                <td class="bold">(=) Efectivo esperado:</td>
                <td class="right bold">Q{{ number_format($summary['expected_cash'], 2) }}</td>
            </tr>
            <tr>
                <td class="bold">Efectivo contado:</td>
                <td class="right bold">
                    {{ $summary['counted_cash'] !== null ? 'Q' . number_format($summary['counted_cash'], 2) : 'Pendiente' }}
                </td>
            </tr>
            <tr>
                <td class="bold">Diferencia (Sobr./Falt.):</td>
                <td class="right bold" style="font-size: 13px;">
                    @if ($summary['difference'] !== null)
                        {{ $summary['difference'] >= 0 ? '+' : '' }}Q{{ number_format($summary['difference'], 2) }}
                    @else
                        -
                    @endif
                </td>
            </tr>
        </table>

        @if ($summary['movements']->isNotEmpty())
            <div class="divider"></div>
            <div class="bold center" style="font-size: 11px; margin-bottom: 3px;">DETALLE INGRESOS / RETIROS</div>
            <table>
                @foreach ($summary['movements'] as $mov)
                    <tr>
                        <td>
                            <span class="bold">{{ $mov->type === 'ingreso' ? '+' : '-' }}</span>
                            {{ $mov->reason }}
                            <div style="font-size: 9px; color: #475569;">
                                Por: {{ $mov->user?->name ?? 'Sistema' }}
                                ({{ '@' . ($mov->user?->username ?? '-') }})
                                @if ($mov->created_at)
                                    · {{ $mov->created_at->format('d/m H:i') }}
                                @endif
                            </div>
                        </td>
                        <td class="right">Q{{ number_format((float) $mov->amount, 2) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        @if ($cashSession->notes)
            <div class="divider"></div>
            <div style="font-size: 10px;">
                <span class="bold">Notas:</span> {{ $cashSession->notes }}
            </div>
        @endif

        <div class="divider"></div>

        <div class="signature-line">
            Firma del Cajero ({{ $cashSession->user?->name ?? 'Responsable' }})
        </div>
        <div class="signature-line">
            Firma Encargado / Auditoría
        </div>

        <div class="center" style="font-size: 10px; margin-top: 10px;">
            Impreso el {{ now()->format('d/m/Y H:i:s') }}
        </div>
    </div>

    <div class="actions">
        <button type="button" class="btn btn-print" onclick="window.print()">Imprimir Corte Z</button>
        <a href="{{ route('pos.cash-sessions.excel', $cashSession) }}" class="btn btn-excel">Descargar Excel</a>
        <a href="{{ url('/admin/cash-sessions') }}" class="btn btn-back">Volver a Turnos</a>
    </div>
</body>
</html>
