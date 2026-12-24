<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea tablas de descuentos autorizados por el Super Admin y agrega columnas de descuento en orders.
     */
    public function up(): void
    {
        if (! Schema::hasTable('discounts')) {
            Schema::create('discounts', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->text('description');
                $table->string('type', 20)->default('percent'); // percent | fixed
                $table->decimal('value', 10, 2);
                $table->string('scope', 20)->default('venta'); // venta | producto
                $table->decimal('min_purchase', 10, 2)->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->date('starts_at')->nullable();
                $table->date('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('discount_product')) {
            Schema::create('discount_product', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['discount_id', 'product_id']);
            });
        }

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'discount_id')) {
                $table->foreignId('discount_id')->nullable()->after('subtotal')->constrained('discounts')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'discount_name')) {
                $table->string('discount_name')->nullable()->after('discount_id');
            }
            if (! Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 10, 2)->default(0)->after('discount_name');
            }
        });
    }

    /**
     * Revierte las tablas y columnas de descuentos.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'discount_id')) {
                $table->dropConstrainedForeignId('discount_id');
            }
            if (Schema::hasColumn('orders', 'discount_name')) {
                $table->dropColumn('discount_name');
            }
            if (Schema::hasColumn('orders', 'discount_amount')) {
                $table->dropColumn('discount_amount');
            }
        });

        Schema::dropIfExists('discount_product');
        Schema::dropIfExists('discounts');
    }
};
