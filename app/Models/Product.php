<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'laboratory_id',
        'sku',
        'barcode',
        'name',
        'slug',
        'active_ingredient',
        'base_unit_name',
        'description',
        'price',
        'image_path',
        'requires_prescription',
        'min_stock_alert',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'requires_prescription' => 'boolean',
            'min_stock_alert' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Categoría principal del producto.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Laboratorio fabricante del producto.
     */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    /**
     * Presentaciones vendibles (ej. Unidad, Blíster x10, Caja x100).
     */
    public function presentations(): HasMany
    {
        return $this->hasMany(ProductPresentation::class)->orderBy('units_per_pack');
    }

    /**
     * Lotes disponibles en inventario para este producto.
     */
    public function inventoryBatches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    /**
     * Calcula el stock disponible no vencido en unidades base en una sucursal
     * (o total global si branchId es null).
     */
    public function stockInBranch(?int $branchId = null): int
    {
        $query = $this->inventoryBatches()
            ->whereDate('expiration_date', '>=', now()->toDateString());

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return (int) $query->sum('quantity');
    }

    /**
     * Formatea una cantidad entera en unidades base desglosándola por las presentaciones
     * activas del producto (ej. "2 Caja x100, 3 Blíster x10 y 4 Pastilla (234 total)").
     */
    public function formatBaseUnits(int $totalUnits): string
    {
        $unitLabel = $this->base_unit_name ?: 'Unidad';

        if ($totalUnits <= 0) {
            return "0 {$unitLabel}";
        }

        $packPresentations = $this->presentations
            ->where('is_active', true)
            ->where('units_per_pack', '>', 1)
            ->sortByDesc('units_per_pack');

        if ($packPresentations->isEmpty()) {
            return "{$totalUnits} {$unitLabel}";
        }

        $remaining = $totalUnits;
        $parts = [];

        foreach ($packPresentations as $presentation) {
            if ($remaining >= $presentation->units_per_pack) {
                $count = intdiv($remaining, $presentation->units_per_pack);
                $remaining %= $presentation->units_per_pack;
                $parts[] = "{$count} {$presentation->name}";
            }
        }

        if ($remaining > 0) {
            $parts[] = "{$remaining} {$unitLabel}";
        }

        return implode(', ', $parts) . " ({$totalUnits} total)";
    }
}
