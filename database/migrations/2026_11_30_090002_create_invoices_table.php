<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla de Facturación Electrónica (FEL - SAT Guatemala) ligada a cada orden.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->enum('dte_type', ['FACT', 'FPEQ', 'NCRE'])->default('FACT');
            $table->string('idempotency_key')->unique();
            $table->string('receiver_nit')->default('CF');
            $table->string('receiver_name')->default('Consumidor Final');
            $table->string('receiver_address')->default('Ciudad');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('iva_amount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('fel_uuid')->nullable()->unique();
            $table->string('fel_serie', 50)->nullable();
            $table->string('fel_numero', 50)->nullable();
            $table->timestamp('fel_certified_at')->nullable();
            $table->enum('fel_status', ['pending', 'certified', 'failed', 'cancelled'])->default('pending');
            $table->text('fel_error_message')->nullable();
            $table->string('fel_xml_path')->nullable();
            $table->string('fel_pdf_url')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte la tabla de facturas FEL.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
