<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['is_active', 'name'], 'idx_products_active_name');
        });

        Schema::table('inventory_batches', function (Blueprint $table): void {
            $table->index(['branch_id', 'expiration_date', 'quantity'], 'idx_batches_branch_exp_qty');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['branch_id', 'order_status', 'created_at'], 'idx_orders_branch_status_created');
            $table->index(['cashier_id', 'created_at'], 'idx_orders_cashier_created');
        });

        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->index(['branch_id', 'user_id', 'status', 'opened_at'], 'idx_cash_sessions_open_lookup');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->index(['branch_id', 'created_at'], 'idx_movements_branch_created');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('idx_products_active_name');
        });

        Schema::table('inventory_batches', function (Blueprint $table): void {
            $table->dropIndex('idx_batches_branch_exp_qty');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('idx_orders_branch_status_created');
            $table->dropIndex('idx_orders_cashier_created');
        });

        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->dropIndex('idx_cash_sessions_open_lookup');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropIndex('idx_movements_branch_created');
        });
    }
};
