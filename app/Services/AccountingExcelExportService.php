<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\User;
use App\Support\XlsxWorkbookBuilder;
use Illuminate\Support\Collection;

class AccountingExcelExportService
{
    public function __construct(
        protected AccountingClosingService $closingService,
        protected CashSessionService $cashSessionService,
    ) {}

    /**
     * Genera el libro Excel (.xlsx) del Cierre Mensual Contable con 3 hojas y logotipo corporativo.
     */
    public function buildMonthlyAccountingWorkbook(int $year, int $month, ?int $branchId, User $generatedBy): string
    {
        $summary = $this->closingService->buildMonthlySummary($year, $month, $branchId);
        $sales = $this->closingService->getMonthlySalesRows($year, $month, $branchId);
        $sessions = $this->closingService->getMonthlyCashSessionsRows($year, $month, $branchId);

        $branchLabel = $branchId
            ? (Branch::query()->find($branchId)?->name ?? "Sucursal #{$branchId}")
            : 'Consolidado Global (Todas las Sucursales)';

        $monthLabel = "{$summary['month_name']} {$year}";
        $subtitle = "Período: {$monthLabel} | Alcance: {$branchLabel} | Generado por: {$generatedBy->name} (" . now()->format('d/m/Y H:i') . ')';

        $xlsx = (new XlsxWorkbookBuilder())
            ->setLogoPath(public_path('images/logo-excel.png'));

        $this->buildMonthlySummarySheet($xlsx, $summary, $branchLabel, $monthLabel, $subtitle);
        $this->buildSalesLedgerSheet($xlsx, $sales, $monthLabel, $subtitle);
        $this->buildCashSessionsSheet($xlsx, $sessions, $monthLabel, $subtitle);

        return $xlsx->saveToTempFile('azur_cierre_mensual_');
    }

