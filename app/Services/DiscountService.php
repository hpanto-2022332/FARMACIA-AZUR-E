<?php

namespace App\Services;

use App\Models\Discount;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class DiscountService
{
    /**
     * Evalúa todos los descuentos activos, vigentes y válidos para la sucursal actual
     * respecto al carrito de compra, indicando si califican y la razón cuando no.
     *
     * @param  array<int, array{product_id:int, line_subtotal?:float, price?:float, quantity?:int}>  $cartLines
     * @return Collection<int, array{id:int, name:string, description:string, type:string, value:float, value_label:string, scope:string, min_purchase:?float, eligible:bool, reason:?string, calculated_amount:float}>
     */
    public function evaluateForCart(array $cartLines, int $branchId, float $subtotal): Collection
    {
        $today = now()->toDateString();

        $discounts = Discount::query()
            ->with('products:id')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
            ->orderBy('name')
            ->get();

        return $discounts->map(function (Discount $discount) use ($cartLines, $subtotal): array {
            [$eligible, $reason, $amount] = $this->evaluateSingle($discount, $cartLines, $subtotal);

            return [
                'id' => (int) $discount->id,
                'name' => $discount->name,
                'description' => $discount->description,
                'type' => $discount->type,
                'value' => (float) $discount->value,
                'value_label' => $discount->formatValueLabel(),
                'scope' => $discount->scope,
                'min_purchase' => $discount->min_purchase !== null ? (float) $discount->min_purchase : null,
                'eligible' => $eligible,
                'reason' => $reason,
                'calculated_amount' => $amount,
            ];
        });
    }

    /**
     * Valida estrictamente en servidor un descuento seleccionado y calcula el monto exacto a descontar.
     *
     * @param  array<int, array{product_id:int, line_subtotal?:float, price?:float, quantity?:int}>  $cartLines
     * @return array{discount: Discount, amount: float}
     */
    public function validateAndCalculate(int $discountId, array $cartLines, int $branchId, float $subtotal): array
    {
        $discount = Discount::query()->with('products:id')->find($discountId);

        if (! $discount) {
            throw new InvalidArgumentException('El descuento seleccionado no existe.');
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
     * @param  array<int, array{product_id:int, line_subtotal?:float, price?:float, quantity?:int}>  $cartLines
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

        $applicableSubtotal = $cleanSubtotal;

        if ($discount->scope === 'producto') {
            $allowedIds = $discount->products->pluck('id')->map(fn ($id) => (int) $id)->all();
            $applicableSubtotal = 0.0;

            foreach ($cartLines as $line) {
                $pid = (int) ($line['product_id'] ?? 0);
                if (! in_array($pid, $allowedIds, true)) {
                    continue;
                }

                $lineSub = isset($line['line_subtotal'])
                    ? (float) $line['line_subtotal']
                    : ((float) ($line['price'] ?? 0) * (int) ($line['quantity'] ?? 0));
                $applicableSubtotal += max(0.0, $lineSub);
            }

            $applicableSubtotal = round($applicableSubtotal, 2);

            if ($applicableSubtotal <= 0) {
                return [false, 'Ningún producto del carrito aplica a este descuento.', 0.0];
            }
        }

        $amount = $discount->type === 'percent'
            ? round($applicableSubtotal * (min(100.0, max(0.0, (float) $discount->value)) / 100.0), 2)
            : round(min($applicableSubtotal, max(0.0, (float) $discount->value)), 2);

        $amount = round(min($cleanSubtotal, max(0.0, $amount)), 2);

        return [$amount > 0, null, $amount];
    }
}
