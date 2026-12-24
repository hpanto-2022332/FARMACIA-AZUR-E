<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla de parametrización general del sistema e instrucciones/guías editables.
     */
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 120)->unique();
                $table->string('group', 40)->default('general');
                $table->longText('value')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Revierte la tabla de parametrización.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
