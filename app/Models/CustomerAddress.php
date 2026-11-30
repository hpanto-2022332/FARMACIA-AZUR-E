<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'branch_id',
        'label',
        'address_line',
        'zone_or_municipality',
        'reference',
    ];

    /**
     * Cliente propietario de la dirección.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Sucursal asignada para atender esta dirección.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}