    /**
     * Genera el libro Excel (.xlsx) de Corte Z para un turno de caja individual con logotipo corporativo.
     */
    public function buildCashSessionCorteZWorkbook(CashSession $session, User $generatedBy): string
    {
        $session->loadMissing(['branch', 'user', 'movements']);
        $summary = $this->cashSessionService->buildSessionSummary($session);

        $orders = Order::query()
            ->with(['invoice', 'payments', 'customer'])
            ->where('cash_session_id', $session->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $branchName = $session->branch?->name ?? 'Sucursal';
        $cashierName = $session->user?->name ?? 'Cajero';
        $subtitle = "Sucursal: {$branchName} | Cajero: {$cashierName} | Apertura: "
            . ($session->opened_at?->format('d/m/Y H:i') ?? '-')
            . ' | Generado: ' . now()->format('d/m/Y H:i');

        $xlsx = (new XlsxWorkbookBuilder())
            ->setLogoPath(public_path('images/logo-excel.png'));

        // Hoja 1: Resumen Corte Z y Movimientos de Caja
        $s1 = $xlsx->addSheet("Corte Z Turno {$session->id}");
        $xlsx->setColumnWidths($s1, [
            1 => 22,
            2 => 18,
            3 => 16,
            4 => 34,
            5 => 32,
        ]);
        $xlsx->applyBrandHeader(
            $s1,
            "CORTE Z DE CAJA — TURNO #{$session->id}",
            $subtitle,
            5
        );

        $row = 6;
        $xlsx->mergeCells($s1, "A{$row}:B{$row}");
        $xlsx->setCellString($s1, $row, 1, 'CONCILIACIÓN DE EFECTIVO Y VENTAS', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        $xlsx->setCellString($s1, $row, 2, '', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        $row++;

        $metrics = [
            ['Estado del turno', strtoupper($session->status), false, XlsxWorkbookBuilder::STYLE_BOLD],
            ['Fecha/hora cierre', $session->closed_at?->format('d/m/Y H:i') ?? 'En curso', false, XlsxWorkbookBuilder::STYLE_NORMAL],
            ['Ventas completadas', (int) $summary['orders_count'], false, XlsxWorkbookBuilder::STYLE_CENTER],
            ['Ventas anuladas', (int) $summary['voided_orders_count'], false, XlsxWorkbookBuilder::STYLE_CENTER],
            ['Descuentos otorgados', (float) ($summary['discounts_total'] ?? 0), true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Fondo inicial en caja', (float) $summary['opening_amount'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Ventas netas en efectivo (recibido - vuelto)', (float) $summary['cash_net'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Ventas con Tarjeta POS', (float) $summary['card_sales'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Ventas por Transferencia', (float) $summary['transfer_sales'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['TOTAL VENTAS NETAS DEL TURNO', (float) $summary['net_sales'], true, XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY],
            ['Ingresos adicionales de caja (+)', (float) $summary['ingresos_total'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Retiros / egresos menores (-)', (float) $summary['retiros_total'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Efectivo esperado en gaveta', (float) $summary['expected_cash'], true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['Efectivo físico contado (Arqueo ciego)', (float) ($summary['counted_cash'] ?? 0), true, XlsxWorkbookBuilder::STYLE_CURRENCY],
            [
                'Diferencia (Sobrante / Faltante)',
                (float) ($summary['difference'] ?? 0),
                true,
                ($summary['difference'] ?? 0) < 0
                    ? XlsxWorkbookBuilder::STYLE_DANGER_CURRENCY
                    : XlsxWorkbookBuilder::STYLE_SUCCESS_CURRENCY,
            ],
        ];

        foreach ($metrics as [$label, $val, $isCurrency, $style]) {
            $xlsx->setCellString($s1, $row, 1, $label, XlsxWorkbookBuilder::STYLE_BOLD);
            if ($isCurrency || is_int($val)) {
                $xlsx->setCellNumber($s1, $row, 2, $val, $style);
            } else {
                $xlsx->setCellString($s1, $row, 2, (string) $val, $style);
            }
            $row++;
        }

        // Movimientos menores del turno
        $row += 1;
        $xlsx->mergeCells($s1, "A{$row}:E{$row}");
        $xlsx->setCellString($s1, $row, 1, 'MOVIMIENTOS MENORES DE GAVETA (INGRESOS / RETIROS)', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        for ($c = 2; $c <= 5; $c++) {
            $xlsx->setCellString($s1, $row, $c, '', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        }
        $row++;

        $movHeaders = ['Fecha / Hora', 'Tipo', 'Monto (Q)', 'Motivo', 'Realizado por (Usuario)'];
        $xlsx->setRowHeight($s1, $row, 22);
        foreach ($movHeaders as $idx => $h) {
            $xlsx->setCellString($s1, $row, $idx + 1, $h, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }
        $row++;

        if ($summary['movements']->isEmpty()) {
            $xlsx->mergeCells($s1, "A{$row}:E{$row}");
            $xlsx->setCellString($s1, $row, 1, 'Sin ingresos ni retiros menores registrados en este turno.', XlsxWorkbookBuilder::STYLE_META);
        } else {
            foreach ($summary['movements'] as $i => $mov) {
                $zebra = ($i % 2 === 1);
                $textStyle = $zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
                $currStyle = $zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;
                $authorLabel = $mov->user
                    ? trim($mov->user->name . ' (@' . ($mov->user->username ?: '-') . ')')
                    : 'Sistema';

                $xlsx->setCellString($s1, $row, 1, $mov->created_at?->format('d/m/Y H:i') ?? '-', $textStyle);
                $xlsx->setCellString($s1, $row, 2, strtoupper($mov->type), $textStyle);
                $xlsx->setCellNumber($s1, $row, 3, (float) $mov->amount, $currStyle);
                $xlsx->setCellString($s1, $row, 4, (string) $mov->reason, $textStyle);
                $xlsx->setCellString($s1, $row, 5, $authorLabel, $textStyle);
                $row++;
            }
        }

        // Hoja 2: Ventas del Turno
        $s2 = $xlsx->addSheet('Ventas del Turno');
        $xlsx->setColumnWidths($s2, [
            1 => 18,
            2 => 18,
            3 => 16,
            4 => 28,
            5 => 18,
            6 => 20,
            7 => 16,
            8 => 14,
        ]);
        $xlsx->applyBrandHeader($s2, "DETALLE DE VENTAS — TURNO #{$session->id}", $subtitle, 8);

        $hRow = 6;
        $xlsx->setRowHeight($s2, $hRow, 24);
        foreach (['Fecha / Hora', 'No. Orden', 'NIT', 'Receptor', 'Pago', 'FEL Serie-Número', 'Total (Q)', 'Estado'] as $idx => $h) {
            $xlsx->setCellString($s2, $hRow, $idx + 1, $h, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $r = 7;
        $firstDataRow = $r;
        $sumTotal = 0.0;

        foreach ($orders as $idx => $order) {
            $zebra = ($idx % 2 === 1);
            $textStyle = $order->order_status === 'anulado'
                ? XlsxWorkbookBuilder::STYLE_DANGER_TEXT
                : ($zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL);
            $currStyle = $order->order_status === 'anulado'
                ? XlsxWorkbookBuilder::STYLE_DANGER_CURRENCY
                : ($zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY);

            $inv = $order->invoice;
            $felNumber = ($inv && $inv->fel_serie && $inv->fel_numero)
                ? "{$inv->fel_serie}-{$inv->fel_numero}"
                : ($inv?->fel_status ?? 'Sin DTE');

            $xlsx->setCellString($s2, $r, 1, $order->created_at?->format('d/m/Y H:i') ?? '-', $textStyle);
            $xlsx->setCellString($s2, $r, 2, $order->order_number, $textStyle);
            $xlsx->setCellString($s2, $r, 3, $inv?->receiver_nit ?? ($order->customer?->nit ?? 'CF'), $textStyle);
            $xlsx->setCellString($s2, $r, 4, $inv?->receiver_name ?? ($order->customer?->name ?? 'Consumidor Final'), $textStyle);
            $xlsx->setCellString($s2, $r, 5, strtoupper(str_replace('_', ' ', (string) $order->payment_method)), $textStyle);
            $xlsx->setCellString($s2, $r, 6, $felNumber, $textStyle);
            $xlsx->setCellNumber($s2, $r, 7, (float) $order->total, $currStyle);
            $xlsx->setCellString($s2, $r, 8, strtoupper($order->order_status), $textStyle);

            $sumTotal += (float) $order->total;
            $r++;
        }

        $lastDataRow = $r - 1;
        $xlsx->setCellString($s2, $r, 6, 'TOTAL BRUTO TURNO:', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        if ($lastDataRow >= $firstDataRow) {
            $xlsx->setCellFormula($s2, $r, 7, "SUM(G{$firstDataRow}:G{$lastDataRow})", round($sumTotal, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
        } else {
            $xlsx->setCellNumber($s2, $r, 7, 0.0, XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
        }

        return $xlsx->saveToTempFile("azur_corte_z_{$session->id}_");
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    protected function buildMonthlySummarySheet(
        XlsxWorkbookBuilder $xlsx,
        array $summary,
        string $branchLabel,
        string $monthLabel,
        string $subtitle
    ): void {
        $s = $xlsx->addSheet('Resumen Contable');
        $xlsx->setColumnWidths($s, [
            1 => 36,
            2 => 22,
            3 => 20,
            4 => 30,
        ]);

        $xlsx->applyBrandHeader(
            $s,
            "CIERRE CONTABLE MENSUAL — {$monthLabel}",
            $subtitle,
            4
        );

        $closingStatus = $summary['existing_closing']
            ? 'CERRADO OFICIALMENTE el ' . $summary['existing_closing']->closed_at?->format('d/m/Y H:i')
                . ' por ' . ($summary['existing_closing']->closedBy?->name ?? 'Usuario')
            : 'ABIERTO / PRELIMINAR (pendiente de cierre formal)';

        $row = 6;
        $xlsx->mergeCells($s, "A{$row}:D{$row}");
        $xlsx->setCellString($s, $row, 1, "1. RESUMEN FISCAL Y DE VENTAS ({$branchLabel})", XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        for ($c = 2; $c <= 4; $c++) {
            $xlsx->setCellString($s, $row, $c, '', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        }
        $row++;

        $xlsx->setCellString($s, $row, 1, 'Estado del período contable', XlsxWorkbookBuilder::STYLE_BOLD);
        $xlsx->mergeCells($s, "B{$row}:D{$row}");
        $xlsx->setCellString($s, $row, 2, $closingStatus, XlsxWorkbookBuilder::STYLE_BOLD);
        $row += 2;

        $rowsSales = [
            ['Ventas Brutas Facturadas', (float) $summary['gross_sales'], XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['(-) Descuentos Otorgados', (float) ($summary['discounts_total'] ?? 0), XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['(-) Ventas Anuladas', (float) $summary['voided_sales'], XlsxWorkbookBuilder::STYLE_DANGER_CURRENCY],
            ['(=) Ventas Netas del Período', (float) $summary['net_sales'], XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY],
            ['Base Imponible (Subtotal sin IVA 12%)', (float) $summary['taxable_base'], XlsxWorkbookBuilder::STYLE_CURRENCY],
            ['IVA Débito Fiscal (12% Guatemala)', (float) $summary['iva_amount'], XlsxWorkbookBuilder::STYLE_CURRENCY],
        ];

        $xlsx->setCellString($s, $row, 1, 'Concepto Contable', XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        $xlsx->setCellString($s, $row, 2, 'Monto (Q)', XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        $xlsx->setCellString($s, $row, 3, 'Indicador DTE / Órdenes', XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        $xlsx->setCellString($s, $row, 4, 'Cantidad', XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        $row++;

        $indicators = [
            ['Órdenes completadas', (int) $summary['orders_count']],
            ['Órdenes anuladas', (int) $summary['voided_orders_count']],
            ['Facturas FEL Certificadas SAT', (int) $summary['fel_certified_count']],
            ['Facturas FEL Anuladas SAT', (int) $summary['fel_cancelled_count']],
            ['FEL Pendientes / Fallidas', (int) $summary['fel_pending_count']],
        ];

        foreach ($rowsSales as $idx => [$label, $amount, $style]) {
            $xlsx->setCellString($s, $row, 1, $label, XlsxWorkbookBuilder::STYLE_BOLD);
            $xlsx->setCellNumber($s, $row, 2, $amount, $style);
            if (isset($indicators[$idx])) {
                $xlsx->setCellString($s, $row, 3, $indicators[$idx][0], XlsxWorkbookBuilder::STYLE_NORMAL);
                $xlsx->setCellNumber($s, $row, 4, $indicators[$idx][1], XlsxWorkbookBuilder::STYLE_CENTER);
            }
            $row++;
        }

        $row++;
        $xlsx->mergeCells($s, "A{$row}:D{$row}");
        $xlsx->setCellString($s, $row, 1, '2. CONCILIACIÓN POR MÉTODO DE PAGO Y CAJAS', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        for ($c = 2; $c <= 4; $c++) {
            $xlsx->setCellString($s, $row, $c, '', XlsxWorkbookBuilder::STYLE_SECTION_HEADER);
        }
        $row++;

        $paymentRows = [
            ['Efectivo Neto Recibido (Cobrado - Vueltos)', (float) $summary['cash_sales'], 'Turnos Cerrados en el mes', (int) $summary['cash_sessions_count']],
            ['Tarjeta POS (Visa / Mastercard / Débito)', (float) $summary['card_sales'], 'Turnos Aún Abiertos', (int) $summary['open_sessions_count']],
            ['Transferencia Bancaria', (float) $summary['transfer_sales'], 'Ingresos Menores de Caja (+)', (float) $summary['cash_ingresos']],
            ['TOTAL CONCILIADO MÉTODOS DE PAGO', (float) ($summary['cash_sales'] + $summary['card_sales'] + $summary['transfer_sales']), 'Retiros Menores de Caja (-)', (float) $summary['cash_retiros']],
        ];

        foreach ($paymentRows as $idx => [$pLabel, $pAmount, $cLabel, $cVal]) {
            $isTotal = ($idx === count($paymentRows) - 1);
            $xlsx->setCellString($s, $row, 1, $pLabel, $isTotal ? XlsxWorkbookBuilder::STYLE_TOTAL_TEXT : XlsxWorkbookBuilder::STYLE_BOLD);
            $xlsx->setCellNumber($s, $row, 2, $pAmount, $isTotal ? XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY);
            $xlsx->setCellString($s, $row, 3, $cLabel, XlsxWorkbookBuilder::STYLE_NORMAL);
            if (is_int($cVal)) {
                $xlsx->setCellNumber($s, $row, 4, $cVal, XlsxWorkbookBuilder::STYLE_CENTER);
            } else {
                $xlsx->setCellNumber($s, $row, 4, $cVal, XlsxWorkbookBuilder::STYLE_CURRENCY);
            }
            $row++;
        }

        $xlsx->setCellString($s, $row, 3, 'Diferencia Acumulada Arqueos (Sobrante/Faltante)', XlsxWorkbookBuilder::STYLE_BOLD);
        $diff = (float) $summary['cash_difference_total'];
        $xlsx->setCellNumber(
            $s,
            $row,
            4,
            $diff,
            $diff < 0 ? XlsxWorkbookBuilder::STYLE_DANGER_CURRENCY : XlsxWorkbookBuilder::STYLE_SUCCESS_CURRENCY
        );
    }

    /**
     * @param  Collection<int, Order>  $sales
     */
    protected function buildSalesLedgerSheet(XlsxWorkbookBuilder $xlsx, Collection $sales, string $monthLabel, string $subtitle): void
    {
        $s = $xlsx->addSheet('Libro de Ventas FEL');
        $xlsx->setColumnWidths($s, [
            1 => 17, // Fecha
            2 => 16, // Orden
            3 => 22, // Sucursal
            4 => 10, // Estab
            5 => 9,  // DTE
            6 => 14, // Serie
            7 => 16, // Numero
            8 => 36, // UUID
            9 => 14, // NIT
            10 => 28, // Receptor
            11 => 13, // Estado
            12 => 14, // Base
            13 => 13, // IVA
            14 => 14, // Total
            15 => 16, // Pago
            16 => 22, // Cajero
        ]);

        $xlsx->applyBrandHeader($s, "LIBRO DE VENTAS Y FACTURACIÓN FEL — {$monthLabel}", $subtitle, 16);

        $headers = [
            'Fecha / Hora',
            'No. Orden',
            'Sucursal',
            'Estab.',
            'DTE',
            'Serie FEL',
            'Número DTE',
            'UUID Autorización SAT',
            'NIT Receptor',
            'Nombre Receptor',
            'Estado',
            'Base sin IVA',
            'IVA (12%)',
            'Total (Q)',
            'Forma de Pago',
            'Cajero',
        ];

        $hRow = 6;
        $xlsx->setRowHeight($s, $hRow, 24);
        foreach ($headers as $idx => $h) {
            $xlsx->setCellString($s, $hRow, $idx + 1, $h, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $r = 7;
        $firstDataRow = $r;
        $sumBase = 0.0;
        $sumIva = 0.0;
        $sumTotal = 0.0;

        foreach ($sales as $idx => $order) {
            $inv = $order->invoice;
            $isVoided = $order->order_status === 'anulado' || ($inv && $inv->fel_status === 'cancelled');
            $zebra = ($idx % 2 === 1);

            $textStyle = $isVoided
                ? XlsxWorkbookBuilder::STYLE_DANGER_TEXT
                : ($zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL);
            $currStyle = $isVoided
                ? XlsxWorkbookBuilder::STYLE_DANGER_CURRENCY
                : ($zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY);

            $total = $isVoided ? 0.0 : round((float) $order->total, 2);
            $base = $isVoided
                ? 0.0
                : ($inv && (float) $inv->subtotal > 0 ? round((float) $inv->subtotal, 2) : round($total / 1.12, 2));
            $iva = $isVoided
                ? 0.0
                : ($inv && (float) $inv->iva_amount > 0 ? round((float) $inv->iva_amount, 2) : round($total - $base, 2));

            $xlsx->setCellString($s, $r, 1, $order->created_at?->format('d/m/Y H:i') ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 2, $order->order_number, $textStyle);
            $xlsx->setCellString($s, $r, 3, $order->branch?->name ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 4, $order->branch?->fel_establishment_code ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 5, $inv?->dte_type ?? 'N/A', $textStyle);
            $xlsx->setCellString($s, $r, 6, $inv?->fel_serie ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 7, $inv?->fel_numero ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 8, $inv?->fel_uuid ?? ($inv?->fel_status ?? 'Sin certificar'), $textStyle);
            $xlsx->setCellString($s, $r, 9, $inv?->receiver_nit ?? ($order->customer?->nit ?? 'CF'), $textStyle);
            $xlsx->setCellString($s, $r, 10, $inv?->receiver_name ?? ($order->customer?->name ?? 'Consumidor Final'), $textStyle);
            $xlsx->setCellString($s, $r, 11, $isVoided ? 'ANULADA' : 'VIGENTE', $textStyle);
            $xlsx->setCellNumber($s, $r, 12, $base, $currStyle);
            $xlsx->setCellNumber($s, $r, 13, $iva, $currStyle);
            $xlsx->setCellNumber($s, $r, 14, $total, $currStyle);
            $xlsx->setCellString($s, $r, 15, strtoupper(str_replace('_', ' ', (string) $order->payment_method)), $textStyle);
            $xlsx->setCellString($s, $r, 16, $order->cashier?->name ?? 'Sistema', $textStyle);

            $sumBase += $base;
            $sumIva += $iva;
            $sumTotal += $total;
            $r++;
        }

        $lastDataRow = $r - 1;
        $xlsx->setCellString($s, $r, 11, 'TOTALES NETOS:', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        if ($lastDataRow >= $firstDataRow) {
            $xlsx->setCellFormula($s, $r, 12, "SUM(L{$firstDataRow}:L{$lastDataRow})", round($sumBase, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 13, "SUM(M{$firstDataRow}:M{$lastDataRow})", round($sumIva, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 14, "SUM(N{$firstDataRow}:N{$lastDataRow})", round($sumTotal, 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
        } else {
            $xlsx->setCellNumber($s, $r, 12, 0.0, XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellNumber($s, $r, 13, 0.0, XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellNumber($s, $r, 14, 0.0, XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
        }
    }

    /**
     * @param  Collection<int, array{session: CashSession, summary: array<string, mixed>}>  $sessions
     */
    protected function buildCashSessionsSheet(XlsxWorkbookBuilder $xlsx, Collection $sessions, string $monthLabel, string $subtitle): void
    {
        $s = $xlsx->addSheet('Cortes de Caja');
        $xlsx->setColumnWidths($s, [
            1 => 10, // #Turno
            2 => 22, // Sucursal
            3 => 22, // Cajero
            4 => 17, // Apertura
            5 => 17, // Cierre
            6 => 11, // Estado
            7 => 14, // Fondo
            8 => 16, // Efectivo Neto
            9 => 14, // Tarjeta
            10 => 15, // Transferencia
            11 => 13, // Ingresos
            12 => 13, // Retiros
            13 => 15, // Esperado
            14 => 15, // Contado
            15 => 15, // Diferencia
            16 => 46, // Detalle retiros / responsables
        ]);

        $xlsx->applyBrandHeader($s, "REPORTE DE CORTES Y ARQUEOS DE CAJA — {$monthLabel}", $subtitle, 16);

        $headers = [
            '#Turno',
            'Sucursal',
            'Cajero',
            'Apertura',
            'Cierre',
            'Estado',
            'Fondo Inicial',
            'Efectivo Neto',
            'Tarjeta POS',
            'Transferencia',
            'Ingresos (+)',
            'Retiros (-)',
            'Esperado (Q)',
            'Contado (Q)',
            'Diferencia (Q)',
            'Detalle Retiros / Responsables',
        ];

        $hRow = 6;
        $xlsx->setRowHeight($s, $hRow, 24);
        foreach ($headers as $idx => $h) {
            $xlsx->setCellString($s, $hRow, $idx + 1, $h, XlsxWorkbookBuilder::STYLE_TABLE_HEADER);
        }

        $r = 7;
        $firstDataRow = $r;
        $totals = ['cash' => 0.0, 'card' => 0.0, 'transfer' => 0.0, 'ing' => 0.0, 'ret' => 0.0, 'diff' => 0.0];

        foreach ($sessions as $idx => $entry) {
            /** @var CashSession $session */
            $session = $entry['session'];
            $sum = $entry['summary'];
            $zebra = ($idx % 2 === 1);

            $textStyle = $zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_TEXT : XlsxWorkbookBuilder::STYLE_NORMAL;
            $currStyle = $zebra ? XlsxWorkbookBuilder::STYLE_ZEBRA_CURRENCY : XlsxWorkbookBuilder::STYLE_CURRENCY;
            $diff = (float) ($sum['difference'] ?? 0);

            $xlsx->setCellNumber($s, $r, 1, (int) $session->id, XlsxWorkbookBuilder::STYLE_CENTER);
            $xlsx->setCellString($s, $r, 2, $session->branch?->name ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 3, $session->user?->name ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 4, $session->opened_at?->format('d/m/Y H:i') ?? '-', $textStyle);
            $xlsx->setCellString($s, $r, 5, $session->closed_at?->format('d/m/Y H:i') ?? 'En curso', $textStyle);
            $xlsx->setCellString($s, $r, 6, strtoupper($session->status), $textStyle);
            $xlsx->setCellNumber($s, $r, 7, (float) $sum['opening_amount'], $currStyle);
            $xlsx->setCellNumber($s, $r, 8, (float) $sum['cash_net'], $currStyle);
            $xlsx->setCellNumber($s, $r, 9, (float) $sum['card_sales'], $currStyle);
            $xlsx->setCellNumber($s, $r, 10, (float) $sum['transfer_sales'], $currStyle);
            $xlsx->setCellNumber($s, $r, 11, (float) $sum['ingresos_total'], $currStyle);
            $xlsx->setCellNumber($s, $r, 12, (float) $sum['retiros_total'], $currStyle);
            $xlsx->setCellNumber($s, $r, 13, (float) $sum['expected_cash'], $currStyle);
            $xlsx->setCellNumber($s, $r, 14, (float) ($sum['counted_cash'] ?? 0), $currStyle);
            $xlsx->setCellNumber(
                $s,
                $r,
                15,
                $diff,
                $diff < 0 ? XlsxWorkbookBuilder::STYLE_DANGER_CURRENCY : XlsxWorkbookBuilder::STYLE_SUCCESS_CURRENCY
            );

            $retirosDetail = collect($sum['movements'] ?? [])
                ->where('type', 'retiro')
                ->map(function ($mov): string {
                    $who = $mov->user
                        ? ($mov->user->name . ' · @' . ($mov->user->username ?: '-'))
                        : 'Sistema';

                    return '-Q' . number_format((float) $mov->amount, 2) . " {$mov->reason} ({$who})";
                })
                ->implode(' | ');
            $xlsx->setCellString($s, $r, 16, $retirosDetail !== '' ? $retirosDetail : 'Sin retiros', $textStyle);

            $totals['cash'] += (float) $sum['cash_net'];
            $totals['card'] += (float) $sum['card_sales'];
            $totals['transfer'] += (float) $sum['transfer_sales'];
            $totals['ing'] += (float) $sum['ingresos_total'];
            $totals['ret'] += (float) $sum['retiros_total'];
            $totals['diff'] += $diff;
            $r++;
        }

        $lastDataRow = $r - 1;
        $xlsx->setCellString($s, $r, 7, 'TOTALES:', XlsxWorkbookBuilder::STYLE_TOTAL_TEXT);
        if ($lastDataRow >= $firstDataRow) {
            $xlsx->setCellFormula($s, $r, 8, "SUM(H{$firstDataRow}:H{$lastDataRow})", round($totals['cash'], 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 9, "SUM(I{$firstDataRow}:I{$lastDataRow})", round($totals['card'], 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 10, "SUM(J{$firstDataRow}:J{$lastDataRow})", round($totals['transfer'], 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 11, "SUM(K{$firstDataRow}:K{$lastDataRow})", round($totals['ing'], 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 12, "SUM(L{$firstDataRow}:L{$lastDataRow})", round($totals['ret'], 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
            $xlsx->setCellFormula($s, $r, 15, "SUM(O{$firstDataRow}:O{$lastDataRow})", round($totals['diff'], 2), XlsxWorkbookBuilder::STYLE_TOTAL_CURRENCY);
        }
    }
}
