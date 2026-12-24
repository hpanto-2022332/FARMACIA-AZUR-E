<?php

namespace App\Services;

use App\Contracts\FelProviderInterface;
use App\Models\Invoice;
use App\Models\Order;
use Throwable;

class FelService
{
    public function __construct(
        protected FelProviderInterface $provider,
    ) {}

    /**
     * Consulta un NIT o DPI/CUI ante el Certificador para autocompletar nombre y dirección en Caja.
     *
     * @return array{found: bool, nit: string, name: string, address: string}
     */
    public function lookupNit(string $nitOrCui): array
    {
        return $this->provider->lookupNit($nitOrCui);
    }

    /**
     * Certifica una orden en FEL aplicando idempotencia y resiliencia:
     * si falla la SAT/internet, la venta NO se pierde y queda en estado 'failed' para reintentar.
     */
    public function certifyOrder(
        Order $order,
        ?string $receiverNit = null,
        ?string $receiverName = null,
        ?string $receiverAddress = null
    ): Invoice {
        $order->loadMissing(['branch', 'customer', 'items.product', 'items.presentation']);

        $idempotencyKey = "AZURE-ORD-{$order->id}";
        $dteType = in_array(config('fel.dte_type'), ['FACT', 'FPEQ'], true)
            ? config('fel.dte_type')
            : 'FACT';

        $total = round((float) $order->total, 2);

        // Régimen General (FACT): precio incluye 12% de IVA. Pequeño Contribuyente (FPEQ): sin IVA.
        if ($dteType === 'FACT') {
            $subtotal = round($total / 1.12, 2);
            $ivaAmount = round($total - $subtotal, 2);
        } else {
            $subtotal = $total;
            $ivaAmount = 0.00;
        }

        $nit = $this->normalizeNit($receiverNit ?: $order->customer?->nit ?: 'CF');

        $name = trim((string) ($receiverName ?: $order->customer?->name ?: 'Consumidor Final'));
        if ($name === '') {
            $name = $nit === 'CF' ? 'Consumidor Final' : "Contribuyente NIT {$nit}";
        }

        $address = trim((string) ($receiverAddress ?: 'Ciudad'));

        $invoice = Invoice::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'order_id' => $order->id,
                'branch_id' => $order->branch_id,
                'dte_type' => $dteType,
                'receiver_nit' => $nit,
                'receiver_name' => $name,
                'receiver_address' => $address,
                'subtotal' => $subtotal,
                'iva_amount' => $ivaAmount,
                'total' => $total,
                'fel_status' => 'pending',
            ]
        );

        // Si ya fue certificada previamente, devolvemos la existente sin duplicar DTE.
        if ($invoice->fel_status === 'certified') {
            return $invoice;
        }

        // Validación legal SAT Guatemala: CF solo permitido debajo de Q2,500.00.
        if ($this->exceedsCfLegalLimit($invoice->receiver_nit, $total)) {
            return $this->markCfLimitError($invoice);
        }

        return $this->sendToCertifier($order, $invoice);
    }

    /**
     * Reintenta certificar una factura que quedó en estado 'failed' o 'pending'.
     */
    public function retryCertification(
        Invoice $invoice,
        ?string $receiverNit = null,
        ?string $receiverName = null
    ): Invoice {
        if ($invoice->fel_status === 'certified') {
            return $invoice;
        }

        if ($receiverNit !== null) {
            $invoice->receiver_nit = $this->normalizeNit($receiverNit);
        } else {
            $invoice->receiver_nit = $this->normalizeNit($invoice->receiver_nit);
        }

        if ($receiverName !== null && trim($receiverName) !== '') {
            $invoice->receiver_name = trim($receiverName);
        }
        $invoice->save();

        if ($this->exceedsCfLegalLimit($invoice->receiver_nit, (float) $invoice->total)) {
            return $this->markCfLimitError($invoice);
        }

        $order = $invoice->order()->with(['branch', 'items.product', 'items.presentation'])->firstOrFail();

        return $this->sendToCertifier($order, $invoice);
    }

    /**
     * Anula un DTE certificado ante la SAT cuando se anula una venta.
     * Captura fallos del certificador para no abortar la anulación local con error 500.
     */
    public function cancelInvoice(Invoice $invoice, string $reason): Invoice
    {
        if ($invoice->fel_status !== 'certified') {
            return $invoice;
        }

        try {
            $result = $this->provider->cancelInvoice($invoice, $reason);

            $invoice->update([
                'fel_status' => 'cancelled',
                'cancelled_at' => $result['cancelled_at'] ?? now(),
                'cancellation_reason' => $reason,
                'fel_error_message' => null,
            ]);
        } catch (Throwable $exception) {
            $invoice->update([
                'cancellation_reason' => $reason,
                'fel_error_message' => 'Error al anular DTE ante SAT: ' . $exception->getMessage(),
            ]);
        }

        return $invoice->fresh();
    }

    protected function normalizeNit(?string $raw): string
    {
        $nit = strtoupper(trim((string) $raw));

        return ($nit === '' || $nit === 'C/F') ? 'CF' : $nit;
    }

    protected function exceedsCfLegalLimit(string $normalizedNit, float $total): bool
    {
        $cfMax = (float) config('fel.cf_max_amount', 2500.00);

        return $normalizedNit === 'CF' && $total >= $cfMax;
    }

    protected function markCfLimitError(Invoice $invoice): Invoice
    {
        $cfMax = (float) config('fel.cf_max_amount', 2500.00);

        $invoice->update([
            'fel_status' => 'failed',
            'fel_error_message' => 'Monto igual o superior a Q' . number_format($cfMax, 2) . ' requiere NIT o DPI/CUI (no permite CF).',
        ]);

        return $invoice->fresh();
    }

    protected function sendToCertifier(Order $order, Invoice $invoice): Invoice
    {
        try {
            $response = $this->provider->certifyOrder($order, $invoice);

            $invoice->update([
                'fel_uuid' => $response['uuid'],
                'fel_serie' => $response['serie'],
                'fel_numero' => $response['numero'],
                'fel_certified_at' => $response['certified_at'],
                'fel_xml_path' => $response['xml_path'] ?? null,
                'fel_pdf_url' => $response['pdf_url'] ?? null,
                'fel_status' => 'certified',
                'fel_error_message' => null,
            ]);
        } catch (Throwable $exception) {
            // La venta se conserva intacta; el error se guarda para reintentar luego.
            $invoice->update([
                'fel_status' => 'failed',
                'fel_error_message' => $exception->getMessage(),
            ]);
        }

        return $invoice->fresh();
    }
}
