<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class BranchAndUserSeeder extends Seeder
{
    /**
     * Crea los roles base, las 2 sucursales en Guatemala y los usuarios iniciales.
     */
    public function run(): void
    {
        // Limpiamos la caché de Spatie Permission antes de registrar roles.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = [
            'super_admin',
            'encargado_sucursal',
            'farmaceutico',
            'cajero',
            'bodeguero',
        ];

        foreach ($roles as $roleName) {
            Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        // 1. Sucursales iniciales de la farmacia (con establecimiento SAT para FEL)
        $sumpango = Branch::updateOrCreate(
            ['code' => 'SUM-01'],
            [
                'name' => 'Sucursal Sumpango',
                'address' => 'Calzada Principal, Zona 1, Sumpango, Sacatepéquez',
                'phone' => '7833-1010',
                'fel_establishment_code' => '1',
                'fiscal_address' => 'Calzada Principal, Zona 1, Sumpango',
                'municipality' => 'Sumpango',
                'department' => 'Sacatepéquez',
                'is_active' => true,
            ]
        );

        $guatemala = Branch::updateOrCreate(
            ['code' => 'GUA-01'],
            [
                'name' => 'Sucursal Ciudad de Guatemala',
                'address' => '6a Avenida 10-45, Zona 10, Ciudad de Guatemala',
                'phone' => '2360-2020',
                'fel_establishment_code' => '2',
                'fiscal_address' => '6a Avenida 10-45, Zona 10',
                'municipality' => 'Guatemala',
                'department' => 'Guatemala',
                'is_active' => true,
            ]
        );

        // 2. Usuario Super Admin (branch_id = null para visibilidad global)
        $superAdmin = User::updateOrCreate(
            ['email' => 'admin@farmacia-azure.com'],
            [
                'branch_id' => null,
                'name' => 'Administrador General',
                'password' => 'Admin123*',
                'is_active' => true,
            ]
        );
        $superAdmin->syncRoles(['super_admin']);

        // 3. Usuarios encargados de cada sucursal
        $encargadoSumpango = User::updateOrCreate(
            ['email' => 'sumpango@farmacia-azure.com'],
            [
                'branch_id' => $sumpango->id,
                'name' => 'Encargado Sumpango',
                'password' => 'Sumpango123*',
                'is_active' => true,
            ]
        );
        $encargadoSumpango->syncRoles(['encargado_sucursal']);

        $encargadoGuatemala = User::updateOrCreate(
            ['email' => 'guatemala@farmacia-azure.com'],
            [
                'branch_id' => $guatemala->id,
                'name' => 'Encargado Ciudad de Guatemala',
                'password' => 'Guatemala123*',
                'is_active' => true,
            ]
        );
        $encargadoGuatemala->syncRoles(['encargado_sucursal']);

        // 4. Usuario Cajero de prueba en Sumpango (puede vender en POS, no anular ventas)
        $cajeroSumpango = User::updateOrCreate(
            ['email' => 'cajero.sumpango@farmacia-azure.com'],
            [
                'branch_id' => $sumpango->id,
                'name' => 'Cajero Sumpango',
                'password' => 'Cajero123*',
                'is_active' => true,
            ]
        );
        $cajeroSumpango->syncRoles(['cajero']);
    }
}

