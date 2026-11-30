<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'product_id',
        'batch_number',
        'expiration_date',
        'quantity',
        'cost_price',
    ];

    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'quantity' => 'integer',
            'cost_price' => 'decimal:4',
        ];
    }

    /**
     * Sucursal donde se encuentra físicamente este lote.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Producto al que pertenece este lote.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Historial de movimientos de Kardex asociados a este lote.
     */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /**
     * Ordena los lotes aplicando el principio FEFO (Primero en vencer, primero en salir).
     */
    public function scopeFefo(Builder $query): Builder
    {
        return $query->orderBy('expiration_date', 'asc');
    }
}

