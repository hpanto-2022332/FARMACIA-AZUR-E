<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBackup extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'created_by',
        'type',
        'label',
        'file_path',
        'products_count',
        'batches_count',
        'size_bytes',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'products_count' => 'integer',
            'batches_count' => 'integer',
            'size_bytes' => 'integer',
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
}
