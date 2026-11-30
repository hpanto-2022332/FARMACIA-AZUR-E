<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Ejecuta los seeders iniciales del sistema de farmacia.
     */
    public function run(): void
    {
        $this->call([
            BranchAndUserSeeder::class,
            PharmacyCatalogAndInventorySeeder::class,
        ]);
    }
}
