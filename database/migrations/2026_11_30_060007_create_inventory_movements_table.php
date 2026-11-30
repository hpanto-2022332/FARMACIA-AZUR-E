<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea el registro inmutable de Kardex para auditar cada movimiento de inventario.
     */
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')
                ->constrained('branches')
                ->cascadeOnDelete();
            $table->foreignId('inventory_batch_id')
                ->constrained('inventory_batches')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->enum('type', [
                'entrada',
                'salida',
                'venta',
                'traslado_salida',
                'traslado_entrada',
                'ajuste',
                'vencido',
            ]);
            $table->integer('quantity');
            $table->text('notes')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id'], 'idx_movements_reference');
        });
    }

    /**
     * Revierte la creación de la tabla de movimientos de inventario.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};

