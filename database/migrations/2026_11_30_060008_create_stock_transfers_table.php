<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la cabecera de traslados de inventario entre sucursales.
     */
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_branch_id')
                ->constrained('branches')
                ->restrictOnDelete();
            $table->foreignId('to_branch_id')
                ->constrained('branches')
                ->restrictOnDelete();
            $table->foreignId('requested_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->enum('status', ['pendiente', 'en_transito', 'recibido', 'cancelado'])
                ->default('pendiente');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte la creación de la tabla de traslados de inventario.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};

