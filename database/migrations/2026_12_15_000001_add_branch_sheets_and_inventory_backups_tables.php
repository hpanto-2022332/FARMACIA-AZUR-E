<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega enlace Google Sheets por sucursal, tabla branch_products (parámetros por sucursal)
     * y tabla inventory_backups para respaldos automáticos y manuales.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->text('google_sheet_url')->nullable()->after('department');
            $table->timestamp('last_sheet_synced_at')->nullable()->after('google_sheet_url');
        });

        Schema::create('branch_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->boolean('is_available')->default(true);
            $table->string('shelf_location', 120)->nullable();
            $table->json('extra_attributes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id'], 'uq_branch_product');
        });

        Schema::create('inventory_backups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('type', 30)->default('manual');
            $table->string('label', 255);
            $table->string('file_path', 255);
            $table->unsignedInteger('products_count')->default(0);
            $table->unsignedInteger('batches_count')->default(0);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'created_at'], 'idx_inventory_backups_branch');
        });
    }

    /**
     * Revierte los cambios de sucursales, branch_products y backups.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_backups');
        Schema::dropIfExists('branch_products');

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn(['google_sheet_url', 'last_sheet_synced_at']);
        });
    }
};
