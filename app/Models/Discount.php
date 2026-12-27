<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Discount extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'type',
        'value',
        'bundle_quantity',
        'pack_type',
        'scope',
        'min_purchase',
        'branch_id',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'bundle_quantity' => 'integer',
            'min_purchase' => 'decimal:2',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'discount_product')->withTimestamps();
    }

    public function inventoryBatches(): BelongsToMany
    {
        return $this->belongsToMany(InventoryBatch::class, 'discount_inventory_batch')->withTimestamps();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return array<string, string>
     */
    public static function packTypeLabels(): array
    {
        return [
            'unidad' => 'Unidad / Sobre',
            'medio_blister' => 'Medio Blíster',
            'blister' => 'Blíster',
            'caja' => 'Caja',
            'otro' => 'Otro',
        ];
    }

    public function formatValueLabel(): string
    {
        if ($this->type === 'bundle_price') {
            $qty = max(1, (int) ($this->bundle_quantity ?: 1));
            $unitLabel = match ($this->pack_type) {
                'blister' => $qty === 1 ? 'blíster' : 'blísters',
                'medio_blister' => $qty === 1 ? 'medio blíster' : 'medios blísters',
                'caja' => $qty === 1 ? 'caja' : 'cajas',
                'unidad' => $qty === 1 ? 'unidad' : 'unidades',
                default => 'u.',
            };

            return "{$qty} {$unitLabel} x Q" . number_format((float) $this->value, 2);
        }

        return $this->type === 'percent'
            ? rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.') . '%'
            : 'Q' . number_format((float) $this->value, 2);
    }
}
