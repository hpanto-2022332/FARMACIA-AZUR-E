<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Amplía el ENUM de tipos de movimiento en el Kardex para distinguir
     * ventas en mostrador (POS), ventas en línea y devoluciones por anulación.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE inventory_movements MODIFY COLUMN type ENUM('entrada','salida','venta','venta_pos','venta_online','devolucion','traslado_salida','traslado_entrada','ajuste','vencido') NOT NULL");
    }

    /**
     * Revierte los tipos de movimiento adicionales.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE inventory_movements MODIFY COLUMN type ENUM('entrada','salida','venta','traslado_salida','traslado_entrada','ajuste','vencido') NOT NULL");
    }
};

