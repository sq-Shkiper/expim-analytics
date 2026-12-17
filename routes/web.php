<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DetailController;
use App\Http\Controllers\OperationController;
use App\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/details', DetailController::class)->name('details');
Route::get('/stock', StockController::class)->name('stock');
Route::get('/operations', [OperationController::class, 'index'])->name('operations');
Route::post('/purchases', [OperationController::class, 'storePurchase'])->name('purchases.store');
Route::post('/sales', [OperationController::class, 'storeSale'])->name('sales.store');
