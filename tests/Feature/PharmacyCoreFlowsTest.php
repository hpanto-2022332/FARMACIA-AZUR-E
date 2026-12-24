<?php

namespace Tests\Feature;

use App\Contracts\FelProviderInterface;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\Invoice;
use App\Models\Laboratory;
use App\Models\MonthlyClosing;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Models\User;
use App\Services\CashSessionService;
use App\Services\FelService;
use App\Services\OrderService;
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
}
