<?php

namespace App\Contracts;

use App\Models\Invoice;
use App\Models\Order;

interface FelProviderInterface
{
    /**
     * Certifica una orden ante el Certificador FEL / SAT y devuelve
     * ['uuid', 'serie', 'numero', 'certified_at', 'xml_path', 'pdf_url'].
     *
     * @return array{uuid: string, serie: string, numero: string, certified_at: \Carbon\CarbonInterface|string, xml_path: ?string, pdf_url: ?string}
     */
    public function certifyOrder(Order $order, Invoice $invoice): array;

    /**
     * Anula un DTE ya certificado ante el Certificador FEL / SAT.
     *
     * @return array{cancelled_at: \Carbon\CarbonInterface|string}
     */
    public function cancelInvoice(Invoice $invoice, string $reason): array;

    /**
     * Emite una Nota de Crédito (NCRE) por devolución parcial sobre una factura certificada.
     *
     * @return array{uuid: string, serie: string, numero: string, certified_at: \Carbon\CarbonInterface|string}
     */
    public function emitCreditNote(Invoice $originalInvoice, float $amount, string $reason): array;

    /**
     * Consulta un NIT o DPI/CUI en el padrón del certificador para autocompletar datos del receptor.
     *
     * @return array{found: bool, nit: string, name: string, address: string}
     */
    public function lookupNit(string $nitOrCui): array;
}
