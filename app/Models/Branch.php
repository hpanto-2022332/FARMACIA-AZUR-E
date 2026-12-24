<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'address',
        'phone',
        'fel_establishment_code',
        'fiscal_address',
        'municipality',
        'department',
        'google_sheet_url',
        'last_sheet_synced_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_sheet_synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            Cache::forget('azur_home_active_branches_v2');
            Cache::forget('azur_home_active_branches');
        });
        static::deleted(function (): void {
            Cache::forget('azur_home_active_branches_v2');
            Cache::forget('azur_home_active_branches');
        });
    }

    /**
     * Empleados asignados a esta sucursal.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Lotes de inventario almacenados en esta sucursal.
     */
    public function inventoryBatches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    /**
     * Movimientos de Kardex registrados en esta sucursal.
     */
    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /**
     * Traslados de inventario enviados desde esta sucursal.
     */
    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'from_branch_id');
    }

    /**
     * Traslados de inventario recibidos hacia esta sucursal.
     */
    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'to_branch_id');
    }

    /**
     * Facturas electrónicas (DTEs FEL) emitidas por este establecimiento.
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Productos y parámetros independientes configurados para esta sucursal.
     */
    public function branchProducts(): HasMany
    {
        return $this->hasMany(BranchProduct::class);
    }

    /**
     * Respaldos (backups) de inventario generados para esta sucursal.
     */
    public function inventoryBackups(): HasMany
    {
        return $this->hasMany(InventoryBackup::class);
    }
}

