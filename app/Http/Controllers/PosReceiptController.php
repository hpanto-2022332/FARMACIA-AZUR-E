<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosReceiptController extends Controller
{
    /**
     * Muestra el recibo / comprobante de venta en formato térmico de 80 mm.
     * - Super Admin / Supervisoras: cualquier venta.
     * - Empleadas: únicamente recibos de sus propias ventas dentro de su sucursal.
     */
    public function show(Request $request, Order $order): View
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Debe iniciar sesión para imprimir recibos.');
        }

        $isAuthorized = $user->canViewInternalSales()
            || $user->hasGlobalBranchAccess()
            || (
                (int) $order->cashier_id === (int) $user->id
                && $user->canAccessBranch((int) $order->branch_id)
            );

        if (! $isAuthorized) {
            abort(403, 'No tienes permiso para imprimir recibos de otra sucursal o usuario.');
        }

        $order->load(['branch', 'cashier', 'customer', 'payments', 'invoice', 'items.product', 'items.presentation', 'items.inventoryBatch']);

        return view('pos.receipt', [
            'order' => $order,
        ]);
    }
}

