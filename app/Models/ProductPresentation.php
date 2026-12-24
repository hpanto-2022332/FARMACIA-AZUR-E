<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPresentation extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'pack_type',
        'units_per_pack',
        'barcode',
        'price',
        'is_default_pos',
        'sell_online',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'units_per_pack' => 'integer',
            'price' => 'decimal:2',
            'is_default_pos' => 'boolean',
            'sell_online' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Producto maestro al que pertenece esta presentación de venta.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

