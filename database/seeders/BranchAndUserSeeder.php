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
            'supervisora',
            'encargado_sucursal',
            'farmaceutico',
            'empleada',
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
                'address' => '0 calle 3-36 zona 4, Sumpango, Sacatepéquez',
                'phone' => '+502 4796 7489',
                'fel_establishment_code' => '1',
                'fiscal_address' => '0 calle 3-36 zona 4, Sumpango',
                'municipality' => 'Sumpango',
                'department' => 'Sacatepéquez',
                'is_active' => true,
            ]
        );

        $guatemala = Branch::updateOrCreate(
            ['code' => 'GUA-01'],
            [
                'name' => 'Sucursal Ciudad de Guatemala',
                'address' => '29 avenida 21-52, zona 5, Col. La Palmita, Ciudad de Guatemala',
                'phone' => '+502 4796 7489',
                'fel_establishment_code' => '2',
                'fiscal_address' => '29 avenida 21-52, zona 5, Col. La Palmita',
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
                'username' => 'admin',
                'password' => 'Admin123*',
                'is_active' => true,
            ]
        );
        $superAdmin->syncRoles(['super_admin']);

        // 3. 6 Usuarias Empleadas base (3 Sumpango, 3 Ciudad de Guatemala) con acceso a Caja y Bodega
        $empleadas = [
            ['email' => 'empleada1@farmacia-azure.com', 'username' => 'empleada1', 'name' => 'Empleada 1 (Sumpango)', 'branch_id' => $sumpango->id],
            ['email' => 'empleada2@farmacia-azure.com', 'username' => 'empleada2', 'name' => 'Empleada 2 (Sumpango)', 'branch_id' => $sumpango->id],
            ['email' => 'empleada3@farmacia-azure.com', 'username' => 'empleada3', 'name' => 'Empleada 3 (Sumpango)', 'branch_id' => $sumpango->id],
            ['email' => 'empleada4@farmacia-azure.com', 'username' => 'empleada4', 'name' => 'Empleada 4 (Guatemala)', 'branch_id' => $guatemala->id],
            ['email' => 'empleada5@farmacia-azure.com', 'username' => 'empleada5', 'name' => 'Empleada 5 (Guatemala)', 'branch_id' => $guatemala->id],
            ['email' => 'empleada6@farmacia-azure.com', 'username' => 'empleada6', 'name' => 'Empleada 6 (Guatemala)', 'branch_id' => $guatemala->id],
        ];

        foreach ($empleadas as $row) {
            $emp = User::updateOrCreate(
                ['email' => $row['email']],
                [
                    'branch_id' => $row['branch_id'],
                    'name' => $row['name'],
                    'username' => $row['username'],
                    'password' => 'Empleada123*',
                    'is_active' => true,
                ]
            );
            $emp->syncRoles(['empleada']);
        }

        // 6. 2 Supervisoras multi-sucursal (ambas sucursales, sin privilegios de Super Admin)
        $supervisoras = [
            ['email' => 'supervisora1@farmacia-azure.com', 'username' => 'supervisora1', 'name' => 'Supervisora 1 (Ambas Sucursales)'],
            ['email' => 'supervisora2@farmacia-azure.com', 'username' => 'supervisora2', 'name' => 'Supervisora 2 (Ambas Sucursales)'],
        ];

        foreach ($supervisoras as $supRow) {
            $sup = User::updateOrCreate(
                ['email' => $supRow['email']],
                [
                    'branch_id' => null,
                    'name' => $supRow['name'],
                    'username' => $supRow['username'],
                    'password' => 'Supervisora123*',
                    'is_active' => true,
                ]
            );
            $sup->syncRoles(['supervisora']);
        }
    }
}

