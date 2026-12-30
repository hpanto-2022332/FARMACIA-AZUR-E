<?php

namespace Tests\Feature;

use App\Contracts\FelProviderInterface;
use App\Filament\Resources\CashSessionResource;
use App\Filament\Resources\InventoryBatchResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\UserResource;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\Discount;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\Laboratory;
use App\Models\MonthlyClosing;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Models\User;
use App\Services\CashSessionService;
use App\Services\DiscountService;
use App\Services\FelService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Support\BranchContext;
use App\Support\StockAlerts;
use Filament\Panel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PharmacyCoreFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $sumpango;

    protected Branch $guatemala;

    protected User $superAdmin;

    protected User $empleadaSum;

    protected Category $category;

    protected Laboratory $laboratory;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'supervisora', 'empleada'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->sumpango = Branch::create(['code' => 'SUM-01', 'name' => 'Sucursal Sumpango', 'is_active' => true]);
        $this->guatemala = Branch::create(['code' => 'GUA-01', 'name' => 'Sucursal Guatemala', 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'admin',
            'email' => 'admin@test.local',
            'password' => 'Secret123!',
            'branch_id' => null,
            'is_active' => true,
        ]);
        $this->superAdmin->syncRoles(['super_admin']);

        $this->empleadaSum = User::create([
            'name' => 'Empleada SUM',
            'username' => 'empleada_sum',
            'email' => 'emp@test.local',
            'password' => 'Secret123!',
            'branch_id' => $this->sumpango->id,
            'is_active' => true,
        ]);
        $this->empleadaSum->syncRoles(['empleada']);

        $this->category = Category::create(['name' => 'Analgésicos', 'slug' => 'analgesicos']);
        $this->laboratory = Laboratory::create(['name' => 'Bayer']);

        StockAlerts::flushCache();
    }

    protected function createProductWithPresentation(string $name, float $price = 10.00, int $minAlert = 10): array
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'laboratory_id' => $this->laboratory->id,
            'name' => $name,
            'price' => $price,
            'min_stock_alert' => $minAlert,
            'alert_quantity' => $minAlert,
            'alert_unit' => 'unidad',
            'is_active' => true,
        ]);

        $presentation = ProductPresentation::create([
            'product_id' => $product->id,
            'name' => 'Unidad',
            'pack_type' => 'unidad',
            'units_per_pack' => 1,
            'price' => $price,
            'is_default_pos' => true,
            'is_active' => true,
        ]);

        return [$product, $presentation];
    }

    public function test_employee_cannot_open_session_or_sell_in_another_branch(): void
    {
        [$product, $pres] = $this->createProductWithPresentation('Aspirina');
        InventoryBatch::create([
            'branch_id' => $this->guatemala->id,
            'product_id' => $product->id,
            'batch_number' => 'L-GUA',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 50,
            'cost_price' => 4,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(CashSessionService::class)->openSession($this->guatemala->id, $this->empleadaSum->id, 100.00);
    }

    public function test_user_permissions_fail_closed_without_role_or_branch(): void
    {
        $orphan = User::create([
            'name' => 'Orphan User',
            'username' => 'orphan',
            'email' => 'orphan@test.local',
            'password' => 'Secret123!',
            'branch_id' => null,
            'is_active' => true,
        ]);

        $this->assertFalse($orphan->hasGlobalBranchAccess());
        $this->assertFalse($orphan->canAccessPanel(Panel::make()->id('admin')));
        $this->assertTrue($this->empleadaSum->canAccessPanel(Panel::make()->id('admin')));
        $this->assertTrue($this->superAdmin->hasGlobalBranchAccess());
    }

    public function test_pos_sale_requires_open_cash_session(): void
    {
        [$product, $pres] = $this->createProductWithPresentation('Ibuprofeno');
        InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-SUM',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 50,
            'cost_price' => 3,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 10.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 1]],
        ], $this->empleadaSum->id);
    }

    public function test_pos_sale_deducts_fefo_skips_expired_and_reconciles_blind_cash(): void
    {
        [$product, $pres] = $this->createProductWithPresentation('Paracetamol', 10.00);

        $expired = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-EXP',
            'expiration_date' => now()->subDay()->toDateString(),
            'quantity' => 20,
            'cost_price' => 2,
        ]);
        $soon = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-SOON',
            'expiration_date' => now()->addDays(15)->toDateString(),
            'quantity' => 3,
            'cost_price' => 3,
        ]);
        $later = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-LATER',
            'expiration_date' => now()->addDays(90)->toDateString(),
            'quantity' => 10,
            'cost_price' => 4,
        ]);

        $cashService = app(CashSessionService::class);
        $session = $cashService->openSession($this->sumpango->id, $this->empleadaSum->id, 100.00);

        $order = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 100.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 5]],
        ], $this->empleadaSum->id);

        $this->assertSame($session->id, $order->cash_session_id);
        $this->assertMatchesRegularExpression('/^POS-0\d-\d{14}-[A-Z0-9]{6}$/', $order->order_number);
        $this->assertSame(20, $expired->fresh()->quantity);
        $this->assertSame(0, $soon->fresh()->quantity);
        $this->assertSame(8, $later->fresh()->quantity);
        $this->assertEqualsWithDelta(150.00, $cashService->calculateExpectedCash($session), 0.01);
    }

    public function test_void_sale_restores_batch_and_blocks_voiding_closed_month(): void
    {
        [$product, $pres] = $this->createProductWithPresentation('Vitamina C', 20.00);
        $batch = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-VIT',
            'expiration_date' => now()->addMonths(8)->toDateString(),
            'quantity' => 10,
            'cost_price' => 8,
        ]);

        $cashService = app(CashSessionService::class);
        $cashService->openSession($this->sumpango->id, $this->superAdmin->id, 0.00);

        $order = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 40.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 2]],
        ], $this->superAdmin->id);

        $this->assertSame(8, $batch->fresh()->quantity);

        $voided = app(OrderService::class)->voidPosSale($order, $this->superAdmin, 'Error de cobro');
        $this->assertSame('anulado', $voided->order_status);
        $this->assertSame(10, $batch->fresh()->quantity);

        // Segunda venta en mes ya cerrado: debe rechazarse anulación.
        $order2 = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 20.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 1]],
        ], $this->superAdmin->id);

        MonthlyClosing::create([
            'branch_id' => $this->sumpango->id,
            'closed_by' => $this->superAdmin->id,
            'year' => (int) now()->year,
            'month' => (int) now()->month,
            'orders_count' => 1,
            'voided_orders_count' => 0,
            'gross_sales' => 20,
            'net_sales' => 20,
            'voided_sales' => 0,
            'taxable_base' => 17.86,
            'iva_amount' => 2.14,
            'cash_sales' => 20,
            'card_sales' => 0,
            'transfer_sales' => 0,
            'cash_ingresos' => 0,
            'cash_retiros' => 0,
            'cash_difference_total' => 0,
            'closed_at' => now(),
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(OrderService::class)->voidPosSale($order2, $this->superAdmin, 'Intento en mes cerrado');
    }

    public function test_fel_enforces_cf_limit_on_certify_and_retry_and_handles_cancel_failure(): void
    {
        [$product, $pres] = $this->createProductWithPresentation('Antibiótico Premium', 2600.00);
        InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-FEL',
            'expiration_date' => now()->addYear()->toDateString(),
            'quantity' => 5,
            'cost_price' => 1000,
        ]);

        app(CashSessionService::class)->openSession($this->sumpango->id, $this->superAdmin->id, 0.00);
        $order = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 2600.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 1]],
            'emit_fel' => false,
        ], $this->superAdmin->id);

        $fel = app(FelService::class);
        $invoice = $fel->certifyOrder($order, 'CF', 'Consumidor Final');
        $this->assertSame('failed', $invoice->fel_status);

        // Retry keeping C/F must ALSO fail validation!
        $retried = $fel->retryCertification($invoice, 'C/F', 'Consumidor Final');
        $this->assertSame('failed', $retried->fel_status);

        // Simulate provider failure on cancelInvoice: must NOT throw 500!
        $certified = Invoice::find($invoice->id);
        $certified->update(['fel_status' => 'certified']);

        $failingProvider = new class implements FelProviderInterface {
            public function lookupNit(string $nitOrCui): array { return ['found' => false, 'nit' => $nitOrCui, 'name' => '', 'address' => '']; }
            public function certifyOrder(Order $order, Invoice $invoice): array { return []; }
            public function cancelInvoice(Invoice $invoice, string $reason): array { throw new RuntimeException('SAT offline'); }
            public function emitCreditNote(Invoice $originalInvoice, float $amount, string $reason): array { return []; }
        };

        $felFailing = new FelService($failingProvider);
        $result = $felFailing->cancelInvoice($certified, 'Prueba fallo');
        $this->assertSame('certified', $result->fel_status);
        $this->assertStringContainsString('SAT offline', (string) $result->fel_error_message);
    }

    public function test_stock_alerts_include_zero_stock_and_expired_only_products(): void
    {
        [$prodZero] = $this->createProductWithPresentation('Agotado Total', 10.00, 5);
        BranchProduct::create(['branch_id' => $this->sumpango->id, 'product_id' => $prodZero->id, 'is_available' => true]);

        [$prodExpired] = $this->createProductWithPresentation('Solo Vencido', 10.00, 5);
        BranchProduct::create(['branch_id' => $this->sumpango->id, 'product_id' => $prodExpired->id, 'is_available' => true]);
        InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $prodExpired->id,
            'batch_number' => 'L-OLD',
            'expiration_date' => now()->subDays(2)->toDateString(),
            'quantity' => 50,
            'cost_price' => 2,
        ]);

        StockAlerts::flushCache();
        $rows = StockAlerts::lowStockRows($this->sumpango->id);

        $this->assertTrue($rows->contains(fn ($r) => (int) $r->product_id === $prodZero->id && (int) $r->stock_base === 0));
        $this->assertTrue($rows->contains(fn ($r) => (int) $r->product_id === $prodExpired->id && (int) $r->stock_base === 0));
    }

    public function test_monthly_closing_prevents_duplicate_period_for_same_branch(): void
    {
        MonthlyClosing::create([
            'branch_id' => null,
            'closed_by' => $this->superAdmin->id,
            'year' => 2026,
            'month' => 11,
            'orders_count' => 0,
            'voided_orders_count' => 0,
            'gross_sales' => 0,
            'net_sales' => 0,
            'voided_sales' => 0,
            'taxable_base' => 0,
            'iva_amount' => 0,
            'cash_sales' => 0,
            'card_sales' => 0,
            'transfer_sales' => 0,
            'cash_ingresos' => 0,
            'cash_retiros' => 0,
            'cash_difference_total' => 0,
            'closed_at' => now(),
        ]);

        $this->expectException(QueryException::class);
        MonthlyClosing::create([
            'branch_id' => null,
            'closed_by' => $this->superAdmin->id,
            'year' => 2026,
            'month' => 11,
            'orders_count' => 0,
            'voided_orders_count' => 0,
            'gross_sales' => 0,
            'net_sales' => 0,
            'voided_sales' => 0,
            'taxable_base' => 0,
            'iva_amount' => 0,
            'cash_sales' => 0,
            'card_sales' => 0,
            'transfer_sales' => 0,
            'cash_ingresos' => 0,
            'cash_retiros' => 0,
            'cash_difference_total' => 0,
            'closed_at' => now(),
        ]);
    }

    public function test_bundle_offer_3_blisters_for_10_applies_multiples_and_rejects_wrong_pack(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'laboratory_id' => $this->laboratory->id,
            'name' => 'Acetaminofén Gripe',
            'pharmaceutical_form' => 'tabletas',
            'units_per_blister' => 10,
            'blisters_per_box' => 10,
            'units_per_box' => 100,
            'price' => 4.00,
            'min_stock_alert' => 10,
            'alert_quantity' => 10,
            'alert_unit' => 'unidad',
            'is_active' => true,
        ]);

        $unitPres = ProductPresentation::create([
            'product_id' => $product->id,
            'name' => 'Unidad',
            'pack_type' => 'unidad',
            'units_per_pack' => 1,
            'price' => 0.75,
            'is_active' => true,
        ]);

        $blisterPres = ProductPresentation::create([
            'product_id' => $product->id,
            'name' => 'Blíster x10',
            'pack_type' => 'blister',
            'units_per_pack' => 10,
            'price' => 4.00,
            'is_default_pos' => true,
            'is_active' => true,
        ]);

        InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-BLIS',
            'expiration_date' => now()->addMonths(10)->toDateString(),
            'quantity' => 100,
            'cost_price' => 0.20,
        ]);

        $offer = Discount::create([
            'name' => '3 Blísters x Q10',
            'description' => 'Lleva 3 blísters participantes por Q10.00.',
            'type' => 'bundle_price',
            'value' => 10.00,
            'bundle_quantity' => 3,
            'pack_type' => 'blister',
            'scope' => 'producto',
            'branch_id' => $this->sumpango->id,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);
        $offer->products()->sync([$product->id]);

        $this->assertSame('3 blísters x Q10.00', $offer->formatValueLabel());

        $discountService = app(DiscountService::class);
        $twoEval = $discountService->evaluateForCart([[
            'product_id' => $product->id,
            'product_presentation_id' => $blisterPres->id,
            'pack_type' => 'blister',
            'quantity' => 2,
            'unit_price' => 4.00,
            'line_subtotal' => 8.00,
        ]], $this->sumpango->id, 8.00)->firstWhere('id', $offer->id);
        $this->assertFalse($twoEval['eligible']);

        app(CashSessionService::class)->openSession($this->sumpango->id, $this->empleadaSum->id, 0.00);

        $order3 = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'discount_id' => $offer->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 10.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $blisterPres->id, 'quantity' => 3]],
        ], $this->empleadaSum->id);
        $this->assertEqualsWithDelta(12.00, (float) $order3->subtotal, 0.01);
        $this->assertEqualsWithDelta(2.00, (float) $order3->discount_amount, 0.01);
        $this->assertEqualsWithDelta(10.00, (float) $order3->total, 0.01);

        $order6 = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'discount_id' => $offer->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 20.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $blisterPres->id, 'quantity' => 6]],
        ], $this->empleadaSum->id);
        $this->assertEqualsWithDelta(24.00, (float) $order6->subtotal, 0.01);
        $this->assertEqualsWithDelta(4.00, (float) $order6->discount_amount, 0.01);
        $this->assertEqualsWithDelta(20.00, (float) $order6->total, 0.01);

        // Presentación incorrecta (unidades sueltas en lugar de blíster) debe fallar.
        $this->expectException(InvalidArgumentException::class);
        app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'discount_id' => $offer->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 10.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $unitPres->id, 'quantity' => 3]],
        ], $this->empleadaSum->id);
    }

    public function test_bundle_offer_allows_mixing_flavors_across_participating_products(): void
    {
        [$sueroFresa, $presFresa] = $this->createProductWithPresentation('Suero Oral Fresa', 15.00);
        [$sueroCoco, $presCoco] = $this->createProductWithPresentation('Suero Oral Coco', 15.00);

        $batchFresa = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $sueroFresa->id,
            'batch_number' => 'L-FRE',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 5,
            'cost_price' => 8.00,
        ]);
        $batchCoco = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $sueroCoco->id,
            'batch_number' => 'L-COC',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 5,
            'cost_price' => 8.00,
        ]);

        $offer = Discount::create([
            'name' => '2 Sueros x Q25',
            'description' => 'Combina sabores participantes (Fresa o Coco).',
            'type' => 'bundle_price',
            'value' => 25.00,
            'bundle_quantity' => 2,
            'pack_type' => 'unidad',
            'scope' => 'producto',
            'branch_id' => $this->sumpango->id,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);
        $offer->products()->sync([$sueroFresa->id, $sueroCoco->id]);

        app(CashSessionService::class)->openSession($this->sumpango->id, $this->empleadaSum->id, 0.00);

        $order = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'discount_id' => $offer->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 25.00]],
            'items' => [
                ['product_id' => $sueroFresa->id, 'product_presentation_id' => $presFresa->id, 'quantity' => 1],
                ['product_id' => $sueroCoco->id, 'product_presentation_id' => $presCoco->id, 'quantity' => 1],
            ],
        ], $this->empleadaSum->id);

        $this->assertEqualsWithDelta(30.00, (float) $order->subtotal, 0.01);
        $this->assertEqualsWithDelta(5.00, (float) $order->discount_amount, 0.01);
        $this->assertEqualsWithDelta(25.00, (float) $order->total, 0.01);
        $this->assertSame(4, $batchFresa->fresh()->quantity);
        $this->assertSame(4, $batchCoco->fresh()->quantity);
    }

    public function test_batch_scoped_offer_deducts_exact_batch_and_enforces_batch_rules(): void
    {
        [$suero, $pres] = $this->createProductWithPresentation('Suero Oral Uva', 15.00);

        // Lote más antiguo (debería salir primero por FEFO normal, pero NO participa en la oferta).
        $olderBatch = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $suero->id,
            'batch_number' => 'L-OLD-FEFO',
            'expiration_date' => now()->addDays(20)->toDateString(),
            'quantity' => 10,
            'cost_price' => 7.00,
        ]);

        // Lote promocional con vencimiento posterior.
        $promoBatch = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $suero->id,
            'batch_number' => 'L-PROMO-UVA',
            'expiration_date' => now()->addDays(120)->toDateString(),
            'quantity' => 3,
            'cost_price' => 7.00,
        ]);

        $batchOffer = Discount::create([
            'name' => 'Oferta Lote Uva',
            'description' => 'Solo aplica al lote promocional L-PROMO-UVA.',
            'type' => 'fixed',
            'value' => 5.00,
            'scope' => 'lote',
            'branch_id' => $this->sumpango->id,
            'is_active' => true,
            'created_by' => $this->superAdmin->id,
        ]);
        $batchOffer->inventoryBatches()->sync([$promoBatch->id]);

        app(CashSessionService::class)->openSession($this->sumpango->id, $this->empleadaSum->id, 0.00);

        // 1. Venta eligiendo lote promocional: descuenta del lote exacto (no del olderBatch).
        $order = app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'discount_id' => $batchOffer->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 10.00]],
            'items' => [[
                'product_id' => $suero->id,
                'product_presentation_id' => $pres->id,
                'inventory_batch_id' => $promoBatch->id,
                'quantity' => 1,
            ]],
        ], $this->empleadaSum->id);

        $this->assertEqualsWithDelta(10.00, (float) $order->total, 0.01);
        $this->assertEqualsWithDelta(5.00, (float) $order->discount_amount, 0.01);
        $this->assertSame(10, $olderBatch->fresh()->quantity);
        $this->assertSame(2, $promoBatch->fresh()->quantity);

        // 2. Intentar aplicar la oferta usando el lote NO participante debe fallar.
        try {
            app(OrderService::class)->processPosSale([
                'branch_id' => $this->sumpango->id,
                'discount_id' => $batchOffer->id,
                'payments' => [['payment_method' => 'efectivo', 'amount' => 15.00]],
                'items' => [[
                    'product_id' => $suero->id,
                    'product_presentation_id' => $pres->id,
                    'inventory_batch_id' => $olderBatch->id,
                    'quantity' => 1,
                ]],
            ], $this->empleadaSum->id);
            $this->fail('Debió rechazar la oferta para un lote no participante.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('lote', mb_strtolower($e->getMessage()));
        }

        // 3. Intentar sobrevender el lote específico (quedan 2 u., se piden 3) debe fallar.
        $this->expectException(InvalidArgumentException::class);
        app(OrderService::class)->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 45.00]],
            'items' => [[
                'product_id' => $suero->id,
                'product_presentation_id' => $pres->id,
                'inventory_batch_id' => $promoBatch->id,
                'quantity' => 3,
            ]],
        ], $this->empleadaSum->id);
    }

    public function test_set_batch_exact_stock_corrects_count_logs_kardex_and_enforces_branch(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'laboratory_id' => $this->laboratory->id,
            'name' => 'Amoxicilina 500mg',
            'pharmaceutical_form' => 'polvo_sobre',
            'units_per_box' => 10,
            'price' => 5.00,
            'min_stock_alert' => 5,
            'alert_quantity' => 5,
            'alert_unit' => 'unidad',
            'is_active' => true,
        ]);

        $batchSum = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-CORR-SUM',
            'expiration_date' => now()->addMonths(8)->toDateString(),
            'quantity' => 70, // 7 cajas x 10
            'cost_price' => 2.50,
        ]);

        $batchGua = InventoryBatch::create([
            'branch_id' => $this->guatemala->id,
            'product_id' => $product->id,
            'batch_number' => 'L-CORR-GUA',
            'expiration_date' => now()->addMonths(8)->toDateString(),
            'quantity' => 20,
            'cost_price' => 2.50,
        ]);

        $service = app(InventoryService::class);

        // 1. Contó 7 cajas y en realidad vinieron 6 cajas (70 -> 60, delta -10).
        $res1 = $service->setBatchExactStock($batchSum->id, 6, 0, 0, $this->empleadaSum->id, 'Vinieron 6 cajas en vez de 7');
        $this->assertSame(70, $res1['previous']);
        $this->assertSame(60, $res1['new']);
        $this->assertSame(-10, $res1['delta']);
        $this->assertSame(60, $batchSum->fresh()->quantity);
        $this->assertSame(['boxes' => 6, 'blisters' => 0, 'units' => 0], $product->decomposeBaseUnits(60));

        $mov = InventoryMovement::query()
            ->where('inventory_batch_id', $batchSum->id)
            ->where('type', 'ajuste')
            ->latest('id')
            ->first();
        $this->assertNotNull($mov);
        $this->assertSame(-10, (int) $mov->quantity);

        // 2. Aumentar stock (60 -> 63) y corregir a 0.
        $res2 = $service->setBatchExactStock($batchSum->id, 6, 0, 3, $this->empleadaSum->id, 'Aparecieron 3 sobres sueltos');
        $this->assertSame(3, $res2['delta']);
        $this->assertSame(63, $batchSum->fresh()->quantity);

        $res3 = $service->setBatchExactStock($batchSum->id, 0, 0, 0, $this->empleadaSum->id, 'Lote vacío tras conteo');
        $this->assertSame(-63, $res3['delta']);
        $this->assertSame(0, $batchSum->fresh()->quantity);

        // 3. Empleada de Sumpango no puede corregir lote de Guatemala.
        $this->expectException(InvalidArgumentException::class);
        $service->setBatchExactStock($batchGua->id, 1, 0, 0, $this->empleadaSum->id, 'Intento otra sede');
    }

    public function test_strict_branch_isolation_for_employees_across_inventory_products_and_access(): void
    {
        $empleadaGua = User::create([
            'name' => 'Empleada GUA',
            'username' => 'empleada_gua',
            'email' => 'emp_gua@test.local',
            'password' => 'Secret123!',
            'branch_id' => $this->guatemala->id,
            'is_active' => true,
        ]);
        $empleadaGua->syncRoles(['empleada']);

        [$prodSum] = $this->createProductWithPresentation('Exclusivo Sumpango', 12.00);
        BranchProduct::create(['branch_id' => $this->sumpango->id, 'product_id' => $prodSum->id, 'is_available' => true]);
        $batchSum = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $prodSum->id,
            'batch_number' => 'L-ONLY-SUM',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 15,
            'cost_price' => 5,
        ]);

        [$prodGua] = $this->createProductWithPresentation('Exclusivo Capital', 18.00);
        BranchProduct::create(['branch_id' => $this->guatemala->id, 'product_id' => $prodGua->id, 'is_available' => true]);
        $batchGua = InventoryBatch::create([
            'branch_id' => $this->guatemala->id,
            'product_id' => $prodGua->id,
            'batch_number' => 'L-ONLY-GUA',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 20,
            'cost_price' => 7,
        ]);

        // 1. Scope forBranch separa estrictamente productos por sede.
        $sumIds = Product::query()->forBranch($this->sumpango->id)->pluck('id')->all();
        $guaIds = Product::query()->forBranch($this->guatemala->id)->pluck('id')->all();
        $this->assertContains($prodSum->id, $sumIds);
        $this->assertNotContains($prodGua->id, $sumIds);
        $this->assertContains($prodGua->id, $guaIds);
        $this->assertNotContains($prodSum->id, $guaIds);

        // 2. Permisos canEdit en ProductResource e InventoryBatchResource.
        $this->actingAs($this->empleadaSum);
        $this->assertTrue(ProductResource::canEdit($prodSum));
        $this->assertFalse(ProductResource::canEdit($prodGua));
        $this->assertTrue(InventoryBatchResource::canEdit($batchSum));
        $this->assertFalse(InventoryBatchResource::canEdit($batchGua));

        $this->actingAs($empleadaGua);
        $this->assertTrue(ProductResource::canEdit($prodGua));
        $this->assertFalse(ProductResource::canEdit($prodSum));
        $this->assertTrue(InventoryBatchResource::canEdit($batchGua));
        $this->assertFalse(InventoryBatchResource::canEdit($batchSum));

        // 3. InventoryService bloquea modificaciones cruzadas en servidor.
        $service = app(InventoryService::class);
        foreach ([
            fn () => $service->registerBatchEntry([
                'branch_id' => $this->guatemala->id,
                'product_id' => $prodGua->id,
                'batch_number' => 'L-HACK',
                'expiration_date' => now()->addMonths(6)->toDateString(),
                'quantity' => 5,
                'cost_price' => 1,
            ], $this->empleadaSum->id),
            fn () => $service->registerStockByPacks([
                'branch_id' => $this->guatemala->id,
                'product_id' => $prodGua->id,
                'units' => 3,
                'batch_number' => 'L-HACK2',
                'expiration_date' => now()->addMonths(6)->toDateString(),
            ], $this->empleadaSum->id),
            fn () => $service->adjustBatchStock($batchGua->id, 1, 'entrada', $this->empleadaSum->id, 'Intento cruzado'),
            fn () => $service->adjustBatchStock($batchSum->id, 1, 'entrada', $empleadaGua->id, 'Intento cruzado'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('InventoryService debió bloquear acceso a otra sucursal.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('sucursal', mb_strtolower($e->getMessage()));
            }
        }

        // 4. Fail-closed: empleada sin branch_id no puede ingresar al panel.
        $unassignedEmployee = User::create([
            'name' => 'Empleada Sin Sede',
            'username' => 'empleada_sinsede',
            'email' => 'sinsede@test.local',
            'password' => 'Secret123!',
            'branch_id' => null,
            'is_active' => true,
        ]);
        $unassignedEmployee->syncRoles(['empleada']);

        $this->assertFalse($unassignedEmployee->canAccessBranch($this->sumpango->id));
        $this->assertFalse($unassignedEmployee->canAccessPanel(Panel::make()->id('admin')));
    }

    public function test_employee_can_print_own_branch_receipt_but_not_other_employee_or_branch(): void
    {
        $empleadaGua = User::create([
            'name' => 'Empleada GUA',
            'username' => 'empleada_gua_rec',
            'email' => 'emp_gua_rec@test.local',
            'password' => 'Secret123!',
            'branch_id' => $this->guatemala->id,
            'is_active' => true,
        ]);
        $empleadaGua->syncRoles(['empleada']);

        [$product, $pres] = $this->createProductWithPresentation('Vitamina B12', 25.00);
        InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $product->id,
            'batch_number' => 'L-REC-SUM',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 20,
            'cost_price' => 10,
        ]);
        InventoryBatch::create([
            'branch_id' => $this->guatemala->id,
            'product_id' => $product->id,
            'batch_number' => 'L-REC-GUA',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 20,
            'cost_price' => 10,
        ]);

        $cashService = app(CashSessionService::class);
        $orderService = app(OrderService::class);

        $cashService->openSession($this->sumpango->id, $this->empleadaSum->id, 0);
        $orderOwn = $orderService->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 25.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 1]],
        ], $this->empleadaSum->id);

        $cashService->openSession($this->sumpango->id, $this->superAdmin->id, 0);
        $orderAdmin = $orderService->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 25.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 1]],
        ], $this->superAdmin->id);

        $cashService->openSession($this->guatemala->id, $empleadaGua->id, 0);
        $orderOtherBranch = $orderService->processPosSale([
            'branch_id' => $this->guatemala->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 25.00]],
            'items' => [['product_id' => $product->id, 'product_presentation_id' => $pres->id, 'quantity' => 1]],
        ], $empleadaGua->id);

        // Empleada puede imprimir su propio recibo de su sede, NO el de otro cajero ni otra sede.
        $this->actingAs($this->empleadaSum)
            ->get(route('pos.orders.receipt', $orderOwn))
            ->assertOk()
            ->assertSee('RECIBO DE COMPRA')
            ->assertSee('Imprimir Recibo');

        $this->actingAs($this->empleadaSum)
            ->get(route('pos.orders.receipt', $orderAdmin))
            ->assertForbidden();

        $this->actingAs($this->empleadaSum)
            ->get(route('pos.orders.receipt', $orderOtherBranch))
            ->assertForbidden();

        // Super Admin puede imprimir todos.
        $this->actingAs($this->superAdmin)
            ->get(route('pos.orders.receipt', $orderOwn))
            ->assertOk();
        $this->actingAs($this->superAdmin)
            ->get(route('pos.orders.receipt', $orderOtherBranch))
            ->assertOk();
    }

    public function test_global_branch_context_switcher_filters_queries_and_blocks_employees(): void
    {
        $empleadaGua = User::create([
            'name' => 'Empleada Capital',
            'username' => 'empleada_cap_ctx',
            'email' => 'emp_cap_ctx@test.local',
            'password' => 'Secret123!',
            'branch_id' => $this->guatemala->id,
            'is_active' => true,
        ]);
        $empleadaGua->syncRoles(['empleada']);

        [$prodSum] = $this->createProductWithPresentation('Producto Sumpango CTX', 10.00);
        BranchProduct::create(['branch_id' => $this->sumpango->id, 'product_id' => $prodSum->id, 'is_available' => true]);
        $batchSum = InventoryBatch::create([
            'branch_id' => $this->sumpango->id,
            'product_id' => $prodSum->id,
            'batch_number' => 'L-CTX-SUM',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 10,
            'cost_price' => 4,
        ]);

        [$prodGua] = $this->createProductWithPresentation('Producto Capital CTX', 15.00);
        BranchProduct::create(['branch_id' => $this->guatemala->id, 'product_id' => $prodGua->id, 'is_available' => true]);
        $batchGua = InventoryBatch::create([
            'branch_id' => $this->guatemala->id,
            'product_id' => $prodGua->id,
            'batch_number' => 'L-CTX-GUA',
            'expiration_date' => now()->addMonths(6)->toDateString(),
            'quantity' => 12,
            'cost_price' => 6,
        ]);

        // Super Admin cambia a Sumpango.
        $this->actingAs($this->superAdmin)
            ->post(route('admin.branch-context.switch'), ['branch_id' => $this->sumpango->id])
            ->assertRedirect();

        $this->assertSame($this->sumpango->id, BranchContext::activeBranchId());
        $this->assertSame([$prodSum->id], ProductResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$batchSum->id], InventoryBatchResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$this->empleadaSum->id], UserResource::getEloquentQuery()->pluck('id')->all());

        // Super Admin cambia a La Capital (Guatemala).
        $this->actingAs($this->superAdmin)
            ->post(route('admin.branch-context.switch'), ['branch_id' => $this->guatemala->id])
            ->assertRedirect();

        $this->assertSame($this->guatemala->id, BranchContext::activeBranchId());
        $this->assertSame([$prodGua->id], ProductResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$batchGua->id], InventoryBatchResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$empleadaGua->id], UserResource::getEloquentQuery()->pluck('id')->all());

        // Super Admin vuelve a Ambas (null).
        $this->actingAs($this->superAdmin)
            ->post(route('admin.branch-context.switch'), ['branch_id' => ''])
            ->assertRedirect();

        $this->assertNull(BranchContext::activeBranchId());
        $allProducts = ProductResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($prodSum->id, $allProducts);
        $this->assertContains($prodGua->id, $allProducts);
        $this->assertGreaterThanOrEqual(3, UserResource::getEloquentQuery()->count());

        // Empleada recibe 403 al intentar cambiar de sede y sigue atada a la suya.
        $this->actingAs($this->empleadaSum)
            ->post(route('admin.branch-context.switch'), ['branch_id' => $this->guatemala->id])
            ->assertForbidden();

        $this->assertSame($this->sumpango->id, BranchContext::activeBranchId($this->empleadaSum));
    }

    public function test_cash_sessions_isolate_coworkers_and_track_withdrawal_user_details(): void
    {
        $empleada2Sum = User::create([
            'name' => 'Empleada 2 SUM',
            'username' => 'empleada2_sum',
            'email' => 'emp2_sum@test.local',
            'password' => 'Secret123!',
            'branch_id' => $this->sumpango->id,
            'is_active' => true,
        ]);
        $empleada2Sum->syncRoles(['empleada']);

        $cashService = app(CashSessionService::class);
        $session1 = $cashService->openSession($this->sumpango->id, $this->empleadaSum->id, 200.00);
        $session2 = $cashService->openSession($this->sumpango->id, $empleada2Sum->id, 150.00);

        // Retiro propio y retiro por Super Admin en el turno de empleadaSum.
        $cashService->recordMovement($session1, $this->empleadaSum->id, 'retiro', 25.00, 'Compra de bolsas');
        $cashService->recordMovement($session1, $this->superAdmin->id, 'retiro', 50.00, 'Pago mensajería');

        // 1. Cada empleada solo ve SU propio turno (no el de su compañera de la misma sede).
        $this->actingAs($this->empleadaSum);
        $this->assertSame([$session1->id], CashSessionResource::getEloquentQuery()->pluck('id')->all());

        $this->actingAs($empleada2Sum);
        $this->assertSame([$session2->id], CashSessionResource::getEloquentQuery()->pluck('id')->all());

        // Super Admin ve ambos turnos.
        $this->actingAs($this->superAdmin);
        $adminIds = CashSessionResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($session1->id, $adminIds);
        $this->assertContains($session2->id, $adminIds);

        // 2. Empleada 2 NO puede registrar retiros en el turno de empleada 1.
        try {
            $cashService->recordMovement($session1, $empleada2Sum->id, 'retiro', 10.00, 'Intento ajeno');
            $this->fail('Debió bloquear el retiro en turno de otra empleada.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('otra empleada', mb_strtolower($e->getMessage()));
        }

        // 3. El resumen y el Corte Z incluyen nombre y @usuario de quien hizo cada retiro.
        $summary = $cashService->buildSessionSummary($session1);
        $this->assertEqualsWithDelta(75.00, (float) $summary['retiros_total'], 0.01);
        $authorUsernames = $summary['movements']->map(fn ($m) => $m->user?->username)->all();
        $this->assertContains($this->empleadaSum->username, $authorUsernames);
        $this->assertContains($this->superAdmin->username, $authorUsernames);

        $this->actingAs($this->empleadaSum)
            ->get(route('pos.cash-sessions.corte-z', $session1))
            ->assertOk()
            ->assertSee($this->empleadaSum->name)
            ->assertSee('@' . $this->empleadaSum->username)
            ->assertSee($this->superAdmin->name)
            ->assertSee('@' . $this->superAdmin->username);
    }

    public function test_pos_live_session_stats_accumulate_sales_and_register_small_withdrawals(): void
    {
        [$prod1, $pres1] = $this->createProductWithPresentation('Suero Fresa POS', 15.00);
        [$prod2, $pres2] = $this->createProductWithPresentation('Suero Uva POS', 25.00);

        foreach ([$prod1, $prod2] as $prod) {
            InventoryBatch::create([
                'branch_id' => $this->sumpango->id,
                'product_id' => $prod->id,
                'batch_number' => 'L-POS-' . $prod->id,
                'expiration_date' => now()->addMonths(6)->toDateString(),
                'quantity' => 10,
                'cost_price' => 5,
            ]);
        }

        $cashService = app(CashSessionService::class);
        $orderService = app(OrderService::class);
        $session = $cashService->openSession($this->sumpango->id, $this->empleadaSum->id, 100.00);

        $orderService->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 15.00]],
            'items' => [['product_id' => $prod1->id, 'product_presentation_id' => $pres1->id, 'quantity' => 1]],
        ], $this->empleadaSum->id);

        $orderService->processPosSale([
            'branch_id' => $this->sumpango->id,
            'payments' => [['payment_method' => 'efectivo', 'amount' => 25.00]],
            'items' => [['product_id' => $prod2->id, 'product_presentation_id' => $pres2->id, 'quantity' => 1]],
        ], $this->empleadaSum->id);

        $cashService->recordMovement($session, $this->empleadaSum->id, 'retiro', 2.00, 'Compra de agua');

        $salesRow = Order::query()
            ->where('cash_session_id', $session->id)
            ->where('order_status', 'completado')
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total_sales')
            ->first();

        $this->assertSame(2, (int) $salesRow->orders_count);
        $this->assertEqualsWithDelta(40.00, (float) $salesRow->total_sales, 0.01);

        $movement = $session->movements()->with('user')->latest('id')->first();
        $this->assertNotNull($movement);
        $this->assertEqualsWithDelta(2.00, (float) $movement->amount, 0.01);
        $this->assertSame($this->empleadaSum->id, $movement->user_id);
        $this->assertEqualsWithDelta(138.00, $cashService->calculateExpectedCash($session), 0.01);
    }

    public function test_cash_session_cannot_close_with_zero_or_empty_amount(): void
    {
        $cashService = app(CashSessionService::class);
        $session = $cashService->openSession($this->sumpango->id, $this->empleadaSum->id, 138.00);

        try {
            $cashService->closeSessionBlind($session, 0.0);
            $this->fail('Debió rechazar el cierre de turno con Q0.00.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('mayor a Q0.00', $e->getMessage());
        }

        $this->assertSame('abierta', $session->fresh()->status);

        $closed = $cashService->closeSessionBlind($session, 138.00);
        $this->assertSame('cerrada', $closed->status);
        $this->assertEqualsWithDelta(0.00, (float) $closed->difference, 0.01);
    }
}
