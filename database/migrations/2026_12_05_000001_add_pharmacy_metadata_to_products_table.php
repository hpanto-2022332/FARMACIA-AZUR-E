<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega forma farmacéutica, uso terapéutico, dosis y parámetros adicionales de Excel a products.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('pharmaceutical_form', 40)->nullable()->after('base_unit_name')->index();
            $table->text('therapeutic_use')->nullable()->after('description');
            $table->text('dosage_instructions')->nullable()->after('therapeutic_use');
            $table->json('extra_attributes')->nullable()->after('dosage_instructions');
        });
    }

    /**
     * Revierte las columnas farmacéuticas y de parametrización.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['pharmaceutical_form']);
            $table->dropColumn([
                'pharmaceutical_form',
                'therapeutic_use',
                'dosage_instructions',
                'extra_attributes',
            ]);
        });
    }
};
