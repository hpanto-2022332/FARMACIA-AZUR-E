<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega reglas de ofertas/combos por cantidad, presentación y lote específico.
     */
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('discounts', 'bundle_quantity')) {
                $table->unsignedInteger('bundle_quantity')->nullable()->after('value');
            }
            if (! Schema::hasColumn('discounts', 'pack_type')) {
                $table->string('pack_type', 30)->nullable()->after('bundle_quantity');
            }
        });

        if (! Schema::hasTable('discount_inventory_batch')) {
            Schema::create('discount_inventory_batch', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
                $table->foreignId('inventory_batch_id')->constrained('inventory_batches')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['discount_id', 'inventory_batch_id']);
            });
        }
    }

    /**
     * Revierte las reglas de ofertas y la tabla pivote por lote.
     */
    public function down(): void
    {
        Schema::dropIfExists('discount_inventory_batch');

        Schema::table('discounts', function (Blueprint $table): void {
            if (Schema::hasColumn('discounts', 'pack_type')) {
                $table->dropColumn('pack_type');
            }
            if (Schema::hasColumn('discounts', 'bundle_quantity')) {
                $table->dropColumn('bundle_quantity');
            }
        });
    }
};
