<?php

namespace App\Services\Fel;

use App\Contracts\FelProviderInterface;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Str;

class FakeFelProvider implements FelProviderInterface
{
    /**
     * Simula la certificación DTE ante la SAT en modo Sandbox/pruebas locales
     * sin necesidad de contar aún con credenciales de un certificador pago.
     */
    public function certifyOrder(Order $order, Invoice $invoice): array
    {
        $establishment = $order->branch?->fel_establishment_code ?: (string) $order->branch_id;
        $serie = 'AZUR' . str_pad($establishment, 2, '0', STR_PAD_LEFT);
        $numero = str_pad((string) $invoice->id, 10, '0', STR_PAD_LEFT);

        return [
            'uuid' => strtoupper((string) Str::uuid()),
            'serie' => $serie,
            'numero' => $numero,
            'certified_at' => now(),
            'xml_path' => null,
            'pdf_url' => null,
        ];
    }

    /**
     * Simula la anulación de un DTE certificado en el ambiente Sandbox.
     */
    public function cancelInvoice(Invoice $invoice, string $reason): array
    {
        return [
            'cancelled_at' => now(),
        ];
    }

    /**
     * Simula la emisión de una Nota de Crédito (NCRE) en Sandbox.
     */
    public function emitCreditNote(Invoice $originalInvoice, float $amount, string $reason): array
    {
        return [
            'uuid' => strtoupper((string) Str::uuid()),
            'serie' => 'NCRE' . substr((string) $originalInvoice->fel_serie, -2),
            'numero' => str_pad((string) random_int(1, 999999), 10, '0', STR_PAD_LEFT),
            'certified_at' => now(),
        ];
    }

    /**
     * Simula la consulta de NIT o DPI/CUI para pruebas rápidas en Caja (POS).
     */
    public function lookupNit(string $nitOrCui): array
    {
        $clean = strtoupper(str_replace(['-', ' '], '', trim($nitOrCui)));

        if ($clean === '' || $clean === 'CF' || $clean === 'C/F') {
            return [
                'found' => true,
                'nit' => 'CF',
                'name' => 'Consumidor Final',
                'address' => 'Ciudad',
            ];
        }

        $demoDirectory = [
            '12345678' => ['name' => 'Juan Carlos Pérez López', 'address' => 'Sumpango, Sacatepéquez'],
            '98765432' => ['name' => 'Clínica Médica San Rafael, S.A.', 'address' => 'Zona 10, Ciudad de Guatemala'],
            '55555555' => ['name' => 'María Fernanda Gómez', 'address' => 'Zona 1, Guatemala'],
        ];

        if (isset($demoDirectory[$clean])) {
            return [
                'found' => true,
                'nit' => $clean,
                'name' => $demoDirectory[$clean]['name'],
                'address' => $demoDirectory[$clean]['address'],
            ];
        }

        // Si el NIT/CUI tiene formato válido numérico/alfanumérico, devolvemos un placeholder en Sandbox.
        if (strlen($clean) >= 6) {
            return [
                'found' => true,
                'nit' => $clean,
                'name' => "Contribuyente Prueba ({$clean})",
                'address' => 'Ciudad',
            ];
        }

        return [
            'found' => false,
            'nit' => $clean,
            'name' => '',
            'address' => 'Ciudad',
        ];
    }
}
