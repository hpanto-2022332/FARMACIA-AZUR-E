<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosReceiptController extends Controller
{
    /**
     * Muestra el comprobante interno de venta en formato térmico de 80 mm.
     */
    public function show(Request $request, Order $order): View
    {
        $user = $request->user();

        if (! $user || (! $user->isSuperAdmin() && (int) $user->branch_id !== (int) $order->branch_id)) {
            abort(403, 'No tienes permiso para ver comprobantes de otra sucursal.');
        }

        $order->load(['branch', 'cashier', 'customer', 'payments', 'invoice', 'items.product', 'items.presentation', 'items.inventoryBatch']);

        return view('pos.receipt', [
            'order' => $order,
        ]);
    }
}

