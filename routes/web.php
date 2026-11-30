<?php

use App\Http\Controllers\PosReceiptController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['web', 'auth'])
    ->get('/admin/pos/orders/{order}/receipt', [PosReceiptController::class, 'show'])
    ->name('pos.orders.receipt');
