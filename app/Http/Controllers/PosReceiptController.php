<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosReceiptController extends Controller
{
    /**
     * Muestra el comprobante interno de venta en formato térmico de 80 mm (solo Super Admin).
     */
    public function show(Request $request, Order $order): View
    {
        $user = $request->user();

        if (! $user || ! $user->canViewInternalSales()) {
            abort(403, 'El registro interno y ticket de ventas es exclusivo del Super Administrador.');
        }

        $order->load(['branch', 'cashier', 'customer', 'payments', 'invoice', 'items.product', 'items.presentation', 'items.inventoryBatch']);

        return view('pos.receipt', [
            'order' => $order,
        ]);
    }
}

