<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'branch_id',
        'dte_type',
        'idempotency_key',
        'receiver_nit',
        'receiver_name',
        'receiver_address',
        'subtotal',
        'iva_amount',
        'total',
        'fel_uuid',
        'fel_serie',
        'fel_numero',
        'fel_certified_at',
        'fel_status',
        'fel_error_message',
        'fel_xml_path',
        'fel_pdf_url',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'iva_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'fel_certified_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Venta o pedido asociado a este Documento Tributario Electrónico (DTE).
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Sucursal (establecimiento SAT) emisora de la factura.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
