<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Laboratory;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PharmacyCatalogAndInventorySeeder extends Seeder
{
    /**
     * Pobla categorías, laboratorios, 15 medicamentos con sus presentaciones
     * (Unidad, Blíster, Caja), lotes en unidades base (FEFO) y Kardex inicial.
     */
    public function run(): void
    {
        $sumpango = Branch::where('code', 'SUM-01')->firstOrFail();
        $guatemala = Branch::where('code', 'GUA-01')->firstOrFail();
        $admin = User::where('email', 'admin@farmacia-azure.com')->firstOrFail();

        $categoryNames = [
            'Analgésicos y Antiinflamatorios',
            'Antibióticos',
            'Gastrointestinales',
            'Respiratorios y Antigripales',
            'Vitaminas y Suplementos',
            'Dermatológicos y Cuidado Personal',
        ];

        $categories = [];
        foreach ($categoryNames as $name) {
            $slug = Str::slug($name);
            $categories[$slug] = Category::updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_active' => true]
            );
        }

        $labNames = ['Bayer', 'Pfizer', 'Lancasco', 'Infasa', 'MK Genéricos', 'Roemmers'];
        $labs = [];
        foreach ($labNames as $name) {
            $labs[$name] = Laboratory::updateOrCreate(
                ['name' => $name],
                ['is_active' => true]
            );
        }

        // 15 medicamentos con presentaciones múltiples y stock en unidades mínimas vendibles
        $productsData = [
            [
                'sku' => 'MED-001',
                'name' => 'Acetaminofén 500mg',
                'category' => 'analgesicos-y-antiinflamatorios',
                'lab' => 'MK Genéricos',
                'active_ingredient' => 'Paracetamol',
                'base_unit_name' => 'Pastilla',
                'min_stock_alert' => 30,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Pastilla (Unidad)', 'units' => 1, 'price' => 1.00, 'barcode' => '7401001000011', 'default_pos' => true, 'sell_online' => false],
                    ['name' => 'Blíster x10', 'units' => 10, 'price' => 9.00, 'barcode' => '7401001000012', 'default_pos' => false, 'sell_online' => true],
                    ['name' => 'Caja x100', 'units' => 100, 'price' => 82.00, 'barcode' => '7401001000013', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-ACE-01', 'days' => 20, 'qty' => 24, 'cost' => 0.4500],
                    ['branch' => $sumpango, 'code' => 'L-ACE-02', 'days' => 240, 'qty' => 210, 'cost' => 0.4600],
                    ['branch' => $guatemala, 'code' => 'L-ACE-03', 'days' => 180, 'qty' => 340, 'cost' => 0.4500],
                ],
            ],
            [
                'sku' => 'MED-002',
                'name' => 'Ibuprofeno 400mg',
                'category' => 'analgesicos-y-antiinflamatorios',
                'lab' => 'Bayer',
                'active_ingredient' => 'Ibuprofeno',
                'base_unit_name' => 'Cápsula',
                'min_stock_alert' => 20,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Cápsula (Unidad)', 'units' => 1, 'price' => 1.75, 'barcode' => '7401001000021', 'default_pos' => false, 'sell_online' => false],
                    ['name' => 'Blíster x8', 'units' => 8, 'price' => 13.00, 'barcode' => '7401001000022', 'default_pos' => true, 'sell_online' => true],
                    ['name' => 'Caja x24', 'units' => 24, 'price' => 36.00, 'barcode' => '7401001000023', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-IBU-01', 'days' => 45, 'qty' => 16, 'cost' => 0.8125],
                    ['branch' => $guatemala, 'code' => 'L-IBU-02', 'days' => 300, 'qty' => 120, 'cost' => 0.8125],
                ],
            ],
            [
                'sku' => 'MED-003',
                'name' => 'Diclofenaco Sódico 50mg',
                'category' => 'analgesicos-y-antiinflamatorios',
                'lab' => 'Infasa',
                'active_ingredient' => 'Diclofenaco Sódico',
                'base_unit_name' => 'Tableta',
                'min_stock_alert' => 20,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Tableta (Unidad)', 'units' => 1, 'price' => 1.35, 'barcode' => '7401001000031', 'default_pos' => false, 'sell_online' => false],
                    ['name' => 'Blíster x10', 'units' => 10, 'price' => 12.50, 'barcode' => '7401001000032', 'default_pos' => true, 'sell_online' => true],
                    ['name' => 'Caja x20', 'units' => 20, 'price' => 24.00, 'barcode' => '7401001000033', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-DIC-01', 'days' => 270, 'qty' => 140, 'cost' => 0.6000],
                    ['branch' => $guatemala, 'code' => 'L-DIC-02', 'days' => 25, 'qty' => 30, 'cost' => 0.6000],
                ],
            ],
            [
                'sku' => 'MED-004',
                'name' => 'Amoxicilina 500mg',
                'category' => 'antibioticos',
                'lab' => 'MK Genéricos',
                'active_ingredient' => 'Amoxicilina',
                'base_unit_name' => 'Cápsula',
                'min_stock_alert' => 21,
                'requires_prescription' => true,
                'presentations' => [
                    ['name' => 'Cápsula (Unidad)', 'units' => 1, 'price' => 2.80, 'barcode' => '7401001000041', 'default_pos' => false, 'sell_online' => false],
                    ['name' => 'Blíster x7', 'units' => 7, 'price' => 18.50, 'barcode' => '7401001000042', 'default_pos' => true, 'sell_online' => true],
                    ['name' => 'Caja x21', 'units' => 21, 'price' => 54.00, 'barcode' => '7401001000043', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-AMO-01', 'days' => 75, 'qty' => 63, 'cost' => 1.3333],
                    ['branch' => $sumpango, 'code' => 'L-AMO-02', 'days' => 360, 'qty' => 105, 'cost' => 1.3500],
                    ['branch' => $guatemala, 'code' => 'L-AMO-03', 'days' => 220, 'qty' => 126, 'cost' => 1.3333],
                ],
            ],
            [
                'sku' => 'MED-005',
                'name' => 'Azitromicina 500mg',
                'category' => 'antibioticos',
                'lab' => 'Pfizer',
                'active_ingredient' => 'Azitromicina',
                'base_unit_name' => 'Tableta',
                'min_stock_alert' => 9,
                'requires_prescription' => true,
                'presentations' => [
                    ['name' => 'Tableta (Unidad)', 'units' => 1, 'price' => 31.00, 'barcode' => '7401001000051', 'default_pos' => false, 'sell_online' => false],
                    ['name' => 'Caja x3', 'units' => 3, 'price' => 88.00, 'barcode' => '7401001000052', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-AZI-01', 'days' => 190, 'qty' => 6, 'cost' => 16.0000],
                    ['branch' => $guatemala, 'code' => 'L-AZI-02', 'days' => 55, 'qty' => 27, 'cost' => 16.0000],
                ],
            ],
            [
                'sku' => 'MED-006',
                'name' => 'Ciprofloxacino 500mg',
                'category' => 'antibioticos',
                'lab' => 'Roemmers',
                'active_ingredient' => 'Ciprofloxacino',
                'base_unit_name' => 'Tableta',
                'min_stock_alert' => 10,
                'requires_prescription' => true,
                'presentations' => [
                    ['name' => 'Tableta (Unidad)', 'units' => 1, 'price' => 7.80, 'barcode' => '7401001000061', 'default_pos' => false, 'sell_online' => false],
                    ['name' => 'Caja x10', 'units' => 10, 'price' => 72.50, 'barcode' => '7401001000062', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-CIP-01', 'days' => 260, 'qty' => 50, 'cost' => 3.8000],
                    ['branch' => $guatemala, 'code' => 'L-CIP-02', 'days' => 82, 'qty' => 8, 'cost' => 3.8000],
                ],
            ],
            [
                'sku' => 'MED-007',
                'name' => 'Omeprazol 20mg',
                'category' => 'gastrointestinales',
                'lab' => 'Lancasco',
                'active_ingredient' => 'Omeprazol',
                'base_unit_name' => 'Cápsula',
                'min_stock_alert' => 30,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Cápsula (Unidad)', 'units' => 1, 'price' => 1.60, 'barcode' => '7401001000071', 'default_pos' => true, 'sell_online' => false],
                    ['name' => 'Blíster x10', 'units' => 10, 'price' => 15.00, 'barcode' => '7401001000072', 'default_pos' => false, 'sell_online' => true],
                    ['name' => 'Frasco x30', 'units' => 30, 'price' => 42.00, 'barcode' => '7401001000073', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-OME-01', 'days' => 18, 'qty' => 25, 'cost' => 0.7000],
                    ['branch' => $sumpango, 'code' => 'L-OME-02', 'days' => 320, 'qty' => 90, 'cost' => 0.7000],
                    ['branch' => $guatemala, 'code' => 'L-OME-03', 'days' => 290, 'qty' => 120, 'cost' => 0.7000],
                ],
            ],
            [
                'sku' => 'MED-008',
                'name' => 'Subsalicilato de Bismuto Suspensión 240ml',
                'category' => 'gastrointestinales',
                'lab' => 'Infasa',
                'active_ingredient' => 'Subsalicilato de Bismuto',
                'base_unit_name' => 'Frasco',
                'min_stock_alert' => 6,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Frasco 240ml', 'units' => 1, 'price' => 48.00, 'barcode' => '7401001000080', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-BIS-01', 'days' => 210, 'qty' => 16, 'cost' => 25.0000],
                    ['branch' => $guatemala, 'code' => 'L-BIS-02', 'days' => 40, 'qty' => 5, 'cost' => 25.0000],
                ],
            ],
            [
                'sku' => 'MED-009',
                'name' => 'Loratadina 10mg',
                'category' => 'respiratorios-y-antigripales',
                'lab' => 'MK Genéricos',
                'active_ingredient' => 'Loratadina',
                'base_unit_name' => 'Tableta',
                'min_stock_alert' => 20,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Tableta (Unidad)', 'units' => 1, 'price' => 2.50, 'barcode' => '7401001000091', 'default_pos' => true, 'sell_online' => false],
                    ['name' => 'Caja x10', 'units' => 10, 'price' => 22.00, 'barcode' => '7401001000092', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-LOR-01', 'days' => 340, 'qty' => 84, 'cost' => 1.0500],
                    ['branch' => $guatemala, 'code' => 'L-LOR-02', 'days' => 24, 'qty' => 15, 'cost' => 1.0500],
                ],
            ],
            [
                'sku' => 'MED-010',
                'name' => 'Jarabe Ambroxol + Clenbuterol 120ml',
                'category' => 'respiratorios-y-antigripales',
                'lab' => 'Roemmers',
                'active_ingredient' => 'Ambroxol / Clenbuterol',
                'base_unit_name' => 'Frasco',
                'min_stock_alert' => 6,
                'requires_prescription' => true,
                'presentations' => [
                    ['name' => 'Frasco 120ml', 'units' => 1, 'price' => 64.00, 'barcode' => '7401001000103', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-AMB-01', 'days' => 85, 'qty' => 14, 'cost' => 34.0000],
                    ['branch' => $guatemala, 'code' => 'L-AMB-02', 'days' => 275, 'qty' => 22, 'cost' => 34.0000],
                ],
            ],
            [
                'sku' => 'MED-011',
                'name' => 'Antigripal Día y Noche',
                'category' => 'respiratorios-y-antigripales',
                'lab' => 'Lancasco',
                'active_ingredient' => 'Paracetamol / Clorfenamina / Fenilefrina',
                'base_unit_name' => 'Sobre',
                'min_stock_alert' => 24,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Sobre (Unidad)', 'units' => 1, 'price' => 3.00, 'barcode' => '7401001000111', 'default_pos' => true, 'sell_online' => false],
                    ['name' => 'Caja x12 Sobres', 'units' => 12, 'price' => 32.50, 'barcode' => '7401001000112', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-ANT-01', 'days' => 50, 'qty' => 48, 'cost' => 1.3333],
                    ['branch' => $guatemala, 'code' => 'L-ANT-02', 'days' => 250, 'qty' => 96, 'cost' => 1.3333],
                ],
            ],
            [
                'sku' => 'MED-012',
                'name' => 'Vitamina C 1000mg + Zinc Efervescente',
                'category' => 'vitaminas-y-suplementos',
                'lab' => 'Bayer',
                'active_ingredient' => 'Ácido Ascórbico / Zinc',
                'base_unit_name' => 'Tubo',
                'min_stock_alert' => 8,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Tubo x10 Tabletas', 'units' => 1, 'price' => 58.00, 'barcode' => '7401001000127', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-VTC-01', 'days' => 365, 'qty' => 32, 'cost' => 31.0000],
                    ['branch' => $guatemala, 'code' => 'L-VTC-02', 'days' => 195, 'qty' => 25, 'cost' => 31.0000],
                ],
            ],
            [
                'sku' => 'MED-013',
                'name' => 'Complejo B Neurotropo',
                'category' => 'vitaminas-y-suplementos',
                'lab' => 'Infasa',
                'active_ingredient' => 'Tiamina / Piridoxina / Cianocobalamina',
                'base_unit_name' => 'Gragea',
                'min_stock_alert' => 20,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Gragea (Unidad)', 'units' => 1, 'price' => 2.60, 'barcode' => '7401001000131', 'default_pos' => false, 'sell_online' => false],
                    ['name' => 'Blíster x10', 'units' => 10, 'price' => 24.50, 'barcode' => '7401001000132', 'default_pos' => true, 'sell_online' => true],
                    ['name' => 'Caja x30', 'units' => 30, 'price' => 69.00, 'barcode' => '7401001000133', 'default_pos' => false, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-CB-01', 'days' => 28, 'qty' => 15, 'cost' => 1.2000],
                    ['branch' => $guatemala, 'code' => 'L-CB-02', 'days' => 310, 'qty' => 90, 'cost' => 1.2000],
                ],
            ],
            [
                'sku' => 'MED-014',
                'name' => 'Crema Clotrimazol 1% + Betametasona 30g',
                'category' => 'dermatologicos-y-cuidado-personal',
                'lab' => 'MK Genéricos',
                'active_ingredient' => 'Clotrimazol / Betametasona',
                'base_unit_name' => 'Tubo',
                'min_stock_alert' => 5,
                'requires_prescription' => true,
                'presentations' => [
                    ['name' => 'Tubo 30g', 'units' => 1, 'price' => 45.00, 'barcode' => '7401001000141', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-CLO-01', 'days' => 230, 'qty' => 19, 'cost' => 22.0000],
                    ['branch' => $guatemala, 'code' => 'L-CLO-02', 'days' => 70, 'qty' => 11, 'cost' => 22.0000],
                ],
            ],
            [
                'sku' => 'MED-015',
                'name' => 'Alcohol Gel Antiséptico 70% 500ml',
                'category' => 'dermatologicos-y-cuidado-personal',
                'lab' => 'Lancasco',
                'active_ingredient' => 'Alcohol Etílico 70%',
                'base_unit_name' => 'Frasco',
                'min_stock_alert' => 12,
                'requires_prescription' => false,
                'presentations' => [
                    ['name' => 'Frasco 500ml', 'units' => 1, 'price' => 29.00, 'barcode' => '7401001000158', 'default_pos' => true, 'sell_online' => true],
                ],
                'batches' => [
                    ['branch' => $sumpango, 'code' => 'L-ALC-01', 'days' => 400, 'qty' => 50, 'cost' => 14.0000],
                    ['branch' => $guatemala, 'code' => 'L-ALC-02', 'days' => 380, 'qty' => 8, 'cost' => 14.0000],
                ],
            ],
        ];

        foreach ($productsData as $item) {
            $firstPres = $item['presentations'][0];
            $product = Product::updateOrCreate(
                ['sku' => $item['sku']],
                [
                    'category_id' => $categories[$item['category']]->id,
                    'laboratory_id' => $labs[$item['lab']]->id,
                    'barcode' => $firstPres['barcode'],
                    'name' => $item['name'],
                    'slug' => Str::slug($item['name']),
                    'active_ingredient' => $item['active_ingredient'],
                    'base_unit_name' => $item['base_unit_name'],
                    'description' => 'Producto farmacéutico de prueba para venta fraccionada e inventario FEFO.',
                    'price' => $firstPres['price'],
                    'requires_prescription' => $item['requires_prescription'],
                    'min_stock_alert' => $item['min_stock_alert'],
                    'is_active' => true,
                ]
            );

            foreach ($item['presentations'] as $pres) {
                ProductPresentation::updateOrCreate(
                    ['product_id' => $product->id, 'name' => $pres['name']],
                    [
                        'units_per_pack' => $pres['units'],
                        'barcode' => $pres['barcode'],
                        'price' => $pres['price'],
                        'is_default_pos' => $pres['default_pos'],
                        'sell_online' => $pres['sell_online'],
                        'is_active' => true,
                    ]
                );
            }

            foreach ($item['batches'] as $batchData) {
                $batch = InventoryBatch::updateOrCreate(
                    [
                        'branch_id' => $batchData['branch']->id,
                        'product_id' => $product->id,
                        'batch_number' => $batchData['code'],
                    ],
                    [
                        'expiration_date' => now()->addDays($batchData['days'])->toDateString(),
                        'quantity' => $batchData['qty'],
                        'cost_price' => $batchData['cost'],
                    ]
                );

                InventoryMovement::firstOrCreate(
                    [
                        'branch_id' => $batch->branch_id,
                        'inventory_batch_id' => $batch->id,
                        'type' => 'entrada',
                    ],
                    [
                        'user_id' => $admin->id,
                        'quantity' => $batch->quantity,
                        'notes' => 'Carga inicial de inventario en unidades base (Seeder)',
                    ]
                );
            }
        }
    }
}
