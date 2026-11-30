<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea los lotes de inventario por sucursal en unidades mínimas vendibles (unidades base)
     * para control FEFO (primero en vencer, primero en salir).
     */
    public function up(): void
    {
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')
                ->constrained('branches')
                ->cascadeOnDelete();
            $table->foreignId('product_id')
                ->constrained('products')
                ->restrictOnDelete();
            $table->string('batch_number');
            $table->date('expiration_date');
            $table->integer('quantity')->default(0);
            $table->decimal('cost_price', 10, 4);
            $table->timestamps();

            $table->index(['branch_id', 'product_id', 'expiration_date'], 'idx_batches_fefo');
            $table->unique(['branch_id', 'product_id', 'batch_number'], 'uq_branch_product_batch');
        });
    }

    /**
     * Revierte la creación de la tabla de lotes de inventario.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_batches');
    }
};
