<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\PosReceiptController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::middleware(['web', 'auth'])
    ->get('/admin/pos/orders/{order}/receipt', [PosReceiptController::class, 'show'])
    ->name('pos.orders.receipt');
