<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega la sucursal asignada y el estado activo a los usuarios internos.
     * Un branch_id nulo identifica al Super Admin con visibilidad global.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('id')
                ->constrained('branches')
                ->nullOnDelete();

            $table->boolean('is_active')
                ->default(true)
                ->after('password');
        });
    }

    /**
     * Revierte la relación de sucursal y estado en la tabla de usuarios.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('is_active');
        });
    }
};

