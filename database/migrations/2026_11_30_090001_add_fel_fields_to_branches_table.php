<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega datos fiscales por sucursal para emitir DTEs separados por establecimiento SAT.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('fel_establishment_code', 20)->nullable()->after('phone');
            $table->string('fiscal_address')->nullable()->after('fel_establishment_code');
            $table->string('municipality', 100)->nullable()->after('fiscal_address');
            $table->string('department', 100)->nullable()->after('municipality');
        });
    }

    /**
     * Revierte los campos fiscales en sucursales.
     */
    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn([
                'fel_establishment_code',
                'fiscal_address',
                'municipality',
                'department',
            ]);
        });
    }
};
