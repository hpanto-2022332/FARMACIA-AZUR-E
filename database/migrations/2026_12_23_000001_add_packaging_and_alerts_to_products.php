<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Agrega parámetros de empaque (unidades por blíster/caja), alertas parametrizables
     * y el tipo de empaque de cada presentación. Cambios aditivos con respaldo de datos existentes.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'units_per_blister')) {
                $table->unsignedInteger('units_per_blister')->nullable()->after('base_unit_name');
            }
            if (! Schema::hasColumn('products', 'blisters_per_box')) {
                $table->unsignedInteger('blisters_per_box')->nullable()->after('units_per_blister');
            }
            if (! Schema::hasColumn('products', 'units_per_box')) {
                $table->unsignedInteger('units_per_box')->nullable()->after('blisters_per_box');
            }
            if (! Schema::hasColumn('products', 'alert_quantity')) {
                $table->unsignedInteger('alert_quantity')->nullable()->after('min_stock_alert');
            }
            if (! Schema::hasColumn('products', 'alert_unit')) {
                $table->string('alert_unit', 20)->nullable()->after('alert_quantity');
            }
        });

        Schema::table('product_presentations', function (Blueprint $table): void {
            if (! Schema::hasColumn('product_presentations', 'pack_type')) {
                $table->string('pack_type', 20)->nullable()->after('name');
            }
        });

        // 1) Clasifica las presentaciones existentes por nombre.
        DB::table('product_presentations')
            ->whereNull('pack_type')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $name = Str::ascii(mb_strtolower((string) $row->name));
                    $type = 'otro';

                    if (str_contains($name, 'medio')) {
                        $type = 'medio_blister';
                    } elseif (str_contains($name, 'blister')) {
                        $type = 'blister';
                    } elseif (str_contains($name, 'caja')) {
                        $type = 'caja';
                    } elseif ((int) $row->units_per_pack === 1) {
                        $type = 'unidad';
                    }

                    DB::table('product_presentations')->where('id', $row->id)->update(['pack_type' => $type]);
                }
            });

        // 2) Deduce el empaque de cada producto a partir de sus presentaciones.
        DB::table('products')
            ->orderBy('id')
            ->chunkById(300, function ($products): void {
                $presentations = DB::table('product_presentations')
                    ->whereIn('product_id', $products->pluck('id'))
                    ->get(['product_id', 'pack_type', 'units_per_pack'])
                    ->groupBy('product_id');

                foreach ($products as $product) {
                    $rows = $presentations->get($product->id, collect());
                    $blister = (int) ($rows->firstWhere('pack_type', 'blister')->units_per_pack ?? 0);
                    $box = (int) ($rows->firstWhere('pack_type', 'caja')->units_per_pack ?? 0);

                    $update = [];
                    if ($blister > 0 && $product->units_per_blister === null) {
                        $update['units_per_blister'] = $blister;
                    }
                    if ($box > 0 && $product->units_per_box === null) {
                        $update['units_per_box'] = $box;
                    }
                    if ($blister > 0 && $box > 0 && $box % $blister === 0 && $product->blisters_per_box === null) {
                        $update['blisters_per_box'] = intdiv($box, $blister);
                    }
                    if ($product->alert_quantity === null) {
                        $update['alert_quantity'] = (int) $product->min_stock_alert;
                        $update['alert_unit'] = 'unidad';
                    }

                    if (! empty($update)) {
                        DB::table('products')->where('id', $product->id)->update($update);
                    }
                }
            });
    }

    /**
     * Revierte los parámetros de empaque y alertas.
     */
    public function down(): void
    {
        Schema::table('product_presentations', function (Blueprint $table): void {
            if (Schema::hasColumn('product_presentations', 'pack_type')) {
                $table->dropColumn('pack_type');
            }
        });

        Schema::table('products', function (Blueprint $table): void {
            foreach (['units_per_blister', 'blisters_per_box', 'units_per_box', 'alert_quantity', 'alert_unit'] as $column) {
                if (Schema::hasColumn('products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
