<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla de cierres mensuales contables por sucursal o consolidado global.
     */
    public function up(): void
    {
        Schema::create('monthly_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches')
                ->nullOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->foreignId('closed_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('closed_at');

            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedInteger('voided_orders_count')->default(0);
            $table->unsignedInteger('fel_certified_count')->default(0);
            $table->unsignedInteger('fel_cancelled_count')->default(0);
            $table->unsignedInteger('fel_pending_count')->default(0);
            $table->unsignedInteger('cash_sessions_count')->default(0);

            $table->decimal('gross_sales', 14, 2)->default(0);
            $table->decimal('voided_sales', 14, 2)->default(0);
            $table->decimal('net_sales', 14, 2)->default(0);
            $table->decimal('taxable_base', 14, 2)->default(0);
            $table->decimal('iva_amount', 14, 2)->default(0);
            $table->decimal('cash_sales', 14, 2)->default(0);
            $table->decimal('card_sales', 14, 2)->default(0);
            $table->decimal('transfer_sales', 14, 2)->default(0);
            $table->decimal('cash_ingresos', 14, 2)->default(0);
            $table->decimal('cash_retiros', 14, 2)->default(0);
            $table->decimal('cash_difference_total', 14, 2)->default(0);

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'year', 'month'], 'idx_monthly_closings_period');
        });
    }

    /**
     * Revierte la tabla de cierres mensuales.
     */
    public function down(): void
    {
        Schema::dropIfExists('monthly_closings');
    }
};
