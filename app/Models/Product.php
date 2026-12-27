<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        'units_per_blister',
        'blisters_per_box',
        'units_per_box',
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
        'alert_quantity',
        'alert_unit',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'requires_prescription' => 'boolean',
            'min_stock_alert' => 'integer',
            'units_per_blister' => 'integer',
            'blisters_per_box' => 'integer',
            'units_per_box' => 'integer',
            'alert_quantity' => 'integer',
            'is_active' => 'boolean',
            'extra_attributes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            // Anti-tontos: si no ingresan SKU o slug, se generan solos sin marcar error.
            if (trim((string) $product->sku) === '') {
                $candidate = 'MED-' . strtoupper(Str::random(6));
                while (static::query()->where('sku', $candidate)->exists()) {
                    $candidate = 'MED-' . strtoupper(Str::random(6));
                }
                $product->sku = $candidate;
            }

            if (trim((string) $product->slug) === '') {
                $base = Str::slug((string) ($product->name ?: $product->sku)) ?: 'producto';
                $slug = $base;
                while (static::query()->where('slug', $slug)->when($product->exists, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
                    $slug = $base . '-' . Str::lower(Str::random(4));
                }
                $product->slug = $slug;
            }

            // Si NO son tabletas/cápsulas, jamás se guardan blísters.
            if (! static::usesBlisters($product->pharmaceutical_form)) {
                $product->units_per_blister = null;
                $product->blisters_per_box = null;

                if ($product->alert_unit === 'blister') {
                    $product->alert_unit = 'unidad';
                }
            }

            // Caja = unidades por blíster x blísters por caja (cuando ambos están definidos).
            if ((int) $product->units_per_blister > 0 && (int) $product->blisters_per_box > 0) {
                $product->units_per_box = (int) $product->units_per_blister * (int) $product->blisters_per_box;
            }

            // La alerta parametrizable (ej. 1 Caja) se convierte siempre a unidades base en min_stock_alert.
            if ($product->alert_quantity !== null && $product->alert_unit) {
                $product->min_stock_alert = max(0, (int) $product->alert_quantity) * $product->unitsForPackType((string) $product->alert_unit);
            }
        });

        static::saved(function (Product $product): void {
            if ($product->wasChanged('shelf_location')) {
                $product->branchProducts()->update([
                    'shelf_location' => $product->shelf_location,
                ]);
            }

            // Si cambió el empaque, actualiza las unidades de las presentaciones estándar existentes.
            if ($product->wasChanged(['units_per_blister', 'blisters_per_box', 'units_per_box'])) {
                $product->syncStandardPresentationUnits();
            }
        });
    }

    /**
     * Tipos de empaque disponibles para presentaciones y alertas.
     *
     * @return array<string, string>
     */
    public static function packTypes(): array
    {
        return [
            'unidad' => 'Unidad / Sobre',
            'medio_blister' => 'Medio Blíster',
            'blister' => 'Blíster',
            'caja' => 'Caja',
            'otro' => 'Otro (manual)',
        ];
    }

    /**
     * Opciones de la unidad usada en la alerta de stock bajo.
     *
     * @return array<string, string>
     */
    public static function alertUnits(): array
    {
        return [
            'unidad' => 'Unidades (pastillas / sobres)',
            'blister' => 'Blísters',
            'caja' => 'Cajas',
        ];
    }

    /**
     * Unidades base que contiene un tipo de empaque para este producto.
     */
    public function unitsForPackType(string $packType): int
    {
        $fromPresentation = function (string $type): int {
            if (! $this->exists) {
                return 0;
            }

            $pres = $this->relationLoaded('presentations')
                ? $this->presentations->firstWhere('pack_type', $type)
                : $this->presentations()->where('pack_type', $type)->first();

            return (int) ($pres?->units_per_pack ?? 0);
        };

        return match ($packType) {
            'blister' => max(1, (int) ($this->units_per_blister ?: $fromPresentation('blister'))),
            'medio_blister' => max(1, intdiv((int) ($this->units_per_blister ?: $fromPresentation('blister')), 2)),
            'caja' => max(1, (int) ($this->units_per_box ?: $fromPresentation('caja'))),
            default => 1,
        };
    }

    /**
     * Descompone una cantidad en unidades base en cajas, blísters sueltos y unidades sueltas.
     *
     * @return array{boxes: int, blisters: int, units: int}
     */
    public function decomposeBaseUnits(int $baseUnits): array
    {
        $remaining = max(0, $baseUnits);
        $boxes = 0;
        $blisters = 0;

        $perBox = (int) $this->units_per_box;
        if ($perBox > 1) {
            $boxes = intdiv($remaining, $perBox);
            $remaining %= $perBox;
        }

        $perBlister = static::usesBlisters($this->pharmaceutical_form) ? (int) $this->units_per_blister : 0;
        if ($perBlister > 1) {
            $blisters = intdiv($remaining, $perBlister);
            $remaining %= $perBlister;
        }

        return [
            'boxes' => $boxes,
            'blisters' => $blisters,
            'units' => $remaining,
        ];
    }

    /**
     * Actualiza units_per_pack de las presentaciones tipificadas según el empaque del producto
     * (no crea ni borra presentaciones y respeta los precios).
     */
    public function syncStandardPresentationUnits(): void
    {
        foreach (['blister', 'medio_blister', 'caja'] as $type) {
            $units = match ($type) {
                'blister' => (int) $this->units_per_blister,
                'medio_blister' => intdiv((int) $this->units_per_blister, 2),
                'caja' => (int) $this->units_per_box,
            };

            if ($units > 0) {
                $this->presentations()
                    ->where('pack_type', $type)
                    ->update(['units_per_pack' => $units]);
            }
        }
    }

    /**
     * Construye las presentaciones sugeridas a partir del empaque definido, conservando
     * los precios y códigos de barras ya capturados para cada tipo.
     *
     * @param  array<int|string, array<string, mixed>>  $existing
     * @return array<int, array<string, mixed>>
     */
    public static function presentationsFromPackaging(?string $form, int $unitsPerBlister, int $unitsPerBox, array $existing = []): array
    {
        $byType = collect($existing)->filter(fn ($row) => is_array($row))->keyBy(fn ($row) => $row['pack_type'] ?? 'otro');

        $make = function (string $name, string $type, int $units, bool $default) use ($byType): array {
            $prev = $byType->get($type, []);

            return [
                'name' => $prev['name'] ?? $name,
                'pack_type' => $type,
                'units_per_pack' => $units,
                'price' => $prev['price'] ?? 0,
                'barcode' => $prev['barcode'] ?? null,
                'is_default_pos' => $default,
                'sell_online' => false,
                'is_active' => true,
            ];
        };

        $isSobre = $form === 'polvo_sobre';
        $isBlisterForm = static::usesBlisters($form);
        $baseLabel = $isSobre ? 'Sobre (Unidad)' : ($isBlisterForm ? 'Unidad' : static::defaultBaseUnitForForm($form));
        $rows = [$make($baseLabel, 'unidad', 1, true)];

        if ($isBlisterForm && $unitsPerBlister >= 2) {
            if ($unitsPerBlister % 2 === 0) {
                $rows[] = $make('Medio Blíster', 'medio_blister', intdiv($unitsPerBlister, 2), false);
            }
            $rows[] = $make('Blíster', 'blister', $unitsPerBlister, false);
        }

        if ($unitsPerBox >= 2) {
            $rows[] = $make('Caja', 'caja', $unitsPerBox, false);
        }

        return $rows;
    }

    public static function usesBlisters(?string $form): bool
    {
        return in_array($form, ['tableta', 'capsula'], true);
    }

    public static function usesBoxByDefault(?string $form): bool
    {
        return in_array($form, ['tableta', 'capsula', 'polvo_sobre'], true);
    }

    /**
     * Unidades permitidas en la alerta según el tipo de producto (ej. un suero no muestra Blísters).
     *
     * @return array<string, string>
     */
    public static function alertUnitsForForm(?string $form, int $unitsPerBox = 0): array
    {
        if (static::usesBlisters($form)) {
            return [
                'unidad' => 'Pastillas / cápsulas sueltas',
                'blister' => 'Blísters',
                'caja' => 'Cajas',
            ];
        }

        if ($form === 'polvo_sobre') {
            return [
                'unidad' => 'Sobres',
                'caja' => 'Cajas',
            ];
        }

        $unitLabel = static::defaultBaseUnitForForm($form);
        $options = ['unidad' => "{$unitLabel}(s) / Unidades"];

        if ($unitsPerBox > 1) {
            $options['caja'] = 'Cajas';
        }

        return $options;
    }

    /**
     * Tipos de empaque válidos para las presentaciones según el tipo de producto.
     *
     * @return array<string, string>
     */
    public static function packTypesForForm(?string $form): array
    {
        if (static::usesBlisters($form)) {
            return static::packTypes();
        }

        if ($form === 'polvo_sobre') {
            return [
                'unidad' => 'Sobre (Unidad)',
                'caja' => 'Caja',
                'otro' => 'Otro (manual)',
            ];
        }

        return [
            'unidad' => 'Unidad / Frasco / Tubo',
            'caja' => 'Caja (si aplica)',
            'otro' => 'Otro (manual)',
        ];
    }

    /**
     * Formas farmacéuticas disponibles en la farmacia.
     *
     * @return array<string, string>
     */
    public static function pharmaceuticalForms(): array
    {
        return [
            'tableta' => 'Tabletas / Pastillas',
            'capsula' => 'Cápsulas',
            'polvo_sobre' => 'Polvo / Sobres',
            'suero' => 'Suero (Frasco / Bolsa)',
            'jarabe' => 'Jarabe / Suspensión / Líquido',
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
            'suero' => 'Frasco',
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
     * Limita la consulta a productos asociados o con lotes registrados en una sucursal específica.
     */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query->where(function (Builder $sub) use ($branchId): void {
            $sub->whereHas('branchProducts', fn (Builder $bp) => $bp->where('branch_id', $branchId))
                ->orWhereHas('inventoryBatches', fn (Builder $ib) => $ib->where('branch_id', $branchId));
        });
    }

    /**
     * Indica si este producto pertenece o tiene lotes registrados en la sucursal dada.
     */
    public function belongsToBranch(int $branchId): bool
    {
        return $this->branchProducts()->where('branch_id', $branchId)->exists()
            || $this->inventoryBatches()->where('branch_id', $branchId)->exists();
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
