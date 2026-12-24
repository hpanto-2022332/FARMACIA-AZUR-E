<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyClosing extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'branch_scope_key',
        'year',
        'month',
        'closed_by',
        'closed_at',
        'orders_count',
        'voided_orders_count',
        'fel_certified_count',
        'fel_cancelled_count',
        'fel_pending_count',
        'cash_sessions_count',
        'gross_sales',
        'voided_sales',
        'net_sales',
        'taxable_base',
        'iva_amount',
        'cash_sales',
        'card_sales',
        'transfer_sales',
        'cash_ingresos',
        'cash_retiros',
        'cash_difference_total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'closed_at' => 'datetime',
            'orders_count' => 'integer',
            'voided_orders_count' => 'integer',
            'fel_certified_count' => 'integer',
            'fel_cancelled_count' => 'integer',
            'fel_pending_count' => 'integer',
            'cash_sessions_count' => 'integer',
            'gross_sales' => 'decimal:2',
            'voided_sales' => 'decimal:2',
            'net_sales' => 'decimal:2',
            'taxable_base' => 'decimal:2',
            'iva_amount' => 'decimal:2',
            'cash_sales' => 'decimal:2',
            'card_sales' => 'decimal:2',
            'transfer_sales' => 'decimal:2',
            'cash_ingresos' => 'decimal:2',
            'cash_retiros' => 'decimal:2',
            'cash_difference_total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MonthlyClosing $closing): void {
            $closing->branch_scope_key = $closing->branch_id ? (int) $closing->branch_id : 0;
        });
    }

    /**
     * Sucursal del cierre mensual (null cuando es consolidado global).
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Administrador o encargado responsable que ejecutó el cierre mensual.
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
