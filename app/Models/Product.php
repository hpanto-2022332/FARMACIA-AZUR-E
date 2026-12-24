<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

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
        'pharmaceutical_form',
        'description',
        'therapeutic_use',
        'dosage_instructions',
        'shelf_location',
        'extra_attributes',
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
            'extra_attributes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Product $product): void {
            if ($product->wasChanged('shelf_location')) {
                $product->branchProducts()->update([
                    'shelf_location' => $product->shelf_location,
                ]);
            }
        });
    }

    /**
     * Formas farmacéuticas disponibles en la farmacia.
     *
     * @return array<string, string>
     */
    public static function pharmaceuticalForms(): array
    {
        return [
            'tableta' => 'Tabletas',
            'capsula' => 'Cápsulas',
            'polvo_sobre' => 'Polvo / Sobres',
            'jarabe' => 'Jarabe / Suspensión',
            'crema' => 'Crema / Ungüento',
            'inyectable' => 'Inyectable / Ampolla',
            'gotas' => 'Gotas',
            'otro' => 'Otro / Insumo médico',
        ];
    }

    /**
     * Devuelve la unidad base sugerida para cada forma farmacéutica.
     */
    public static function defaultBaseUnitForForm(?string $form): string
    {
        return match ($form) {
            'tableta' => 'Tableta',
            'capsula' => 'Cápsula',
            'polvo_sobre' => 'Sobre',
            'jarabe', 'gotas' => 'Frasco',
            'crema' => 'Tubo',
            'inyectable' => 'Ampolla',
            default => 'Unidad',
        };
    }

    /**
     * Genera las presentaciones de venta predeterminadas según la forma farmacéutica:
     * - Tableta / Cápsula: Unidad, Medio Blíster, Blíster y Caja
     * - Polvo / Sobres: Sobre (Unidad) y Caja
     *
     * @return array<int, array{name: string, units_per_pack: int, price: float, is_default_pos: bool, sell_online: bool, is_active: bool}>
     */
    public static function defaultPresentationsForForm(?string $form, float $unitPrice = 0.0): array
    {
        if (in_array($form, ['tableta', 'capsula'], true)) {
            $halfBlisterPrice = $unitPrice > 0 ? round($unitPrice * 5, 2) : 0.0;
            $blisterPrice = $unitPrice > 0 ? round($unitPrice * 10, 2) : 0.0;
            $boxPrice = $unitPrice > 0 ? round($unitPrice * 100, 2) : 0.0;

            return [
                ['name' => 'Unidad', 'units_per_pack' => 1, 'price' => $unitPrice, 'is_default_pos' => true, 'sell_online' => false, 'is_active' => true],
                ['name' => 'Medio Blíster', 'units_per_pack' => 5, 'price' => $halfBlisterPrice, 'is_default_pos' => false, 'sell_online' => false, 'is_active' => true],
                ['name' => 'Blíster', 'units_per_pack' => 10, 'price' => $blisterPrice, 'is_default_pos' => false, 'sell_online' => true, 'is_active' => true],
                ['name' => 'Caja', 'units_per_pack' => 100, 'price' => $boxPrice, 'is_default_pos' => false, 'sell_online' => true, 'is_active' => true],
            ];
        }

        if ($form === 'polvo_sobre') {
            $boxPrice = $unitPrice > 0 ? round($unitPrice * 12, 2) : 0.0;

            return [
                ['name' => 'Sobre (Unidad)', 'units_per_pack' => 1, 'price' => $unitPrice, 'is_default_pos' => true, 'sell_online' => false, 'is_active' => true],
                ['name' => 'Caja', 'units_per_pack' => 12, 'price' => $boxPrice, 'is_default_pos' => false, 'sell_online' => true, 'is_active' => true],
            ];
        }

        return [
            ['name' => 'Unidad', 'units_per_pack' => 1, 'price' => $unitPrice, 'is_default_pos' => true, 'sell_online' => true, 'is_active' => true],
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
     * Configuración e información específica del producto por sucursal.
     */
    public function branchProducts(): HasMany
    {
        return $this->hasMany(BranchProduct::class);
    }

    /**
     * Devuelve la ubicación en estantería del producto (sin anteponer nombres ni códigos de sucursal).
     */
    public function shelfLocationForBranch(?int $branchId = null): ?string
    {
        $branchProducts = $this->relationLoaded('branchProducts')
            ? $this->branchProducts
            : $this->branchProducts()->get();

        if ($branchId !== null) {
            $match = $branchProducts->firstWhere('branch_id', $branchId);
            $loc = trim((string) ($match?->shelf_location ?? ''));

            if ($loc !== '') {
                return $loc;
            }

            $productLoc = trim((string) ($this->shelf_location ?? ''));
            if ($productLoc !== '') {
                return $productLoc;
            }

            return $this->extractShelfLocationFromExtras(
                is_array($match?->extra_attributes) ? $match->extra_attributes : null
            ) ?? $this->extractShelfLocationFromExtras(
                is_array($this->extra_attributes) ? $this->extra_attributes : null
            );
        }

        $productLoc = trim((string) ($this->shelf_location ?? ''));
        if ($productLoc !== '') {
            return $productLoc;
        }

        $uniqueLocations = [];

        foreach ($branchProducts as $bp) {
            $loc = trim((string) ($bp->shelf_location ?? ''));
            if ($loc === '') {
                $loc = (string) ($this->extractShelfLocationFromExtras(
                    is_array($bp->extra_attributes) ? $bp->extra_attributes : null
                ) ?? '');
            }
            if ($loc === '') {
                continue;
            }

            $uniqueLocations[mb_strtolower($loc)] = $loc;
        }

        if (! empty($uniqueLocations)) {
            return implode(' / ', array_values($uniqueLocations));
        }

        return $this->extractShelfLocationFromExtras(
            is_array($this->extra_attributes) ? $this->extra_attributes : null
        );
    }

    /**
     * Respaldo para productos importados antes de mapear la columna de ubicación.
     *
     * @param  array<string, mixed>|null  $extras
     */
    protected function extractShelfLocationFromExtras(?array $extras): ?string
    {
        if (empty($extras)) {
            return null;
        }

        foreach ($extras as $key => $value) {
            $normKey = Str::ascii(mb_strtolower(trim((string) $key)));
            if (
                str_contains($normKey, 'ubicacion')
                || str_contains($normKey, 'estanteria')
                || str_contains($normKey, 'estante')
            ) {
                $trimmed = trim((string) $value);
                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
        }

        return null;
    }

    /**
     * Calcula el stock disponible no vencido en unidades base en una sucursal
     * (o total global si branchId es null).
     */
    public function stockInBranch(?int $branchId = null): int
    {
        $query = $this->inventoryBatches()
            ->where('expiration_date', '>=', now()->toDateString());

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
