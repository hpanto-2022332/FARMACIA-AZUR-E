<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Discount;
use App\Models\InventoryBatch;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Services\CashSessionService;
use App\Services\DiscountService;
use App\Services\FelService;
use App\Services\OrderService;
use App\Services\SystemSettingsService;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Throwable;
use UnitEnum;

class PosCashierPage extends Page
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string | UnitEnum | null $navigationGroup = 'Ventas y Caja (POS)';

    protected static ?string $navigationLabel = 'Caja / Punto de Venta (POS)';

    protected static ?string $title = 'Punto de Venta (POS)';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.pos-cashier-page';

    public ?int $branchId = null;

    public string $barcodeInput = '';

    public string $searchQuery = '';

    public bool $showOutOfStock = false;

    public ?int $selectedDiscountId = null;

    public ?int $activeOfferId = null;

    /** @var array<int, string|int|null> */
    public array $offerSelectedBatchByProduct = [];

    /**
     * Carrito indexado por "{$presentationId}:{$batchId}" para permitir vender el mismo producto
     * en distintas presentaciones o desde un lote específico de una oferta.
     *
     * @var array<string, array{line_key: string, product_id: int, presentation_id: int, presentation_name: string, pack_type: string, units_per_pack: int, inventory_batch_id: ?int, batch_label: ?string, sku: string, name: string, price: float, quantity: int, requires_prescription: bool}>
     */
    public array $cart = [];

    public string $customerNit = 'CF';

    public string $customerName = 'Consumidor Final';

    public string $customerAddress = 'Ciudad';

    /** @var string 'efectivo' | 'tarjeta_pos' | 'transferencia' | 'mixto' */
    public string $paymentMode = 'efectivo';

    public string $cashAmount = '';

    public string $cardAmount = '';

    public string $referenceNumber = '';

    public string $secondaryMethod = 'tarjeta_pos';

    public string $notes = '';

    // Turno y arqueo ciego de caja
    public string $openingCashAmount = '500.00';

    public string $countedCashAmount = '';

    public string $cashMovementType = 'retiro';

    public string $cashMovementAmount = '';

    public string $cashMovementReason = '';

    public ?int $lastCompletedOrderId = null;

    public ?string $lastOrderNumber = null;

    public ?int $lastClosedSessionId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasGlobalBranchAccess() || $user->branch_id !== null);
    }

    public function mount(): void
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalBranchAccess()) {
            $this->branchId = $user->branch_id;
        } else {
            $this->branchId = BranchContext::activeBranchId($user)
                ?? Branch::query()->where('is_active', true)->orderBy('id')->value('id');
        }

        $this->openingCashAmount = number_format(
            app(SystemSettingsService::class)->getFloat('default_opening_cash', 500.0),
            2,
            '.',
            ''
        );
    }

    #[Computed]
    public function cashierNotice(): string
    {
        return trim((string) app(SystemSettingsService::class)->get('pos_cashier_notice', ''));
    }

    protected function resolveAuthorizedBranchId(): ?int
    {
        $user = auth()->user();

        if (! $user) {
            abort(403);
        }

        if (! $user->hasGlobalBranchAccess()) {
            if (! $user->branch_id) {
                abort(403, 'Tu usuario no tiene sucursal asignada.');
            }

            $this->branchId = (int) $user->branch_id;

            return $this->branchId;
        }

        return ($this->branchId && $user->canAccessBranch((int) $this->branchId))
            ? (int) $this->branchId
            : null;
    }

    public function updatedBranchId(): void
    {
        $this->resolveAuthorizedBranchId();
        $this->cart = [];
        $this->selectedDiscountId = null;
        $this->activeOfferId = null;
        $this->offerSelectedBatchByProduct = [];
        $this->lastCompletedOrderId = null;
        $this->lastOrderNumber = null;
        $this->lastClosedSessionId = null;
        unset($this->catalogProducts, $this->availableDiscounts, $this->promotionalOffers, $this->activeOfferPicker, $this->openSession, $this->currentSessionStats, $this->todayBranchSales);
    }

    #[Computed]
    public function isFelEnabled(): bool
    {
        return (bool) config('fel.enabled', false);
    }

    #[Computed]
    public function canViewInternalTicket(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasGlobalBranchAccess() || $user->branch_id !== null);
    }

    #[Computed]
    public function hasGlobalBranchAccess(): bool
    {
        return auth()->user()?->hasGlobalBranchAccess() ?? false;
    }

    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function openSession(): ?CashSession
    {
        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            return null;
        }

        return CashSession::query()
            ->where('branch_id', $branchId)
            ->where('user_id', auth()->id())
            ->where('status', 'abierta')
            ->latest('opened_at')
            ->first();
    }

    /**
     * Resumen en vivo del turno abierto: total vendido acumulado, lista de ventas y retiros/ingresos.
     *
     * @return array{orders_count: int, total_sales: float, retiros_total: float, retiros_count: int, ingresos_total: float, ingresos_count: int, movements: Collection, orders: Collection}
     */
    #[Computed]
    public function currentSessionStats(): array
    {
        $session = $this->openSession;

        if (! $session) {
            return [
                'orders_count' => 0,
                'total_sales' => 0.0,
                'retiros_total' => 0.0,
                'retiros_count' => 0,
                'ingresos_total' => 0.0,
                'ingresos_count' => 0,
                'movements' => collect(),
                'orders' => collect(),
            ];
        }

        $salesRow = Order::query()
            ->where('cash_session_id', $session->id)
            ->where('order_status', 'completado')
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total_sales')
            ->first();

        $orders = Order::query()
            ->with(['items.product:id,name', 'items.presentation:id,name'])
            ->where('cash_session_id', $session->id)
            ->where('order_status', 'completado')
            ->latest('id')
            ->limit(100)
            ->get();

        $movements = $session->movements()
            ->with('user:id,name,username')
            ->latest('id')
            ->get();

        $retiros = $movements->where('type', 'retiro');
        $ingresos = $movements->where('type', 'ingreso');

        return [
            'orders_count' => (int) ($salesRow?->orders_count ?? 0),
            'total_sales' => round((float) ($salesRow?->total_sales ?? 0.0), 2),
            'retiros_total' => round((float) $retiros->sum('amount'), 2),
            'retiros_count' => $retiros->count(),
            'ingresos_total' => round((float) $ingresos->sum('amount'), 2),
            'ingresos_count' => $ingresos->count(),
            'movements' => $movements,
            'orders' => $orders,
        ];
    }

    /**
     * Todas las ventas completadas del día en la sucursal activa (sin filtrar por turno ni usuario).
     *
     * @return array{orders_count: int, total_sales: float, orders: Collection}
     */
    #[Computed]
    public function todayBranchSales(): array
    {
        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            return [
                'orders_count' => 0,
                'total_sales' => 0.0,
                'orders' => collect(),
            ];
        }

        $startOfDay = now()->startOfDay();
        $endOfDay = now()->endOfDay();

        $salesRow = Order::query()
            ->where('branch_id', $branchId)
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total), 0) as total_sales')
            ->first();

        $orders = Order::query()
            ->with(['items.product:id,name', 'items.presentation:id,name'])
            ->where('branch_id', $branchId)
            ->where('order_status', 'completado')
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->latest('id')
            ->limit(100)
            ->get();

        return [
            'orders_count' => (int) ($salesRow?->orders_count ?? 0),
            'total_sales' => round((float) ($salesRow?->total_sales ?? 0.0), 2),
            'orders' => $orders,
        ];
    }

    #[Computed]
    public function catalogProducts(): Collection
    {
        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            return collect();
        }

        $term = trim($this->searchQuery);
        $today = now()->toDateString();

        return Product::query()
            ->where('is_active', true)
            ->when(
                ! $this->showOutOfStock,
                fn ($q) => $q->whereHas('inventoryBatches', fn ($ib) => $ib
                    ->where('branch_id', $branchId)
                    ->where('quantity', '>', 0)
                    ->where('expiration_date', '>=', $today)),
                fn ($q) => $q->forBranch($branchId),
            )
            ->when($term !== '', function ($query) use ($term, $branchId): void {
                $query->where(function ($sub) use ($term, $branchId): void {
                    $sub->where('name', 'like', "%{$term}%")
                        ->orWhere('active_ingredient', 'like', "%{$term}%")
                        ->orWhere('therapeutic_use', 'like', "%{$term}%")
                        ->orWhere('sku', 'like', "%{$term}%")
                        ->orWhere('barcode', 'like', "%{$term}%")
                        ->orWhere('shelf_location', 'like', "%{$term}%")
                        ->orWhereHas('presentations', fn ($pq) => $pq->where('barcode', 'like', "%{$term}%"))
                        ->orWhereHas('branchProducts', fn ($bp) => $bp->where('branch_id', $branchId)->where('shelf_location', 'like', "%{$term}%"));
                });
            })
            ->with([
                'presentations' => fn ($q) => $q->where('is_active', true)->orderBy('units_per_pack'),
                'branchProducts' => fn ($q) => $q->where('branch_id', $branchId),
            ])
            ->withSum(['inventoryBatches as available_stock_sum' => fn ($q) => $q
                ->where('branch_id', $branchId)
                ->where('expiration_date', '>=', $today),
            ], 'quantity')
            ->orderBy('name')
            ->limit(24)
            ->get()
            ->map(function (Product $product) use ($branchId): array {
                $stockBase = (int) ($product->available_stock_sum ?? 0);

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'active_ingredient' => $product->active_ingredient,
                    'pharmaceutical_form' => $product->pharmaceutical_form,
                    'therapeutic_use' => $product->therapeutic_use,
                    'dosage_instructions' => $product->dosage_instructions,
                    'shelf_location' => $product->shelfLocationForBranch($branchId),
                    'image_url' => $product->image_path ? '/storage/' . ltrim($product->image_path, '/') : null,
                    'requires_prescription' => (bool) $product->requires_prescription,
                    'stock_base' => $stockBase,
                    'stock_formatted' => $product->formatBaseUnits($stockBase),
                    'presentations' => $product->presentations->map(fn (ProductPresentation $pres): array => [
                        'id' => $pres->id,
                        'name' => $pres->name,
                        'units_per_pack' => (int) $pres->units_per_pack,
                        'price' => (float) $pres->price,
                        'barcode' => $pres->barcode,
                    ])->all(),
                ];
            });
    }

    #[Computed]
    public function cartSubtotal(): float
    {
        return round(collect($this->cart)->sum(fn (array $item): float => $item['price'] * $item['quantity']), 2);
    }

    #[Computed]
    public function availableDiscounts(): Collection
    {
        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            return collect();
        }

        $lines = array_values(array_map(fn (array $item): array => [
            'product_id' => $item['product_id'],
            'product_presentation_id' => $item['presentation_id'],
            'pack_type' => $item['pack_type'] ?? 'unidad',
            'inventory_batch_id' => $item['inventory_batch_id'] ?? null,
            'quantity' => $item['quantity'],
            'unit_price' => $item['price'],
            'line_subtotal' => round($item['price'] * $item['quantity'], 2),
        ], $this->cart));

        return app(DiscountService::class)->evaluateForCart($lines, (int) $this->branchId, $this->cartSubtotal);
    }

    #[Computed]
    public function promotionalOffers(): Collection
    {
        return $this->availableDiscounts
            ->filter(fn (array $disc): bool => in_array($disc['scope'], ['producto', 'lote'], true) || $disc['type'] === 'bundle_price')
            ->values();
    }

    /**
     * Detalle de productos/sabores y lotes elegibles de la oferta seleccionada en Caja.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function activeOfferPicker(): ?array
    {
        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId || ! $this->activeOfferId) {
            return null;
        }

        $today = now()->toDateString();
        $offer = Discount::query()
            ->with(['products.presentations', 'inventoryBatches' => fn ($q) => $q
                ->with(['product.presentations'])
                ->where('branch_id', $branchId)
                ->where('quantity', '>', 0)
                ->whereDate('expiration_date', '>=', $today)
                ->orderBy('expiration_date')])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
            ->find($this->activeOfferId);

        if (! $offer) {
            return null;
        }

        $requiredPack = filled($offer->pack_type) ? (string) $offer->pack_type : null;
        $eval = $this->availableDiscounts->firstWhere('id', (int) $offer->id);

        $entries = [];
        if ($offer->scope === 'lote') {
            foreach ($offer->inventoryBatches as $batch) {
                $product = $batch->product;
                if (! $product || ! $product->is_active) {
                    continue;
                }

                $presentations = $product->presentations
                    ->where('is_active', true)
                    ->when($requiredPack !== null, fn ($col) => $col->where('pack_type', $requiredPack))
                    ->sortBy('units_per_pack')
                    ->map(fn (ProductPresentation $pres): array => [
                        'id' => (int) $pres->id,
                        'name' => $pres->name,
                        'units_per_pack' => (int) $pres->units_per_pack,
                        'price' => (float) $pres->price,
                    ])
                    ->values()
                    ->all();

                if (empty($presentations)) {
                    continue;
                }

                $entries[] = [
                    'mode' => 'lote',
                    'product_id' => (int) $product->id,
                    'name' => $product->name,
                    'image_url' => $product->image_path ? '/storage/' . ltrim($product->image_path, '/') : null,
                    'fixed_batch_id' => (int) $batch->id,
                    'batch_label' => "{$batch->batch_number} · Vence " . ($batch->expiration_date?->format('d/m/Y') ?? '-'),
                    'stock_base' => (int) $batch->quantity,
                    'stock_formatted' => $product->formatBaseUnits((int) $batch->quantity),
                    'batches' => [],
                    'presentations' => $presentations,
                ];
            }
        } else {
            $productIds = $offer->products->pluck('id')->all();
            $batchesByProduct = InventoryBatch::query()
                ->where('branch_id', $branchId)
                ->whereIn('product_id', $productIds)
                ->where('quantity', '>', 0)
                ->whereDate('expiration_date', '>=', $today)
                ->orderBy('expiration_date')
                ->get()
                ->groupBy('product_id');

            foreach ($offer->products as $product) {
                if (! $product->is_active) {
                    continue;
                }

                $productBatches = $batchesByProduct->get($product->id, collect());
                $stockBase = (int) $productBatches->sum('quantity');

                if ($stockBase <= 0 && ! (auth()->user()?->hasGlobalBranchAccess() ?? false)) {
                    continue;
                }

                $presentations = $product->presentations
                    ->where('is_active', true)
                    ->when($requiredPack !== null, fn ($col) => $col->where('pack_type', $requiredPack))
                    ->sortBy('units_per_pack')
                    ->map(fn (ProductPresentation $pres): array => [
                        'id' => (int) $pres->id,
                        'name' => $pres->name,
                        'units_per_pack' => (int) $pres->units_per_pack,
                        'price' => (float) $pres->price,
                    ])
                    ->values()
                    ->all();

                if (empty($presentations)) {
                    continue;
                }

                $entries[] = [
                    'mode' => 'producto',
                    'product_id' => (int) $product->id,
                    'name' => $product->name,
                    'image_url' => $product->image_path ? '/storage/' . ltrim($product->image_path, '/') : null,
                    'fixed_batch_id' => null,
                    'batch_label' => null,
                    'stock_base' => $stockBase,
                    'stock_formatted' => $product->formatBaseUnits($stockBase),
                    'batches' => $productBatches->map(fn (InventoryBatch $b): array => [
                        'id' => (int) $b->id,
                        'label' => "Lote {$b->batch_number} · Vence " . ($b->expiration_date?->format('d/m/Y') ?? '-') . " ({$b->quantity} u.)",
                        'quantity' => (int) $b->quantity,
                    ])->values()->all(),
                    'presentations' => $presentations,
                ];
            }
        }

        return [
            'id' => (int) $offer->id,
            'name' => $offer->name,
            'description' => $offer->description,
            'value_label' => $offer->formatValueLabel(),
            'scope' => $offer->scope,
            'eligible' => (bool) ($eval['eligible'] ?? false),
            'reason' => $eval['reason'] ?? null,
            'calculated_amount' => (float) ($eval['calculated_amount'] ?? 0.0),
            'entries' => $entries,
        ];
    }

    public function selectOffer(int $offerId): void
    {
        if ($this->activeOfferId === $offerId) {
            $this->activeOfferId = null;
        } else {
            $this->activeOfferId = $offerId;
            $this->selectedDiscountId = $offerId;
        }

        unset($this->activeOfferPicker);
    }

    public function addOfferItemToCart(int $offerId, int $presentationId, ?int $inventoryBatchId = null): void
    {
        $this->selectedDiscountId = $offerId;
        $resolvedBatchId = $inventoryBatchId;

        if ($resolvedBatchId === null) {
            $pres = ProductPresentation::query()->select(['id', 'product_id'])->find($presentationId);
            if ($pres) {
                $chosen = $this->offerSelectedBatchByProduct[$pres->product_id] ?? null;
                $resolvedBatchId = filled($chosen) ? (int) $chosen : null;
            }
        }

        $this->addPresentationToCart($presentationId, $resolvedBatchId);
        unset($this->availableDiscounts, $this->activeOfferPicker);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function appliedDiscount(): ?array
    {
        if (! $this->selectedDiscountId) {
            return null;
        }

        $match = $this->availableDiscounts->firstWhere('id', (int) $this->selectedDiscountId);

        return ($match && $match['eligible']) ? $match : null;
    }

    #[Computed]
    public function appliedDiscountAmount(): float
    {
        return round((float) ($this->appliedDiscount['calculated_amount'] ?? 0.0), 2);
    }

    #[Computed]
    public function cartTotal(): float
    {
        return round(max(0.0, $this->cartSubtotal - $this->appliedDiscountAmount), 2);
    }

    #[Computed]
    public function changeGiven(): float
    {
        if ($this->paymentMode === 'efectivo') {
            $received = (float) ($this->cashAmount !== '' ? $this->cashAmount : 0);

            return round(max(0, $received - $this->cartTotal), 2);
        }

        if ($this->paymentMode === 'mixto') {
            $paid = (float) ($this->cashAmount !== '' ? $this->cashAmount : 0)
                + (float) ($this->cardAmount !== '' ? $this->cardAmount : 0);

            return round(max(0, $paid - $this->cartTotal), 2);
        }

        return 0.00;
    }

    /**
     * Escanea código de barras (busca primero en presentaciones y luego en SKU) + alerta sonora.
     */
    public function scanBarcode(): void
    {
        $code = trim($this->barcodeInput);
        $this->barcodeInput = '';

        if ($code === '') {
            return;
        }

        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            return;
        }

        $presentation = ProductPresentation::query()
            ->where('is_active', true)
            ->where('barcode', $code)
            ->whereHas('product', fn ($q) => $q->where('is_active', true)->forBranch($branchId))
            ->first();

        if ($presentation) {
            $this->addPresentationToCart($presentation->id);

            return;
        }

        $product = Product::query()
            ->where('is_active', true)
            ->forBranch($branchId)
            ->where(function ($q) use ($code): void {
                $q->where('barcode', $code)->orWhere('sku', $code);
            })
            ->first();

        if ($product) {
            $defaultPres = $product->presentations()
                ->where('is_active', true)
                ->orderByDesc('is_default_pos')
                ->orderBy('units_per_pack')
                ->first();

            if ($defaultPres) {
                $this->addPresentationToCart($defaultPres->id);

                return;
            }
        }

        $this->dispatch('pos-beep', type: 'error');
        Notification::make()
            ->title("Código no encontrado ({$code})")
            ->danger()
            ->send();
    }

    /**
     * Agrega una presentación específica al carrito (opcionalmente amarrada a un lote puntual)
     * validando el stock disponible en la sucursal activa y en el lote elegido.
     */
    public function addPresentationToCart(int $presentationId, ?int $inventoryBatchId = null): void
    {
        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            $this->dispatch('pos-beep', type: 'error');
            Notification::make()->title('Seleccione una sucursal primero')->danger()->send();

            return;
        }

        $presentation = ProductPresentation::query()
            ->where('is_active', true)
            ->with('product')
            ->find($presentationId);

        if (! $presentation || ! $presentation->product?->is_active) {
            $this->dispatch('pos-beep', type: 'error');

            return;
        }

        $product = $presentation->product;
        $batch = null;
        $batchLabel = null;

        if ($inventoryBatchId !== null && $inventoryBatchId > 0) {
            $batch = InventoryBatch::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->where('quantity', '>', 0)
                ->whereDate('expiration_date', '>=', now()->toDateString())
                ->find($inventoryBatchId);

            if (! $batch) {
                $this->dispatch('pos-beep', type: 'error');
                Notification::make()
                    ->title('Lote no disponible')
                    ->body('El lote seleccionado ya no tiene existencias vigentes en esta sucursal.')
                    ->warning()
                    ->send();

                return;
            }

            $batchLabel = $batch->batch_number . ' · Vence ' . ($batch->expiration_date?->format('d/m/Y') ?? '-');
        }

        $availableBase = $product->stockInBranch($branchId);
        $usedBaseInCart = $this->getBaseUnitsInCartForProduct($product->id);
        $unitsToAdd = max(1, (int) $presentation->units_per_pack);

        if ($batch !== null) {
            $usedInBatch = $this->getBaseUnitsInCartForBatch((int) $batch->id);
            if ($usedInBatch + $unitsToAdd > (int) $batch->quantity) {
                $this->dispatch('pos-beep', type: 'error');
                Notification::make()
                    ->title("Stock insuficiente en lote {$batch->batch_number}")
                    ->body("Disponible en este lote: {$product->formatBaseUnits((int) $batch->quantity)}.")
                    ->warning()
                    ->send();

                return;
            }
        }

        if ($usedBaseInCart + $unitsToAdd > $availableBase) {
            $this->dispatch('pos-beep', type: 'error');
            $message = $availableBase <= 0
                ? 'Este producto no tiene existencias en la sucursal seleccionada.'
                : "Disponible en sucursal: {$product->formatBaseUnits($availableBase)}.";
            Notification::make()
                ->title("Stock insuficiente para {$product->name} ({$presentation->name})")
                ->body($message)
                ->warning()
                ->send();

            return;
        }

        $batchIdValue = $batch ? (int) $batch->id : null;
        $lineKey = "{$presentationId}:" . ($batchIdValue ?? 0);
        $currentQty = $this->cart[$lineKey]['quantity'] ?? 0;

        $this->cart[$lineKey] = [
            'line_key' => $lineKey,
            'product_id' => $product->id,
            'presentation_id' => $presentation->id,
            'presentation_name' => $presentation->name,
            'pack_type' => (string) ($presentation->pack_type ?: 'unidad'),
            'units_per_pack' => $unitsToAdd,
            'inventory_batch_id' => $batchIdValue,
            'batch_label' => $batchLabel,
            'sku' => $product->sku,
            'name' => $product->name,
            'price' => (float) $presentation->price,
            'quantity' => $currentQty + 1,
            'requires_prescription' => (bool) $product->requires_prescription,
        ];

        $this->dispatch('pos-beep', type: 'success');
    }

    public function incrementQty(string $lineKey): void
    {
        if (! isset($this->cart[$lineKey])) {
            return;
        }

        $this->updateQty($lineKey, $this->cart[$lineKey]['quantity'] + 1);
    }

    public function decrementQty(string $lineKey): void
    {
        if (! isset($this->cart[$lineKey])) {
            return;
        }

        $newQty = $this->cart[$lineKey]['quantity'] - 1;

        if ($newQty <= 0) {
            $this->removeItem($lineKey);

            return;
        }

        $this->cart[$lineKey]['quantity'] = $newQty;
    }

    public function updateQty(string $lineKey, mixed $qty): void
    {
        if (! isset($this->cart[$lineKey])) {
            return;
        }

        $qtyInt = (int) $qty;
        if ($qtyInt <= 0) {
            $this->removeItem($lineKey);

            return;
        }

        $branchId = $this->resolveAuthorizedBranchId();
        if (! $branchId) {
            return;
        }

        $line = $this->cart[$lineKey];
        $product = Product::find($line['product_id']);
        $availableBase = $product ? $product->stockInBranch($branchId) : 0;

        $otherLinesBase = $this->getBaseUnitsInCartForProduct($line['product_id'], $lineKey);
        $maxPacksAllowed = intdiv(max(0, $availableBase - $otherLinesBase), $line['units_per_pack']);

        if (! empty($line['inventory_batch_id'])) {
            $batchQty = (int) (InventoryBatch::query()
                ->whereKey((int) $line['inventory_batch_id'])
                ->where('branch_id', $branchId)
                ->value('quantity') ?? 0);
            $otherInBatch = $this->getBaseUnitsInCartForBatch((int) $line['inventory_batch_id'], $lineKey);
            $maxByBatch = intdiv(max(0, $batchQty - $otherInBatch), $line['units_per_pack']);
            $maxPacksAllowed = min($maxPacksAllowed, $maxByBatch);
        }

        if ($qtyInt > $maxPacksAllowed) {
            $qtyInt = max(1, $maxPacksAllowed);
            $this->dispatch('pos-beep', type: 'error');
            Notification::make()
                ->title("Máximo disponible para {$line['presentation_name']}: {$maxPacksAllowed}")
                ->warning()
                ->send();
        }

        $this->cart[$lineKey]['quantity'] = $qtyInt;
    }

    public function removeItem(string $lineKey): void
    {
        unset($this->cart[$lineKey]);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->selectedDiscountId = null;
        $this->activeOfferId = null;
        $this->offerSelectedBatchByProduct = [];
        $this->cashAmount = '';
        $this->cardAmount = '';
        $this->referenceNumber = '';
        $this->notes = '';
    }

    public function setQuickCash(float $amount): void
    {
        $this->paymentMode = 'efectivo';
        $this->cashAmount = number_format($amount, 2, '.', '');
    }

    public function setExactCash(): void
    {
        $this->paymentMode = 'efectivo';
        $this->cashAmount = number_format($this->cartTotal, 2, '.', '');
    }

    /**
     * Consulta NIT o DPI/CUI mediante FelService para autocompletar nombre y dirección fiscal.
     */
    public function lookupCustomerNit(): void
    {
        $result = app(FelService::class)->lookupNit($this->customerNit);

        if ($result['found']) {
            $this->customerNit = $result['nit'];
            $this->customerName = $result['name'];
            $this->customerAddress = $result['address'];

            Notification::make()
                ->title("Receptor encontrado: {$result['name']}")
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('NIT/CUI no encontrado')
            ->body('Puedes ingresar el nombre manualmente o usar CF.')
            ->warning()
            ->send();
    }

    public function openRegister(): void
    {
        try {
            $branchId = $this->resolveAuthorizedBranchId();
            if (! $branchId) {
                throw new \InvalidArgumentException('Seleccione una sucursal válida.');
            }

            app(CashSessionService::class)->openSession(
                branchId: $branchId,
                userId: (int) auth()->id(),
                openingAmount: (float) ($this->openingCashAmount !== '' ? $this->openingCashAmount : 0),
            );

            $this->lastClosedSessionId = null;
            unset($this->openSession, $this->currentSessionStats);

            Notification::make()
                ->title('Turno de caja abierto correctamente')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('No se pudo abrir la caja')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function recordCashMovement(): void
    {
        $session = $this->openSession;

        if (! $session) {
            Notification::make()->title('Debe abrir un turno de caja primero')->warning()->send();

            return;
        }

        try {
            $cleanedAmount = str_replace([',', 'Q', 'q', ' '], ['.', '', '', ''], trim($this->cashMovementAmount));
            $amount = $cleanedAmount !== '' ? (float) $cleanedAmount : 0.0;

            $movement = app(CashSessionService::class)->recordMovement(
                session: $session,
                userId: (int) auth()->id(),
                type: $this->cashMovementType,
                amount: $amount,
                reason: $this->cashMovementReason,
            );

            $label = $movement->type === 'retiro' ? 'Retiro' : 'Ingreso';
            $this->cashMovementAmount = '';
            $this->cashMovementReason = '';
            unset($this->openSession, $this->currentSessionStats);

            Notification::make()
                ->title("{$label} de Q" . number_format((float) $movement->amount, 2) . " registrado en el turno #{$session->id}")
                ->body("Motivo: {$movement->reason}")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('No se pudo registrar el movimiento')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function closeRegisterBlind(): void
    {
        $session = $this->openSession;

        if (! $session) {
            return;
        }

        $raw = str_replace([',', 'Q', 'q', ' '], ['.', '', '', ''], trim($this->countedCashAmount));

        if ($raw === '' || ! is_numeric($raw) || (float) $raw <= 0) {
            Notification::make()
                ->title('Ingresa el efectivo contado')
                ->body('Debes ingresar un monto mayor a Q0.00 antes de cerrar el turno.')
                ->warning()
                ->send();

            return;
        }

        try {
            $closed = app(CashSessionService::class)->closeSessionBlind(
                session: $session,
                countedCash: (float) $raw,
            );

            $this->lastClosedSessionId = $closed->id;
            $this->countedCashAmount = '';
            unset($this->openSession, $this->currentSessionStats);

            Notification::make()
                ->title('Turno cerrado correctamente (Diferencia: Q' . number_format((float) $closed->difference, 2) . ')')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Error al cerrar caja')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function checkout(): void
    {
        if (empty($this->cart)) {
            $this->dispatch('pos-beep', type: 'error');
            Notification::make()->title('Agrega al menos un producto al carrito')->warning()->send();

            return;
        }

        try {
            $branchId = $this->resolveAuthorizedBranchId();
            $payments = $this->buildPaymentsPayload();

            $order = app(OrderService::class)->processPosSale([
                'branch_id' => $branchId,
                'discount_id' => $this->appliedDiscountAmount > 0 ? $this->selectedDiscountId : null,
                'nit' => $this->customerNit,
                'customer_name' => $this->customerName,
                'customer_address' => $this->customerAddress,
                'payments' => $payments,
                'notes' => $this->notes,
                'items' => array_values(array_map(fn (array $item): array => [
                    'product_id' => $item['product_id'],
                    'product_presentation_id' => $item['presentation_id'],
                    'inventory_batch_id' => $item['inventory_batch_id'] ?? null,
                    'quantity' => $item['quantity'],
                ], $this->cart)),
            ], (int) auth()->id());

            $this->lastCompletedOrderId = $order->id;
            $this->lastOrderNumber = $order->order_number;

            $this->clearCart();
            $this->customerNit = 'CF';
            $this->customerName = 'Consumidor Final';
            $this->customerAddress = 'Ciudad';
            $this->paymentMode = 'efectivo';
            unset($this->catalogProducts, $this->currentSessionStats, $this->todayBranchSales);

            $this->dispatch('pos-beep', type: 'success');

            if ($this->isFelEnabled) {
                $invoice = $order->invoice;
                $bodyText = ($invoice && $invoice->fel_status === 'certified')
                    ? "FEL: {$invoice->fel_serie}-{$invoice->fel_numero}"
                    : 'FEL pendiente/fallida (reintentar en Registro Interno)';
            } else {
                $bodyText = 'Venta guardada y existencias actualizadas.';
            }

            Notification::make()
                ->title("Venta registrada (Q" . number_format((float) $order->total, 2) . ')')
                ->body($bodyText)
                ->success()
                ->actions([
                    Action::make('imprimir_recibo')
                        ->label('Imprimir recibo')
                        ->url(route('pos.orders.receipt', $order), shouldOpenInNewTab: true)
                        ->button(),
                ])
                ->send();
        } catch (Throwable $exception) {
            $this->dispatch('pos-beep', type: 'error');
            Notification::make()
                ->title('No se pudo procesar la venta')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * Construye el arreglo de pagos según el modo elegido (simple o pago mixto).
     *
     * @return array<int, array{payment_method: string, amount: float, reference_number: ?string}>
     */
    protected function buildPaymentsPayload(): array
    {
        if ($this->paymentMode === 'mixto') {
            $payments = [];
            $cash = round((float) ($this->cashAmount !== '' ? $this->cashAmount : 0), 2);
            $other = round((float) ($this->cardAmount !== '' ? $this->cardAmount : 0), 2);

            if ($cash > 0) {
                $payments[] = [
                    'payment_method' => 'efectivo',
                    'amount' => $cash,
                    'reference_number' => null,
                ];
            }

            if ($other > 0) {
                $payments[] = [
                    'payment_method' => $this->secondaryMethod,
                    'amount' => $other,
                    'reference_number' => $this->referenceNumber !== '' ? $this->referenceNumber : null,
                ];
            }

            return $payments;
        }

        if ($this->paymentMode === 'efectivo') {
            $amount = $this->cashAmount !== '' ? round((float) $this->cashAmount, 2) : $this->cartTotal;

            return [[
                'payment_method' => 'efectivo',
                'amount' => $amount,
                'reference_number' => null,
            ]];
        }

        return [[
            'payment_method' => $this->paymentMode,
            'amount' => $this->cartTotal,
            'reference_number' => $this->referenceNumber !== '' ? $this->referenceNumber : null,
        ]];
    }

    protected function getBaseUnitsInCartForProduct(int $productId, ?string $excludeLineKey = null): int
    {
        $total = 0;

        foreach ($this->cart as $lineKey => $line) {
            if ($excludeLineKey !== null && (string) $lineKey === $excludeLineKey) {
                continue;
            }

            if ((int) $line['product_id'] === $productId) {
                $total += ((int) $line['quantity']) * ((int) $line['units_per_pack']);
            }
        }

        return $total;
    }

    protected function getBaseUnitsInCartForBatch(int $batchId, ?string $excludeLineKey = null): int
    {
        $total = 0;

        foreach ($this->cart as $lineKey => $line) {
            if ($excludeLineKey !== null && (string) $lineKey === $excludeLineKey) {
                continue;
            }

            if ((int) ($line['inventory_batch_id'] ?? 0) === $batchId) {
                $total += ((int) $line['quantity']) * ((int) $line['units_per_pack']);
            }
        }

        return $total;
    }
}
