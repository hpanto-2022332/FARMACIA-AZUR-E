<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'channel',
        'branch_id',
        'customer_id',
        'cashier_id',
        'cash_session_id',
        'delivery_type',
        'customer_address_id',
        'payment_method',
        'order_status',
        'subtotal',
        'discount_id',
        'discount_name',
        'discount_amount',
        'delivery_fee',
        'total',
        'amount_received',
        'change_given',
        'prescription_image_path',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_given' => 'decimal:2',
        ];
    }

    /**
     * Descuento autorizado aplicado a la venta (null si no se aplicó).
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * Sucursal donde se procesó la venta o pedido.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Cliente asociado (null para ventas rápidas a Consumidor Final).
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Cajero que registró la venta en mostrador (POS).
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * Turno de caja asociado a la venta en mostrador.
     */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    /**
     * Dirección de envío para pedidos online con entrega a domicilio.
     */
    public function customerAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class);
    }

    /**
     * Detalle de productos y lotes descontados en la orden.
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Desglose de pagos (efectivo, tarjeta, transferencia o pago mixto).
     */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    /**
     * Factura electrónica FEL más reciente asociada a esta orden.
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->latestOfMany();
    }

    /**
     * Historial de documentos tributarios (FACT, FPEQ, NCRE) asociados a la orden.
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
