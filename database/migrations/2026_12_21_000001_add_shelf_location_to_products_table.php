<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el campo único de ubicación en estantería a products y migra valores previos de branch_products.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'shelf_location')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->string('shelf_location', 100)->nullable()->after('dosage_instructions');
            });
        }

        if (Schema::hasTable('branch_products')) {
            $locations = DB::table('branch_products')
                ->whereNotNull('shelf_location')
                ->where('shelf_location', '!=', '')
                ->orderBy('id')
                ->get(['product_id', 'shelf_location']);

            $seenProducts = [];

            foreach ($locations as $row) {
                if (isset($seenProducts[$row->product_id])) {
                    continue;
                }

                $trimmed = mb_substr(trim((string) $row->shelf_location), 0, 100);
                if ($trimmed === '') {
                    continue;
                }

                DB::table('products')
                    ->where('id', $row->product_id)
                    ->where(function ($q): void {
                        $q->whereNull('shelf_location')->orWhere('shelf_location', '');
                    })
                    ->update(['shelf_location' => $trimmed]);

                $seenProducts[$row->product_id] = true;
            }
        }
    }

    /**
     * Revierte el campo shelf_location de products.
     */
    public function down(): void
    {
        if (Schema::hasColumn('products', 'shelf_location')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('shelf_location');
            });
        }
    }
};
