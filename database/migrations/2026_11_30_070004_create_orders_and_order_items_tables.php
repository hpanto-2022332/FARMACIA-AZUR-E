<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea las tablas de órdenes, pagos (simples/mixtos) y detalle por presentación y lote.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->enum('channel', ['pos', 'online'])->default('pos');
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
            $table->enum('delivery_type', ['in_store', 'delivery', 'pickup'])->default('in_store');
            $table->foreignId('customer_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->string('payment_method')->default('efectivo');
            $table->enum('order_status', [
                'pendiente',
                'confirmado',
                'preparando',
                'en_camino',
                'entregado',
                'completado',
                'anulado',
                'cancelado',
            ])->default('completado');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->decimal('amount_received', 10, 2)->nullable();
            $table->decimal('change_given', 10, 2)->default(0);
            $table->string('prescription_image_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->enum('payment_method', ['efectivo', 'tarjeta_pos', 'transferencia', 'pos_contra_entrega']);
            $table->decimal('amount', 10, 2);
            $table->string('reference_number')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_presentation_id')
                ->nullable()
                ->constrained('product_presentations')
                ->nullOnDelete();
            $table->foreignId('inventory_batch_id')
                ->nullable()
                ->constrained('inventory_batches')
                ->nullOnDelete();
            $table->integer('quantity');
            $table->integer('units_deducted');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('subtotal', 10, 2);
            $table->timestamps();
        });
    }

    /**
     * Revierte las tablas de órdenes, pagos y detalle.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('orders');
    }
};
