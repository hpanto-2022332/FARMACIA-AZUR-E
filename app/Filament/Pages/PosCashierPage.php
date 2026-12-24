<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\ProductPresentation;
use App\Services\CashSessionService;
use App\Services\DiscountService;
use App\Services\FelService;
use App\Services\OrderService;
use App\Services\SystemSettingsService;
use BackedEnum;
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

    /**
     * Carrito indexado por presentation_id para permitir vender el mismo producto
     * en distintas presentaciones (ej. 1 Blíster x10 + 2 Pastillas sueltas).
     *
     * @var array<int, array{product_id: int, presentation_id: int, presentation_name: string, units_per_pack: int, sku: string, name: string, price: float, quantity: int, requires_prescription: bool}>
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

    public function mount(): void
    {
        $user = auth()->user();

        if ($user && ! $user->hasGlobalBranchAccess()) {
            $this->branchId = $user->branch_id;
        } else {
            $this->branchId = Branch::query()->where('is_active', true)->orderBy('id')->value('id');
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
            $this->branchId = $user->branch_id ? (int) $user->branch_id : null;

            return $this->branchId;
        }

        return $this->branchId ? (int) $this->branchId : null;
    }

    public function updatedBranchId(): void
    {
        $this->resolveAuthorizedBranchId();
        $this->cart = [];
        $this->selectedDiscountId = null;
        $this->lastCompletedOrderId = null;
        $this->lastOrderNumber = null;
        $this->lastClosedSessionId = null;
        unset($this->catalogProducts, $this->availableDiscounts, $this->openSession);
    }

    #[Computed]
    public function isFelEnabled(): bool
    {
        return (bool) config('fel.enabled', false);
    }

    #[Computed]
    public function canViewInternalTicket(): bool
    {
        return auth()->user()?->canViewInternalSales() ?? false;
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
                    ->where('branch_id', $this->branchId)
                    ->where('quantity', '>', 0)
                    ->where('expiration_date', '>=', $today)),
                fn ($q) => $q->where(function ($sub): void {
                    $sub->whereHas('branchProducts', fn ($bp) => $bp->where('branch_id', $this->branchId))
                        ->orWhereHas('inventoryBatches', fn ($ib) => $ib->where('branch_id', $this->branchId));
                }),
            )
            ->when($term !== '', function ($query) use ($term): void {
                $query->where(function ($sub) use ($term): void {
                    $sub->where('name', 'like', "%{$term}%")
                        ->orWhere('active_ingredient', 'like', "%{$term}%")
                        ->orWhere('therapeutic_use', 'like', "%{$term}%")
                        ->orWhere('sku', 'like', "%{$term}%")
                        ->orWhere('barcode', 'like', "%{$term}%")
                        ->orWhere('shelf_location', 'like', "%{$term}%")
                        ->orWhereHas('presentations', fn ($pq) => $pq->where('barcode', 'like', "%{$term}%"))
                        ->orWhereHas('branchProducts', fn ($bp) => $bp->where('branch_id', $this->branchId)->where('shelf_location', 'like', "%{$term}%"));
                });
            })
            ->with([
                'presentations' => fn ($q) => $q->where('is_active', true)->orderBy('units_per_pack'),
                'branchProducts' => fn ($q) => $q->where('branch_id', $this->branchId),
            ])
            ->withSum(['inventoryBatches as available_stock_sum' => fn ($q) => $q
                ->where('branch_id', $this->branchId)
                ->where('expiration_date', '>=', $today),
            ], 'quantity')
            ->orderBy('name')
            ->limit(24)
            ->get()
            ->map(function (Product $product): array {
                $stockBase = (int) ($product->available_stock_sum ?? 0);

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'active_ingredient' => $product->active_ingredient,
                    'pharmaceutical_form' => $product->pharmaceutical_form,
                    'therapeutic_use' => $product->therapeutic_use,
                    'dosage_instructions' => $product->dosage_instructions,
                    'shelf_location' => $product->shelfLocationForBranch($this->branchId),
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
            'line_subtotal' => round($item['price'] * $item['quantity'], 2),
        ], $this->cart));

        return app(DiscountService::class)->evaluateForCart($lines, (int) $this->branchId, $this->cartSubtotal);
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

        $presentation = ProductPresentation::query()
            ->where('is_active', true)
            ->where('barcode', $code)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->first();

        if ($presentation) {
            $this->addPresentationToCart($presentation->id);

            return;
        }

        $product = Product::query()
            ->where('is_active', true)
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
     * Agrega una presentación específica al carrito validando la suma total de unidades base
     * del mismo producto en la sucursal activa.
     */
    public function addPresentationToCart(int $presentationId): void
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
        $availableBase = $product->stockInBranch($branchId);

        // Sumamos todas las unidades base de este producto ya presentes en el carrito (de cualquier presentación).
        $usedBaseInCart = $this->getBaseUnitsInCartForProduct($product->id);
        $unitsToAdd = max(1, (int) $presentation->units_per_pack);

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

        $currentQty = $this->cart[$presentationId]['quantity'] ?? 0;

        $this->cart[$presentationId] = [
            'product_id' => $product->id,
            'presentation_id' => $presentation->id,
            'presentation_name' => $presentation->name,
            'units_per_pack' => $unitsToAdd,
            'sku' => $product->sku,
            'name' => $product->name,
            'price' => (float) $presentation->price,
            'quantity' => $currentQty + 1,
            'requires_prescription' => (bool) $product->requires_prescription,
        ];

        $this->dispatch('pos-beep', type: 'success');
    }

    public function incrementQty(int $presentationId): void
    {
        if (! isset($this->cart[$presentationId])) {
            return;
        }

        $this->updateQty($presentationId, $this->cart[$presentationId]['quantity'] + 1);
    }

    public function decrementQty(int $presentationId): void
    {
        if (! isset($this->cart[$presentationId])) {
            return;
        }

        $newQty = $this->cart[$presentationId]['quantity'] - 1;

        if ($newQty <= 0) {
            $this->removeItem($presentationId);

            return;
        }

        $this->cart[$presentationId]['quantity'] = $newQty;
    }

    public function updateQty(int $presentationId, mixed $qty): void
    {
        if (! isset($this->cart[$presentationId])) {
            return;
        }

        $qtyInt = (int) $qty;
        if ($qtyInt <= 0) {
            $this->removeItem($presentationId);

            return;
        }

        $line = $this->cart[$presentationId];
        $product = Product::find($line['product_id']);
        $availableBase = $product ? $product->stockInBranch($this->branchId) : 0;

        $otherLinesBase = $this->getBaseUnitsInCartForProduct($line['product_id'], $presentationId);
        $maxPacksAllowed = intdiv(max(0, $availableBase - $otherLinesBase), $line['units_per_pack']);

        if ($qtyInt > $maxPacksAllowed) {
            $qtyInt = max(1, $maxPacksAllowed);
            $this->dispatch('pos-beep', type: 'error');
            Notification::make()
                ->title("Máximo disponible para {$line['presentation_name']}: {$maxPacksAllowed}")
                ->warning()
                ->send();
        }

        $this->cart[$presentationId]['quantity'] = $qtyInt;
    }

    public function removeItem(int $presentationId): void
    {
        unset($this->cart[$presentationId]);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->selectedDiscountId = null;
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
            unset($this->openSession);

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
            app(CashSessionService::class)->recordMovement(
                session: $session,
                userId: (int) auth()->id(),
                type: $this->cashMovementType,
                amount: (float) ($this->cashMovementAmount !== '' ? $this->cashMovementAmount : 0),
                reason: $this->cashMovementReason,
            );

            $this->cashMovementAmount = '';
            $this->cashMovementReason = '';

            Notification::make()
                ->title('Movimiento de caja registrado')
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

        try {
            $closed = app(CashSessionService::class)->closeSessionBlind(
                session: $session,
                countedCash: (float) ($this->countedCashAmount !== '' ? $this->countedCashAmount : 0),
            );

            $this->lastClosedSessionId = $closed->id;
            $this->countedCashAmount = '';
            unset($this->openSession);

            Notification::make()
                ->title('Arqueo ciego completado (Diferencia: Q' . number_format((float) $closed->difference, 2) . ')')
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
            unset($this->catalogProducts);

            $this->dispatch('pos-beep', type: 'success');

            if ($this->isFelEnabled) {
                $invoice = $order->invoice;
                $bodyText = ($invoice && $invoice->fel_status === 'certified')
                    ? "FEL: {$invoice->fel_serie}-{$invoice->fel_numero}"
                    : 'FEL pendiente/fallida (reintentar en Registro Interno)';
            } else {
                $bodyText = 'Stock FEFO descontado correctamente (registro interno).';
            }

            Notification::make()
                ->title("Venta {$order->order_number} registrada (Q" . number_format((float) $order->total, 2) . ')')
                ->body($bodyText)
                ->success()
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

    protected function getBaseUnitsInCartForProduct(int $productId, ?int $excludePresentationId = null): int
    {
        $total = 0;

        foreach ($this->cart as $presId => $line) {
            if ($excludePresentationId !== null && (int) $presId === $excludePresentationId) {
                continue;
            }

            if ((int) $line['product_id'] === $productId) {
                $total += ((int) $line['quantity']) * ((int) $line['units_per_pack']);
            }
        }

        return $total;
    }
}
