<?php

namespace App\Services;

use App\Models\Discount;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class DiscountService
{
    /**
     * Evalúa todos los descuentos y ofertas activos, vigentes y válidos para la sucursal actual
     * respecto al carrito de compra, indicando si califican y la razón cuando no.
     *
     * @param  array<int, array{product_id:int, product_presentation_id?:?int, pack_type?:?string, inventory_batch_id?:?int, line_subtotal?:float, unit_price?:float, price?:float, quantity?:int}>  $cartLines
     * @return Collection<int, array{id:int, name:string, description:string, type:string, value:float, value_label:string, bundle_quantity:?int, pack_type:?string, pack_type_label:?string, scope:string, min_purchase:?float, product_ids:array<int, int>, batch_ids:array<int, int>, eligible:bool, reason:?string, calculated_amount:float}>
     */
    public function evaluateForCart(array $cartLines, int $branchId, float $subtotal): Collection
    {
        $today = now()->toDateString();
        $packLabels = Discount::packTypeLabels();

        $discounts = Discount::query()
            ->with(['products:id', 'inventoryBatches:id'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
            ->orderBy('name')
            ->get();

        return $discounts->map(function (Discount $discount) use ($cartLines, $subtotal, $packLabels): array {
            [$eligible, $reason, $amount] = $this->evaluateSingle($discount, $cartLines, $subtotal);

            return [
                'id' => (int) $discount->id,
                'name' => $discount->name,
                'description' => $discount->description,
                'type' => $discount->type,
                'value' => (float) $discount->value,
                'value_label' => $discount->formatValueLabel(),
                'bundle_quantity' => $discount->bundle_quantity !== null ? (int) $discount->bundle_quantity : null,
                'pack_type' => $discount->pack_type,
                'pack_type_label' => $discount->pack_type ? ($packLabels[$discount->pack_type] ?? $discount->pack_type) : null,
                'scope' => $discount->scope,
                'min_purchase' => $discount->min_purchase !== null ? (float) $discount->min_purchase : null,
                'product_ids' => $discount->products->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'batch_ids' => $discount->inventoryBatches->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'eligible' => $eligible,
                'reason' => $reason,
                'calculated_amount' => $amount,
            ];
        });
    }

    /**
     * Valida estrictamente en servidor un descuento u oferta seleccionada y calcula el monto exacto a descontar.
     *
     * @param  array<int, array{product_id:int, product_presentation_id?:?int, pack_type?:?string, inventory_batch_id?:?int, line_subtotal?:float, unit_price?:float, price?:float, quantity?:int}>  $cartLines
     * @return array{discount: Discount, amount: float}
     */
    public function validateAndCalculate(int $discountId, array $cartLines, int $branchId, float $subtotal): array
    {
        $discount = Discount::query()->with(['products:id', 'inventoryBatches:id'])->find($discountId);

        if (! $discount) {
            throw new InvalidArgumentException('El descuento u oferta seleccionada no existe.');
        }

        if (! $discount->is_active) {
            throw new InvalidArgumentException("El descuento \"{$discount->name}\" está inactivo.");
        }

        if ($discount->branch_id !== null && (int) $discount->branch_id !== $branchId) {
            throw new InvalidArgumentException("El descuento \"{$discount->name}\" no aplica en esta sucursal.");
        }

        $today = now()->toDateString();
        if ($discount->starts_at && $discount->starts_at->toDateString() > $today) {
            throw new InvalidArgumentException("El descuento \"{$discount->name}\" aún no está vigente.");
        }
        if ($discount->ends_at && $discount->ends_at->toDateString() < $today) {
            throw new InvalidArgumentException("El descuento \"{$discount->name}\" ya venció.");
        }

        [$eligible, $reason, $amount] = $this->evaluateSingle($discount, $cartLines, $subtotal);

        if (! $eligible || $amount <= 0) {
            throw new InvalidArgumentException(
                $reason ?: "El descuento \"{$discount->name}\" no cumple las condiciones para esta venta."
            );
        }

        return [
            'discount' => $discount,
            'amount' => $amount,
        ];
    }

    /**
     * @param  array<int, array{product_id:int, product_presentation_id?:?int, pack_type?:?string, inventory_batch_id?:?int, line_subtotal?:float, unit_price?:float, price?:float, quantity?:int}>  $cartLines
     * @return array{0: bool, 1: ?string, 2: float}
     */
    protected function evaluateSingle(Discount $discount, array $cartLines, float $subtotal): array
    {
        $cleanSubtotal = round(max(0.0, $subtotal), 2);
        if ($cleanSubtotal <= 0) {
            return [false, 'Agrega productos al carrito primero.', 0.0];
        }

        if ($discount->min_purchase !== null && $cleanSubtotal < (float) $discount->min_purchase) {
            $missing = round((float) $discount->min_purchase - $cleanSubtotal, 2);

            return [
                false,
                'Falta Q' . number_format($missing, 2) . ' (mínimo Q' . number_format((float) $discount->min_purchase, 2) . ').',
                0.0,
            ];
        }

        $scopeMatches = [];
        if ($discount->scope === 'venta') {
            $scopeMatches = $cartLines;
        } elseif ($discount->scope === 'producto') {
            $allowedIds = $discount->products->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach ($cartLines as $line) {
                if (in_array((int) ($line['product_id'] ?? 0), $allowedIds, true)) {
                    $scopeMatches[] = $line;
                }
            }

            if (empty($scopeMatches)) {
                return [false, 'Ningún producto del carrito aplica a esta oferta.', 0.0];
            }
        } elseif ($discount->scope === 'lote') {
            $allowedBatchIds = $discount->inventoryBatches->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach ($cartLines as $line) {
                $batchId = isset($line['inventory_batch_id']) ? (int) $line['inventory_batch_id'] : 0;
                if ($batchId > 0 && in_array($batchId, $allowedBatchIds, true)) {
                    $scopeMatches[] = $line;
                }
            }

            if (empty($scopeMatches)) {
                return [false, 'Agrega un producto desde el lote participante de esta oferta.', 0.0];
            }
        }

        $eligibleLines = $scopeMatches;
        if ($discount->scope !== 'venta' && filled($discount->pack_type)) {
            $requiredPack = (string) $discount->pack_type;
            $eligibleLines = array_values(array_filter(
                $scopeMatches,
                fn (array $line): bool => (string) ($line['pack_type'] ?? '') === $requiredPack
            ));

            if (empty($eligibleLines)) {
                $packLabel = Discount::packTypeLabels()[$requiredPack] ?? $requiredPack;

                return [false, "Esta oferta solo aplica en presentación: {$packLabel}.", 0.0];
            }
        }

        if ($discount->type === 'bundle_price') {
            $bundleQty = max(1, (int) ($discount->bundle_quantity ?: 0));
            $bundlePrice = round(max(0.0, (float) $discount->value), 2);

            if ($bundleQty < 1 || $bundlePrice <= 0) {
                return [false, 'Configuración de combo incompleta.', 0.0];
            }

            $unitPrices = [];
            foreach ($eligibleLines as $line) {
                $qty = max(0, (int) ($line['quantity'] ?? 0));
                if ($qty <= 0) {
                    continue;
                }

                if (isset($line['unit_price'])) {
                    $uPrice = (float) $line['unit_price'];
                } elseif (isset($line['price'])) {
                    $uPrice = (float) $line['price'];
                } elseif (isset($line['line_subtotal'])) {
                    $uPrice = ((float) $line['line_subtotal']) / $qty;
                } else {
                    $uPrice = 0.0;
                }

                $uPrice = round(max(0.0, $uPrice), 2);
                for ($i = 0; $i < $qty; $i++) {
                    $unitPrices[] = $uPrice;
                }
            }

            $count = count($unitPrices);
            if ($count < $bundleQty) {
                $missing = $bundleQty - $count;

                return [
                    false,
                    "Falta(n) {$missing} empaque(s) participante(s) para aplicar {$discount->formatValueLabel()}.",
                    0.0,
                ];
            }

            $bundles = intdiv($count, $bundleQty);
            sort($unitPrices, SORT_NUMERIC);
            $normalTotal = round(array_sum(array_slice($unitPrices, 0, $bundles * $bundleQty)), 2);
            $offerTotal = round($bundles * $bundlePrice, 2);
            $amount = round($normalTotal - $offerTotal, 2);

            if ($amount <= 0) {
                return [false, 'El precio normal ya es igual o menor al precio de la oferta.', 0.0];
            }

            return [true, null, round(min($cleanSubtotal, $amount), 2)];
        }

        $applicableSubtotal = 0.0;
        foreach ($eligibleLines as $line) {
            $lineSub = isset($line['line_subtotal'])
                ? (float) $line['line_subtotal']
                : ((float) ($line['unit_price'] ?? $line['price'] ?? 0) * (int) ($line['quantity'] ?? 0));
            $applicableSubtotal += max(0.0, $lineSub);
        }
        $applicableSubtotal = round($applicableSubtotal, 2);

        if ($applicableSubtotal <= 0) {
            return [false, 'No hay monto elegible en el carrito para este descuento.', 0.0];
        }

        $amount = $discount->type === 'percent'
            ? round($applicableSubtotal * (min(100.0, max(0.0, (float) $discount->value)) / 100.0), 2)
            : round(min($applicableSubtotal, max(0.0, (float) $discount->value)), 2);

        $amount = round(min($cleanSubtotal, max(0.0, $amount)), 2);

        return [$amount > 0, null, $amount];
    }
}
