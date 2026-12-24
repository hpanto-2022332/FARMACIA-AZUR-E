<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'image_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            if (trim((string) $category->slug) === '') {
                $base = Str::slug((string) $category->name) ?: 'categoria';
                $slug = $base;
                while (static::query()->where('slug', $slug)->when($category->exists, fn ($q) => $q->whereKeyNot($category->id))->exists()) {
                    $slug = $base . '-' . Str::lower(Str::random(4));
                }
                $category->slug = $slug;
            }
        });
    }

    /**
     * Categoría padre en caso de ser una subcategoría.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * Subcategorías hijas pertenecientes a esta categoría.
     */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    /**
     * Productos asociados a esta categoría.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}

