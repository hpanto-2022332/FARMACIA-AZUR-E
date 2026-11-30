<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el catálogo maestro de productos y sus presentaciones vendibles
     * (ej. Unidad, Blíster x10, Caja x100) con factor de conversión a unidad base.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete();
            $table->foreignId('laboratory_id')
                ->nullable()
                ->constrained('laboratories')
                ->nullOnDelete();
            $table->string('sku')->unique();
            $table->string('barcode')->nullable()->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('active_ingredient')->nullable()->index();
            $table->string('base_unit_name')->default('Unidad');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('requires_prescription')->default(false);
            $table->integer('min_stock_alert')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_presentations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();
            $table->string('name');
            $table->integer('units_per_pack')->default(1);
            $table->string('barcode')->nullable()->unique();
            $table->decimal('price', 10, 2);
            $table->boolean('is_default_pos')->default(false);
            $table->boolean('sell_online')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['product_id', 'is_active'], 'idx_presentations_product_active');
        });
    }

    /**
     * Revierte la creación de presentaciones y productos.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_presentations');
        Schema::dropIfExists('products');
    }
};
