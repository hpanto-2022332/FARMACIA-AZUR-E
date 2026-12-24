<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('monthly_closings', 'branch_scope_key')) {
            Schema::table('monthly_closings', function (Blueprint $table): void {
                $table->unsignedBigInteger('branch_scope_key')
                    ->default(0)
                    ->after('branch_id');
            });

            DB::table('monthly_closings')->update([
                'branch_scope_key' => DB::raw('COALESCE(branch_id, 0)'),
            ]);

            Schema::table('monthly_closings', function (Blueprint $table): void {
                $table->unique(['branch_scope_key', 'year', 'month'], 'uq_monthly_closings_scope_period');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('monthly_closings', 'branch_scope_key')) {
            Schema::table('monthly_closings', function (Blueprint $table): void {
                $table->dropUnique('uq_monthly_closings_scope_period');
                $table->dropColumn('branch_scope_key');
            });
        }
    }
};
